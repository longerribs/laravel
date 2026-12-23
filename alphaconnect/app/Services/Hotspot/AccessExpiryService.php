<?php

namespace App\Services\Hotspot;

use App\Models\HotspotAccess;
use App\Services\Radius\HotspotRadiusSyncService;
use App\Services\RouterOs\HotspotSessionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AccessExpiryService
{
    public function __construct(
        protected HotspotRadiusSyncService $radiusSync,
        protected ?HotspotSessionService $sessionService = null,
        protected ?HotspotExpirySmsService $expirySms = null
    ) {
        $this->expirySms ??= app(HotspotExpirySmsService::class);
    }

    /**
     * Expire due HotSpot access entitlements and revoke their FreeRADIUS credentials.
     *
     * @param  array{dry_run?: bool, limit?: int, tenant_id?: int|string|null}  $options
     * @return array{processed: int, expired: int, revoked: int, failed: int, skipped: int}
     */
    public function expireDueAccesses(array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $limit = max(1, (int) ($options['limit'] ?? 500));
        $tenantId = $options['tenant_id'] ?? null;

        $stats = [
            'processed' => 0,
            'expired' => 0,
            'revoked' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        $now = Carbon::now();

        // 1. Query records due for expiry or with pending RADIUS revocation retries
        $query = HotspotAccess::query()
            ->with(['site.router', 'router', 'customer', 'plan'])
            ->where(function ($q) use ($now) {
                // Scope 1: Active past expiration timestamp
                $q->where(function ($sub) use ($now) {
                    $sub->where('status', 'active')
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<=', $now);
                })
                // Scope 1b: Active cumulative past valid_until or quota exhausted
                    ->orWhere(function ($sub) use ($now) {
                        $sub->where('status', 'active')
                            ->where('time_policy', 'cumulative')
                            ->where(function ($cum) use ($now) {
                                $cum->where(function ($v) use ($now) {
                                    $v->whereNotNull('valid_until')
                                        ->where('valid_until', '<=', $now);
                                })->orWhereRaw('used_seconds >= COALESCE(quota_seconds, 0)');
                            });
                    })
                // Scope 2: Expired records with pending RADIUS revocation retry
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'expired')
                            ->where(function ($metaQuery) {
                                $metaQuery->where('meta', 'like', '%"radius_revocation_pending":true%')
                                    ->orWhere('meta', 'like', '%"radius_revocation_pending": true%');
                            });
                    })
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'expired')
                            ->where(function ($metaQuery) {
                                $metaQuery->where('meta', 'like', '%"router_disconnect_pending":true%')
                                    ->orWhere('meta', 'like', '%"router_disconnect_pending": true%');
                            });
                    })
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'expired')
                            ->whereNull('sms_expiry_notified_at')
                            ->whereHas('smsExpiryRequest', function ($requestQuery) {
                                $requestQuery->where('status', 'failed');
                            });
                    });
            });

        if ($tenantId !== null && $tenantId !== '') {
            $query->where('tenant_id', (int) $tenantId);
        }

        $records = $query->limit($limit)->get();

        foreach ($records as $access) {
            $stats['processed']++;
            $wasAlreadyExpired = $access->status === 'expired';

            // Re-check state immediately: guard against concurrency or simultaneous renewal/top-up
            if ($access->status === 'active') {
                $isCumulativeDue = $access->isCumulative() && (
                    ($access->valid_until && ! $access->valid_until->isFuture())
                    || ((int) $access->used_seconds >= (int) ($access->quota_seconds ?? 0))
                );
                $isFixedDue = $access->expires_at && ! $access->expires_at->isFuture();

                if (! $isCumulativeDue && ! $isFixedDue) {
                    $stats['skipped']++;

                    continue;
                }

                if ($dryRun) {
                    $stats['expired']++;
                    $stats['revoked']++;

                    continue;
                }

                // Transition status: active -> expired
                $access->status = 'expired';
                if ($access->isCumulative()) {
                    $access->terminal_reason = ((int) $access->used_seconds >= (int) ($access->quota_seconds ?? 0))
                        ? 'quota_exhausted'
                        : 'validity_expired';
                } else {
                    $access->terminal_reason = 'expired';
                }
                $access->save();
                $stats['expired']++;

                try {
                    $this->expirySms?->notify($access);
                } catch (\Throwable $e) {
                    Log::warning("Expiry SMS failed for access [{$access->id}]: ".$e->getMessage());
                }
            }

            if ($wasAlreadyExpired && $access->smsExpiryRequest?->status === 'failed' && ! $access->sms_expiry_notified_at) {
                try {
                    $this->expirySms?->notify($access);
                } catch (\Throwable $e) {
                    Log::warning("Expiry SMS retry failed for access [{$access->id}]: ".$e->getMessage());
                }
            }

            if ($dryRun) {
                continue;
            }

            // Revoke FreeRADIUS authorization
            $revoked = $this->radiusSync->deactivateAccess($access);
            if ($revoked) {
                $stats['revoked']++;
            } else {
                $stats['failed']++;
            }

            // RouterOS eviction is retried independently from RADIUS revocation.
            if (! $this->evictActiveRouterSession($access)) {
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Best-effort eviction of live active session on MikroTik RouterOS.
     * Catches and suppresses router/network exceptions so background cron never halts.
     */
    protected function evictActiveRouterSession(HotspotAccess $access): bool
    {
        $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
        $hasPendingRetry = ! empty($meta['router_disconnect_pending']);
        $site = $access->site;
        if ((! $this->sessionService || ! $site || ! $site->router)
            && ! $access->isCumulative()
            && ! $hasPendingRetry) {
            return true;
        }

        $meta['router_disconnect_pending'] = true;
        $meta['router_disconnect_attempted_at'] = now()->toIso8601String();
        $access->meta = json_encode($meta);
        $access->save();

        try {
            $router = $site?->router;
            if (! $this->sessionService || ! $site || ! $router
                || (int) $site->tenant_id !== (int) $access->tenant_id
                || (int) $router->tenant_id !== (int) $access->tenant_id
                || (int) $router->tenant_id !== (int) $site->tenant_id
                || ($access->router_id && (int) $site->router_id !== (int) $access->router_id)) {
                throw new \RuntimeException('A verified tenant-owned site/router and session service are required.');
            }

            $username = $access->username;
            if (! $username) {
                throw new \RuntimeException('Access has no RADIUS username.');
            }
            if ($access->isCumulative() && $username !== 'hotspot_access_'.$access->id) {
                throw new \RuntimeException('Cumulative access does not have a unique per-access RADIUS username.');
            }

            $liveSessions = $this->sessionService->findByUsername($site, $username);
            foreach ($liveSessions as $session) {
                if (($session['user'] ?? null) !== $username) {
                    throw new \RuntimeException('RouterOS returned a session with a mismatched username.');
                }
                $sessionId = $session['.id'] ?? $session['id'] ?? null;
                if (! is_string($sessionId) || $sessionId === '') {
                    throw new \RuntimeException('RouterOS returned a matching session without a session ID.');
                }
                $this->sessionService->disconnect($site, $sessionId, $username);
                Log::info("Disconnected expired live session [{$sessionId}] on site [{$site->id}] for user [{$username}]");
            }

            $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
            unset($meta['router_disconnect_pending'], $meta['router_disconnect_error'], $meta['router_disconnect_attempted_at']);
            $access->meta = json_encode($meta);
            $access->save();

            return true;
        } catch (\Throwable $e) {
            $meta = is_array($access->meta) ? $access->meta : (json_decode($access->meta ?? '{}', true) ?: []);
            $meta['router_disconnect_pending'] = true;
            $meta['router_disconnect_error'] = $e->getMessage();
            $access->meta = json_encode($meta);
            $access->save();
            Log::warning("RouterOS live session eviction pending for access [{$access->id}]: ".$e->getMessage());

            return false;
        }
    }
}
