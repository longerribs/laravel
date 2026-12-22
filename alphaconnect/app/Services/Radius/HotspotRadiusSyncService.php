<?php

namespace App\Services\Radius;

use App\Models\HotspotAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class HotspotRadiusSyncService
{
    /**
     * Synchronize a HotspotAccess entitlement with FreeRADIUS SQL tables.
     *
     * Credentials are generated once, stored encrypted on the access record,
     * and reused on retry/re-sync. They are never returned to callers.
     *
     * @throws RuntimeException if synchronization fails
     */
    public function sync(HotspotAccess $access): void
    {
        if ($access->isCumulative()) {
            $expectedUsername = 'hotspot_access_'.$access->id;
            if ($access->username !== $expectedUsername || (int) $access->shared_users !== 1) {
                throw new RuntimeException('Cumulative access must use its unique per-access RADIUS identity and one-session limit.');
            }
        }

        // 1. Resolve or generate a stable username tied to customer identity
        if (! $access->username) {
            $customer = $access->customer;
            if ($customer) {
                $access->username = $customer->username ?: ($customer->account_number ?: 'user_'.substr(preg_replace('/\D/', '', $customer->phone), -4));
            } elseif ($access->voucher) {
                $access->username = $access->voucher->code;
            } elseif ($access->msisdn) {
                $access->username = 'user_'.substr(preg_replace('/\D/', '', $access->msisdn), -4);
            } else {
                $access->username = 'hs_'.($access->tenant_id ?? 0).'_'.$access->id;
            }
            $access->save();
        }

        $username = $access->username;

        // 2. Resolve or generate a random credential (generate once, reuse on retry)
        $password = $this->resolveOrCreatePassword($access);

        try {
            $radius = DB::connection('radius');

            // 3. radcheck: Set per-user Cleartext-Password & Simultaneous-Use (Shared Users)
            $radius->table('radcheck')->updateOrInsert(
                ['username' => $username, 'attribute' => 'Cleartext-Password'],
                ['op' => ':=', 'value' => $password]
            );

            $sharedUsers = $access->isCumulative()
                ? (int) $access->shared_users
                : (int) ($access->plan?->shared_users ?: 1);
            $radius->table('radcheck')->updateOrInsert(
                ['username' => $username, 'attribute' => 'Simultaneous-Use'],
                ['op' => ':=', 'value' => (string) max(1, $sharedUsers)]
            );

            // 4. radreply: Per-user session constraints (NOT in radgroupreply)
            $replies = $this->buildReplyAttributes($access);

            // Clear stale per-user replies before re-writing to avoid ghost attributes
            $radius->table('radreply')
                ->where('username', $username)
                ->whereIn('attribute', ['Session-Timeout', 'Mikrotik-Rate-Limit', 'Port-Limit'])
                ->delete();

            foreach ($replies as $r) {
                $radius->table('radreply')->insert([
                    'username' => $username,
                    'attribute' => $r['attribute'],
                    'op' => $r['op'],
                    'value' => $r['value'],
                ]);
            }

            // 5. radusergroup: Map user to plan group for shared group-level policies
            $groupName = 'plan_'.($access->plan_id ?? 'default');
            $radius->table('radusergroup')->updateOrInsert(
                ['username' => $username],
                ['groupname' => $groupName, 'priority' => 1]
            );

            Log::info("RADIUS sync OK: username=[{$username}] group=[{$groupName}] access=[{$access->id}]");
        } catch (\Throwable $e) {
            Log::error("RADIUS sync FAILED for access [{$access->id}]: ".$e->getMessage());
            throw new RuntimeException('FreeRADIUS AAA synchronization failed: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Remove all RADIUS authorization for an access record and track revocation state in meta.
     */
    public function deactivateAccess(HotspotAccess $access): bool
    {
        $username = $access->username;
        if ($access->isCumulative() && $username !== 'hotspot_access_'.$access->id) {
            Log::error("Cumulative RADIUS deactivation refused for access [{$access->id}] with a non-unique username.");
            $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
            $meta['radius_revocation_pending'] = true;
            $meta['revocation_error'] = 'Cumulative access does not have a unique per-access RADIUS username.';
            $meta['revocation_attempted_at'] = Carbon::now()->toIso8601String();
            $access->meta = json_encode($meta);
            $access->save();

            return false;
        }

        if (! $username) {
            $customer = $access->customer;
            $username = $customer?->username ?: ($customer?->account_number ?: ('hs_'.($access->tenant_id ?? 0).'_'.$access->id));
        }

        $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);

        try {
            $activeSibling = $access->isCumulative()
                ? null
                : HotspotAccess::query()
                    ->where('tenant_id', $access->tenant_id)
                    ->where('username', $username)
                    ->where('id', '!=', $access->id)
                    ->where('status', 'active')
                    ->latest('id')
                    ->first();

            if ($activeSibling) {
                $this->sync($activeSibling);
                unset($meta['radius_revocation_pending'], $meta['revocation_error'], $meta['revocation_attempted_at']);
                $access->meta = json_encode($meta);
                $access->save();

                return true;
            }

            $radius = DB::connection('radius');
            $radius->table('radcheck')->where('username', $username)->delete();
            $radius->table('radreply')->where('username', $username)->delete();
            $radius->table('radusergroup')->where('username', $username)->delete();

            // Clear any prior revocation failure flags
            unset($meta['radius_revocation_pending'], $meta['revocation_error'], $meta['revocation_attempted_at']);
            $access->meta = json_encode($meta);
            $access->save();

            Log::info("RADIUS deactivated for access [{$access->id}]: username=[{$username}]");

            return true;
        } catch (\Throwable $e) {
            Log::error("RADIUS deactivation error for access [{$access->id}] username [{$username}]: ".$e->getMessage());
            $meta['radius_revocation_pending'] = true;
            $meta['revocation_error'] = $e->getMessage();
            $meta['revocation_attempted_at'] = Carbon::now()->toIso8601String();
            $access->meta = json_encode($meta);
            $access->save();

            return false;
        }
    }

    /**
     * Resolve existing RADIUS password or create and store a new one.
     * The password is stored encrypted in the application database.
     * It is never returned from sync().
     */
    private function resolveOrCreatePassword(HotspotAccess $access): string
    {
        if (! empty($access->encrypted_radius_password)) {
            try {
                return Crypt::decryptString($access->encrypted_radius_password);
            } catch (\Throwable) {
                // Decryption failed (e.g. key rotation) — generate a new password
            }
        }

        $password = Str::random(16);
        $access->encrypted_radius_password = Crypt::encryptString($password);
        $access->save();

        return $password;
    }

    /**
     * Build per-user RADIUS reply attributes from the access record.
     */
    private function buildReplyAttributes(HotspotAccess $access): array
    {
        $replies = [];

        if (! $access->isCumulative() && $access->expires_at) {
            $secondsRemaining = max(0, (int) Carbon::now()->diffInSeconds($access->expires_at, false));
            $replies[] = [
                'attribute' => 'Session-Timeout',
                'op' => ':=',
                'value' => (string) $secondsRemaining,
            ];
        }

        // Mikrotik-Rate-Limit from the purchased plan
        if ($access->plan && ! empty($access->plan->mikrotik_rate_limit)) {
            $replies[] = [
                'attribute' => 'Mikrotik-Rate-Limit',
                'op' => ':=',
                'value' => $access->plan->mikrotik_rate_limit,
            ];
        }

        // Port-Limit if multi-device plan
        if ($access->plan && $access->plan->shared_users > 1) {
            $replies[] = [
                'attribute' => 'Port-Limit',
                'op' => ':=',
                'value' => (string) $access->plan->shared_users,
            ];
        }

        return $replies;
    }
}
