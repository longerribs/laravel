<?php

namespace App\Services\Hotspot;

use App\Exceptions\HotspotAuthorizationDenied;
use App\Models\HotspotAccess;
use App\Models\HotspotAccountingSession;
use App\Models\HotspotSite;
use App\Models\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HotspotRadiusAuthorizationService
{
    public function __construct(
        private readonly RadiusActiveSessionLookup $activeSessionLookup
    ) {}

    /**
     * Evaluate entitlement snapshots and reserve one authorization attempt.
     *
     * No entitlement reconciliation, writes to RADIUS, or router calls occur here.
     */
    public function authorize(string $username, string $nasIp): array
    {
        $matches = HotspotAccess::query()
            ->where('username', $username)
            ->limit(2)
            ->get();

        if ($matches->count() !== 1) {
            throw new HotspotAuthorizationDenied('Unknown or ambiguous access.');
        }

        $access = $matches->first();
        if (! $access->isCumulative()
            || $access->username !== 'hotspot_access_'.$access->id
            || (int) $access->shared_users !== 1
            || ! filter_var($nasIp, FILTER_VALIDATE_IP)) {
            throw new HotspotAuthorizationDenied('Access identity is not eligible.');
        }

        if (! $this->matchesNas($access, $nasIp)) {
            throw new HotspotAuthorizationDenied('NAS identity does not match the access.');
        }

        // Do not authorize from a stale app snapshot when the latest RADIUS
        // accounting record has not yet been incorporated into its high-water mark.
        if ($this->activeSessionLookup->hasUnreconciledSession(
            $username,
            $nasIp,
            $access->starts_at,
            (int) $access->id
        )) {
            throw new HotspotAuthorizationDenied('RADIUS accounting is active or has not been reconciled.');
        }

        $reservation = DB::transaction(function () use ($access, $username, $nasIp): array {
            /** @var HotspotAccess $locked */
            $locked = HotspotAccess::query()->lockForUpdate()->findOrFail($access->id);

            if ($locked->username !== $username
                || ! $locked->isCumulative()
                || $locked->status !== 'active'
                || (int) $locked->shared_users !== 1
                || $locked->username !== 'hotspot_access_'.$locked->id
                || ! $this->matchesNas($locked, $nasIp)) {
                throw new HotspotAuthorizationDenied('Entitlement is inactive or its mapping changed.');
            }

            $now = now();
            if (! $locked->valid_until || $locked->valid_until->lessThanOrEqualTo($now)) {
                throw new HotspotAuthorizationDenied('Entitlement validity has ended.');
            }

            $remainingSeconds = $locked->remainingSeconds();
            if ($remainingSeconds <= 0) {
                throw new HotspotAuthorizationDenied('Time quota is exhausted.');
            }

            if (HotspotAccountingSession::query()
                ->where('hotspot_access_id', $locked->id)
                ->where('is_stopped', false)
                ->exists()) {
                throw new HotspotAuthorizationDenied('An accounting session is still open.');
            }

            $totalBytes = (int) HotspotAccountingSession::query()
                ->where('hotspot_access_id', $locked->id)
                ->sum(DB::raw('observed_input_octets + observed_output_octets'));
            $remainingBytes = null;
            if ((int) $locked->data_limit_mb > 0) {
                $capBytes = (int) $locked->data_limit_mb * 1024 * 1024;
                $remainingBytes = max(0, $capBytes - $totalBytes);
                if ($remainingBytes <= 0) {
                    throw new HotspotAuthorizationDenied('Data quota is exhausted.');
                }
            }

            if ($locked->authorization_reservation_id !== null) {
                $expiresAt = $locked->authorization_reservation_expires_at;
                if (! $expiresAt || $expiresAt->greaterThan($now)) {
                    throw new HotspotAuthorizationDenied('An authorization reservation is already active.');
                }

                // A missing session record cannot prove that a prior Access-Accept
                // was not delivered. Preserve stale reservations until a correlated
                // failure release or a validated Accounting-Start consumes them.
                throw new HotspotAuthorizationDenied('An expired reservation requires a correlated outcome.');
            }

            $ttl = (int) config('hotspot.radius_authorization_reservation_ttl_seconds', 120);
            if ($ttl < 1 || $ttl > 120) {
                throw new \RuntimeException('Authorization reservation TTL is outside the safe maximum.');
            }
            $reservationId = (string) Str::uuid();
            $locked->authorization_reservation_id = $reservationId;
            $locked->authorization_reserved_at = $now;
            $locked->authorization_reservation_expires_at = $now->copy()->addSeconds($ttl);
            $locked->authorization_reservation_nas_ip = $nasIp;
            $locked->save();

            $validitySeconds = max(0, (int) $now->diffInSeconds($locked->valid_until, false));

            return [
                'reservation_id' => $reservationId,
                'radius_class' => $reservationId,
                'session_timeout' => min($remainingSeconds, $validitySeconds),
                'remaining_bytes' => $remainingBytes,
            ];
        });

        return ['decision' => 'accept'] + $reservation;
    }

    public function release(string $reservationId, string $username, string $nasIp): bool
    {
        return DB::transaction(function () use ($reservationId, $username, $nasIp): bool {
            /** @var HotspotAccess|null $access */
            $access = HotspotAccess::query()
                ->where('authorization_reservation_id', $reservationId)
                ->where('username', $username)
                ->where('authorization_reservation_nas_ip', $nasIp)
                ->lockForUpdate()
                ->first();

            if (! $access || ! $access->isCumulative()
                || $access->username !== 'hotspot_access_'.$access->id) {
                return false;
            }

            $this->clearReservation($access);

            return true;
        });
    }

    private function matchesNas(HotspotAccess $access, string $nasIp): bool
    {
        if (! $access->site_id) {
            return false;
        }

        $site = HotspotSite::query()
            ->whereKey($access->site_id)
            ->where('tenant_id', $access->tenant_id)
            ->first();

        if (! $site || ! $site->router_id
            || ($access->router_id && (int) $site->router_id !== (int) $access->router_id)) {
            return false;
        }

        $router = Router::query()->whereKey($site->router_id)->first();

        return $router !== null
            && (int) $router->tenant_id === (int) $access->tenant_id
            && (int) $router->tenant_id === (int) $site->tenant_id
            && (string) $router->nas_ip === $nasIp;
    }

    private function clearReservation(HotspotAccess $access): void
    {
        $access->authorization_reservation_id = null;
        $access->authorization_reserved_at = null;
        $access->authorization_reservation_expires_at = null;
        $access->authorization_reservation_nas_ip = null;
        $access->save();
    }
}
