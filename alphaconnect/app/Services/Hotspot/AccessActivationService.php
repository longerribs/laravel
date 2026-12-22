<?php

namespace App\Services\Hotspot;

use App\Models\HotspotAccess;
use App\Services\Radius\HotspotRadiusSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AccessActivationService
{
    protected HotspotRadiusSyncService $radiusSync;

    public function __construct(HotspotRadiusSyncService $radiusSync)
    {
        $this->radiusSync = $radiusSync;
    }

    /**
     * Activate a HotspotAccess record:
     * 1. Calculate expiration timestamps from plan/voucher duration.
     * 2. Transition to 'provisioning' (valid enum state after migration 000003).
     * 3. Synchronize with FreeRADIUS.
     * 4. Transition to 'active' only after RADIUS confirms.
     */
    public function activate(HotspotAccess $access): array
    {
        $now = Carbon::now();
        $access->refresh(); // ensure we have the latest DB state

        // Idempotency: if already active, return early without re-provisioning or extending duration
        if ($access->status === 'active') {
            Log::info("Access [{$access->id}] is already active. Skipping activation.");

            return [
                'success' => true,
                'access_id' => $access->id,
                'status' => 'active',
                'username' => $access->username,
                'expires_at' => $access->expires_at ? $access->expires_at->toIso8601String() : null,
            ];
        }

        // Terminal states check: cannot activate an expired or cancelled access record
        if (in_array($access->status, ['expired', 'cancelled'])) {
            throw new \RuntimeException("Cannot activate hotspot access [{$access->id}] in terminal state [{$access->status}].");
        }

        $access->starts_at = $access->starts_at ?: $now;

        if ($access->isCumulative()) {
            if (! config('hotspot.cumulative_packages_enabled', false)) {
                throw new \RuntimeException('Cumulative Hotspot packages are disabled until deployment release checks pass.');
            }

            if ((int) $access->quota_seconds < 60
                || (int) $access->validity_seconds < 60
                || (int) $access->validity_seconds > 86400
                || (int) $access->shared_users !== 1) {
                throw new \RuntimeException("Cumulative access [{$access->id}] is missing valid purchase snapshots.");
            }

            $access->used_seconds = (int) ($access->used_seconds ?? 0);

            if (! $access->valid_until) {
                $access->valid_until = (clone $access->starts_at)->addSeconds((int) $access->validity_seconds);
            }

            if (! $access->expires_at) {
                $access->expires_at = $access->valid_until;
            }
        } elseif (! $access->expires_at) {
            // Calculate expiration from plan (primary) or voucher (fallback)
            $durationMinutes = 1440; // default: 24h fallback

            if ($access->plan && $access->plan->duration_hours) {
                $durationMinutes = (int) $access->plan->duration_hours * 60;
            } elseif ($access->voucher && $access->voucher->duration_minutes) {
                $durationMinutes = (int) $access->voucher->duration_minutes;
            }

            $access->expires_at = (clone $access->starts_at)->addMinutes($durationMinutes);
        }

        // Transition: pending → provisioning
        $access->status = 'provisioning';
        $access->save();

        try {
            // FreeRADIUS sync (throws on any failure)
            $this->radiusSync->sync($access);

            // Transition: provisioning → active (only on confirmed RADIUS success)
            $access->status = 'active';
            $access->save();

            Log::info("Access [{$access->id}] activated. Username=[{$access->username}] Expires=[{$access->expires_at}]");

            return [
                'success' => true,
                'access_id' => $access->id,
                'status' => 'active',
                'username' => $access->username,
                'expires_at' => $access->expires_at->toIso8601String(),
            ];
        } catch (\Throwable $e) {
            // RADIUS failed: leave as 'provisioning' so the job retry can attempt again
            // Do NOT mark as 'failed' on first attempt — only on max retries exhausted
            $access->meta = json_encode(['provisioning_error' => $e->getMessage(), 'attempted_at' => $now->toIso8601String()]);
            $access->save();

            Log::error("Access [{$access->id}] RADIUS provisioning failed: " . $e->getMessage());

            // Re-throw so the ActivateHotspotAccess job can retry
            throw $e;
        }
    }

    /**
     * Mark access as permanently failed after all job retries exhausted.
     */
    public function markFailed(HotspotAccess $access, string $reason): void
    {
        $access->status = 'failed';
        $access->meta = json_encode(['failed_reason' => $reason]);
        $access->save();
        Log::error("Access [{$access->id}] permanently failed: {$reason}");
    }
}
