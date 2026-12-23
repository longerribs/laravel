<?php

namespace App\Services\Hotspot;

use App\Models\HotspotAccess;
use App\Models\HotspotAccountingSession;
use App\Services\Radius\HotspotRadiusSyncService;
use App\Services\RouterOs\HotspotSessionService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class CumulativeAccountingReconciler
{
    public function __construct(
        protected HotspotRadiusSyncService $radiusSync,
        protected ?HotspotSessionService $sessionService = null
    ) {}

    /**
     * Idempotently reconcile a RADIUS accounting event for a cumulative HotspotAccess.
     *
     * @param  array{
     *   nas_identity: string,
     *   acctuniqueid: string,
     *   username: string,
     *   session_seconds: int,
     *   input_octets?: int,
     *   output_octets?: int,
     *   authorization_class?: string,
     *   is_stopped?: bool,
     *   acct_at?: Carbon|string|null
     * }  $payload
     * @return array{reconciled: bool, delta_seconds: int, remaining_seconds: int, expired: bool, terminal_reason: string|null}
     */
    public function reconcile(HotspotAccess $access, array $payload): array
    {
        $nasIdentity = (string) $payload['nas_identity'];
        $acctUniqueId = (string) $payload['acctuniqueid'];
        $username = (string) ($payload['username'] ?? $access->username ?? '');
        $incomingSeconds = max(0, (int) ($payload['session_seconds'] ?? 0));
        $incomingInput = max(0, (int) ($payload['input_octets'] ?? 0));
        $incomingOutput = max(0, (int) ($payload['output_octets'] ?? 0));
        $authorizationClass = (string) ($payload['authorization_class'] ?? '');
        $isStopped = (bool) ($payload['is_stopped'] ?? false);
        $acctAt = isset($payload['acct_at']) ? Carbon::parse($payload['acct_at']) : now();

        if ($nasIdentity === '' || $nasIdentity === 'default-nas' || $acctUniqueId === ''
            || $username === '' || $username !== $access->username) {
            throw new InvalidArgumentException('Accounting event does not match a complete, access-specific identity.');
        }

        $result = DB::transaction(function () use (
            $access,
            $nasIdentity,
            $acctUniqueId,
            $username,
            $incomingSeconds,
            $incomingInput,
            $incomingOutput,
            $authorizationClass,
            $isStopped,
            $acctAt
        ) {
            /** @var HotspotAccess $lockedAccess */
            $lockedAccess = HotspotAccess::query()->lockForUpdate()->findOrFail($access->id);

            $session = $this->findOrCreateSessionForUpdate($lockedAccess, $nasIdentity, $acctUniqueId, $username);

            if ((int) $session->hotspot_access_id !== (int) $lockedAccess->id
                || (int) $session->tenant_id !== (int) $lockedAccess->tenant_id
                || $session->username !== $username
                || $session->nas_identity !== $nasIdentity) {
                throw new \RuntimeException(
                    "Accounting session [{$nasIdentity}:{$acctUniqueId}] does not match access [{$lockedAccess->id}] identity."
                );
            }

            // Monotonic high-water mark: never refund usage on out-of-order or reset counters
            $deltaSeconds = max(0, $incomingSeconds - (int) $session->observed_session_seconds);
            $session->observed_session_seconds = max((int) $session->observed_session_seconds, $incomingSeconds);
            $session->observed_input_octets = max((int) $session->observed_input_octets, $incomingInput);
            $session->observed_output_octets = max((int) $session->observed_output_octets, $incomingOutput);
            $session->last_acct_at = $acctAt;

            if ($isStopped && ! $session->is_stopped) {
                $session->is_stopped = true;
                $session->stopped_at = $acctAt;
            }

            $session->save();

            if ($lockedAccess->authorization_reservation_id
                && $lockedAccess->authorization_reservation_nas_ip === $nasIdentity
                && $authorizationClass !== ''
                && hash_equals($lockedAccess->authorization_reservation_id, $authorizationClass)) {
                $lockedAccess->authorization_reservation_id = null;
                $lockedAccess->authorization_reserved_at = null;
                $lockedAccess->authorization_reservation_expires_at = null;
                $lockedAccess->authorization_reservation_nas_ip = null;
            }

            $expiredNow = false;
            $chargedSeconds = $lockedAccess->status === 'active' && $lockedAccess->isCumulative()
                ? $deltaSeconds
                : 0;
            if ($chargedSeconds > 0) {
                $lockedAccess->used_seconds = (int) $lockedAccess->used_seconds + $chargedSeconds;
            }

            if ($lockedAccess->status === 'active' && $lockedAccess->isCumulative()) {
                $quota = (int) ($lockedAccess->quota_seconds ?? 0);
                if ($lockedAccess->used_seconds >= $quota) {
                    $lockedAccess->status = 'expired';
                    $lockedAccess->terminal_reason = 'quota_exhausted';
                    $expiredNow = true;
                } elseif ($lockedAccess->valid_until && $lockedAccess->valid_until->isPast()) {
                    $lockedAccess->status = 'expired';
                    $lockedAccess->terminal_reason = 'validity_expired';
                    $expiredNow = true;
                } elseif ($lockedAccess->data_limit_mb && (int) $lockedAccess->data_limit_mb > 0) {
                    $totalBytes = (int) HotspotAccountingSession::query()
                        ->where('hotspot_access_id', $lockedAccess->id)
                        ->sum(DB::raw('observed_input_octets + observed_output_octets'));
                    $capBytes = (int) $lockedAccess->data_limit_mb * 1024 * 1024;
                    if ($totalBytes >= $capBytes) {
                        $lockedAccess->status = 'expired';
                        $lockedAccess->terminal_reason = 'data_cap_exhausted';
                        $expiredNow = true;
                    }
                }
            }

            $lockedAccess->save();

            return [
                'access' => $lockedAccess,
                'delta_seconds' => $chargedSeconds,
                'remaining_seconds' => $lockedAccess->remainingSeconds(),
                'expired' => $expiredNow,
                'terminal_reason' => $lockedAccess->terminal_reason,
            ];
        });

        if ($result['expired']) {
            $this->radiusSync->deactivateAccess($result['access']);
            $this->disconnectAccessSessions($result['access']);
        }

        return [
            'reconciled' => true,
            'delta_seconds' => $result['delta_seconds'],
            'remaining_seconds' => $result['remaining_seconds'],
            'expired' => $result['expired'],
            'terminal_reason' => $result['terminal_reason'],
        ];
    }

    private function findOrCreateSessionForUpdate(
        HotspotAccess $access,
        string $nasIdentity,
        string $acctUniqueId,
        string $username
    ): HotspotAccountingSession {
        $session = HotspotAccountingSession::query()
            ->where('nas_identity', $nasIdentity)
            ->where('acctuniqueid', $acctUniqueId)
            ->lockForUpdate()
            ->first();

        if ($session) {
            return $session;
        }

        try {
            return HotspotAccountingSession::create([
                'tenant_id' => $access->tenant_id,
                'hotspot_access_id' => $access->id,
                'nas_identity' => $nasIdentity,
                'acctuniqueid' => $acctUniqueId,
                'username' => $username,
                'observed_session_seconds' => 0,
                'observed_input_octets' => 0,
                'observed_output_octets' => 0,
            ]);
        } catch (QueryException $e) {
            // Concurrent first-insert race: re-fetch the winning row under lock
            $existing = HotspotAccountingSession::query()
                ->where('nas_identity', $nasIdentity)
                ->where('acctuniqueid', $acctUniqueId)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            throw $e;
        }
    }

    private function disconnectAccessSessions(HotspotAccess $access): void
    {
        $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
        $meta['router_disconnect_pending'] = true;
        $meta['router_disconnect_attempted_at'] = now()->toIso8601String();
        $access->meta = json_encode($meta);
        $access->save();

        try {
            $site = $access->site;
            $router = $site?->router;
            if (! $this->sessionService || ! $site || ! $router
                || (int) $site->tenant_id !== (int) $access->tenant_id
                || (int) $router->tenant_id !== (int) $access->tenant_id
                || (int) $router->tenant_id !== (int) $site->tenant_id
                || ($access->router_id && (int) $site->router_id !== (int) $access->router_id)
                || ! $access->username || $access->username !== 'hotspot_access_'.$access->id) {
                throw new \RuntimeException('A verified tenant-owned site/router, username, and RouterOS session service are required.');
            }

            $sessions = $this->sessionService->findByUsername($site, $access->username);
            foreach ($sessions as $session) {
                if (($session['user'] ?? null) !== $access->username) {
                    throw new \RuntimeException('RouterOS returned a session with a mismatched username.');
                }

                $sessionId = $session['.id'] ?? $session['id'] ?? null;
                if (! is_string($sessionId) || $sessionId === '') {
                    throw new \RuntimeException('RouterOS returned a matching session without a session ID.');
                }
                $this->sessionService->disconnect($site, $sessionId, $access->username);
            }

            $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
            unset($meta['router_disconnect_pending'], $meta['router_disconnect_error'], $meta['router_disconnect_attempted_at']);
            $access->meta = json_encode($meta);
            $access->save();
        } catch (\Throwable $e) {
            $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
            $meta['router_disconnect_pending'] = true;
            $meta['router_disconnect_error'] = $e->getMessage();
            $access->meta = json_encode($meta);
            $access->save();
            Log::error("Active session disconnect pending for access [{$access->id}]: {$e->getMessage()}");
        }
    }
}
