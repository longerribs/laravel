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
                if (! $access->expires_at || $access->expires_at->isFuture()) {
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
                $access->save();
                $stats['expired']++;

                try {
                    $this->expirySms?->notify($access);
                } catch (\Throwable $e) {
                    Log::warning("Expiry SMS failed for access [{$access->id}]: " . $e->getMessage());
                }
            }

            if ($wasAlreadyExpired && $access->smsExpiryRequest?->status === 'failed' && ! $access->sms_expiry_notified_at) {
                try {
                    $this->expirySms?->notify($access);
                } catch (\Throwable $e) {
                    Log::warning("Expiry SMS retry failed for access [{$access->id}]: " . $e->getMessage());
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

            // Optional best-effort RouterOS operational eviction
            $this->evictActiveRouterSession($access);
        }

        return $stats;
    }

    /**
     * Best-effort eviction of live active session on MikroTik RouterOS.
     * Catches and suppresses router/network exceptions so background cron never halts.
     */
    protected function evictActiveRouterSession(HotspotAccess $access): void
    {
        if (! $this->sessionService) {
            return;
        }

        try {
            $site = $access->site;
            if (! $site || ! $site->router) {
                return;
            }

            $username = $access->username;
            if (! $username) {
                return;
            }

            $liveSessions = $this->sessionService->findByUsername($site, $username);
            foreach ($liveSessions as $session) {
                $sessionId = $session['.id'] ?? null;
                if ($sessionId) {
                    $this->sessionService->disconnect($site, $sessionId);
                    Log::info("Disconnected expired live session [{$sessionId}] on site [{$site->id}] for user [{$username}]");
                }
            }
        } catch (\Throwable $e) {
            // Non-blocking best-effort: log debug/warning and continue
            Log::debug("RouterOS live session eviction skipped for access [{$access->id}]: ".$e->getMessage());
        }
    }
}
