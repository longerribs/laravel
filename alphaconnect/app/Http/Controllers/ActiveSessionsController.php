<?php

namespace App\Http\Controllers;

use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Repositories\PPPoESessionRepository;
use App\Services\PPPoE\PPPoERouterSessionService;
use App\Services\RouterOs\HotspotSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ActiveSessionsController
 *
 * Unified controller for the live Active Sessions monitoring dashboard.
 *
 * Aggregates sessions from two distinct systems:
 * 1. PPPoE sessions   → FreeRADIUS radacct (via PPPoESessionRepository)
 * 2. Hotspot sessions → MikroTik RouterOS /ip/hotspot/active (via HotspotSessionService)
 *
 * Session sources are tagged with `session_source` = 'radius' or 'routeros_hotspot'
 * so the frontend can apply the correct termination mechanism per session type.
 *
 * Termination:
 * - PPPoE (RADIUS)      → POST /api/sessions/pppoe/terminate  { acctuniqueid }
 * - Hotspot (RouterOS)  → POST /api/sessions/hotspot/terminate { site_id, session_id }
 */
class ActiveSessionsController extends Controller
{
    public function __construct(
        private readonly PPPoESessionRepository $sessionRepository,
        private readonly HotspotSessionService $hotspotSessionService,
        private readonly PPPoERouterSessionService $pppoeRouterService,
    ) {}

    /**
     * GET /sessions/active
     * Render the unified Active Sessions Inertia page.
     */
    public function index(): Response
    {
        return Inertia::render('ActiveSessions/Index');
    }

    /**
     * GET /api/sessions/active
     * Return combined live session data for polling.     * Query params:
     * - type=live|all|pppoe|hotspot|voucher (default: live)
     * - search=<username|IP|MAC>
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $type = $request->query('type', 'live');
        $search = $request->query('search', '');
        $tenantId = $this->tenantId();

        $pppoeSessions = [];
        $hotspotSessions = [];
        $voucherSessions = [];
        $errors = [];

        // 1. PPPoE sessions from FreeRADIUS radacct
        try {
            $pppoeResult = $this->sessionRepository->getActiveSessions(200, 1, $tenantId);
            $pppoeSessions = collect($pppoeResult->items())
                ->map(fn ($s) => array_merge($s, [
                    'session_source' => 'radius',
                    'access_type' => 'pppoe',
                    'is_live' => true,
                    'connection_status' => 'connected',
                    'can_terminate' => ! empty($s['acctuniqueid']),
                    'termination_key' => $s['acctuniqueid'] ?? null,
                ]))
                ->toArray();
        } catch (\Exception $e) {
            $errors[] = 'RADIUS (PPPoE) session fetch failed: '.$e->getMessage();
            Log::warning('ActiveSessionsController: RADIUS fetch failed', ['error' => $e->getMessage()]);
        }

        // 2. Hotspot sessions from RouterOS /ip/hotspot/active
        try {
            $sites = HotspotSite::where('tenant_id', $tenantId)->with('router')->get();
            foreach ($sites as $site) {
                if (! $site->router) {
                    continue;
                }
                $siteSessions = $this->hotspotSessionService->list($site);
                foreach ($siteSessions as $hs) {
                    $hotspotSessions[] = $this->normalizeHotspotSession($hs, $site);
                }
            }
        } catch (\Exception $e) {
            $errors[] = 'RouterOS (Hotspot) session fetch failed: '.$e->getMessage();
            Log::warning('ActiveSessionsController: RouterOS hotspot fetch failed', ['error' => $e->getMessage()]);
        }

        // 3. Hotspot Entitlements (Voucher & M-Pesa access records from DB)
        try {
            $accesses = HotspotAccess::with(['voucher', 'plan', 'router', 'site', 'customer'])
                ->where('tenant_id', $tenantId)
                ->whereIn('access_type', ['voucher', 'mpesa', 'manual', 'promo', 'existing'])
                ->where('status', 'active')
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->latest('starts_at')
                ->limit(200)
                ->get();

            // Index RouterOS Hotspot sessions by username for fast cross-matching
            $hotspotByUsername = [];
            foreach ($hotspotSessions as $idx => $hs) {
                $userKey = strtolower(trim($hs['username'] ?? ''));
                if ($userKey !== '') {
                    $hotspotByUsername[$userKey] = [
                        'index' => $idx,
                        'session' => $hs,
                    ];
                }
            }

            $matchedHotspotIndices = [];

            foreach ($accesses as $access) {
                $code = strtolower(trim($access->voucher?->code ?? ''));
                $uname = strtolower(trim($access->username ?? ''));
                $msisdn = strtolower(trim($access->msisdn ?? ($access->customer?->phone ?? '')));

                $phoneClean = preg_replace('/[^\d]/', '', $msisdn);
                $phone07 = '';
                $phone254 = '';
                if (str_starts_with($phoneClean, '254') && strlen($phoneClean) === 12) {
                    $phone254 = $phoneClean;
                    $phone07 = '0'.substr($phoneClean, 3);
                } elseif (str_starts_with($phoneClean, '0') && strlen($phoneClean) === 10) {
                    $phone07 = $phoneClean;
                    $phone254 = '254'.substr($phoneClean, 1);
                }

                $matchedHs = null;
                if ($code !== '' && isset($hotspotByUsername[$code])) {
                    $matchedHs = $hotspotByUsername[$code]['session'];
                    $matchedHotspotIndices[] = $hotspotByUsername[$code]['index'];
                } elseif ($uname !== '' && isset($hotspotByUsername[$uname])) {
                    $matchedHs = $hotspotByUsername[$uname]['session'];
                    $matchedHotspotIndices[] = $hotspotByUsername[$uname]['index'];
                } elseif ($msisdn !== '' && isset($hotspotByUsername[$msisdn])) {
                    $matchedHs = $hotspotByUsername[$msisdn]['session'];
                    $matchedHotspotIndices[] = $hotspotByUsername[$msisdn]['index'];
                } elseif ($phone254 !== '' && isset($hotspotByUsername[$phone254])) {
                    $matchedHs = $hotspotByUsername[$phone254]['session'];
                    $matchedHotspotIndices[] = $hotspotByUsername[$phone254]['index'];
                } elseif ($phone07 !== '' && isset($hotspotByUsername[$phone07])) {
                    $matchedHs = $hotspotByUsername[$phone07]['session'];
                    $matchedHotspotIndices[] = $hotspotByUsername[$phone07]['index'];
                }

                $voucherSessions[] = $this->normalizeVoucherSession($access, $matchedHs);
            }

            // Remove matched Hotspot sessions from standalone $hotspotSessions to prevent duplicate rows
            if (! empty($matchedHotspotIndices)) {
                $matchedLookup = array_flip($matchedHotspotIndices);
                $hotspotSessions = array_values(array_filter(
                    $hotspotSessions,
                    fn ($k) => ! isset($matchedLookup[$k]),
                    ARRAY_FILTER_USE_KEY
                ));
            }
        } catch (\Exception $e) {
            $errors[] = 'Hotspot entitlement session fetch failed: '.$e->getMessage();
            Log::warning('ActiveSessionsController: Hotspot entitlement fetch failed', ['error' => $e->getMessage()]);
        }

        // Calculate truthful KPI metrics
        $pppoeCount = count($pppoeSessions);
        $hotspotCount = count($hotspotSessions);

        $voucherOnly = array_values(array_filter($voucherSessions, fn ($s) => ($s['access_type'] ?? '') === 'voucher'));
        $mpesaOnly = array_values(array_filter($voucherSessions, fn ($s) => ($s['access_type'] ?? '') === 'mpesa'));

        $voucherCount = count($voucherOnly);
        $voucherConnectedCount = count(array_filter($voucherOnly, fn ($s) => ! empty($s['is_live'])));
        $voucherOfflineCount = $voucherCount - $voucherConnectedCount;

        $mpesaCount = count($mpesaOnly);
        $mpesaConnectedCount = count(array_filter($mpesaOnly, fn ($s) => ! empty($s['is_live'])));
        $mpesaOfflineCount = $mpesaCount - $mpesaConnectedCount;

        $entitlementConnectedCount = count(array_filter($voucherSessions, fn ($s) => ! empty($s['is_live'])));
        $liveTotal = $pppoeCount + $hotspotCount + $entitlementConnectedCount;

        // Filter sessions by requested type tab
        switch ($type) {
            case 'pppoe':
                $sessions = $pppoeSessions;
                break;
            case 'hotspot':
                $sessions = $hotspotSessions;
                break;
            case 'voucher':
                $sessions = $voucherOnly;
                break;
            case 'mpesa':
                $sessions = $mpesaOnly;
                break;
            case 'entitlement':
                $sessions = $voucherSessions;
                break;
            case 'all':
                $sessions = array_merge($pppoeSessions, $hotspotSessions, $voucherSessions);
                break;
            case 'live':
            default:
                // Only return live connected sessions (PPPoE + Hotspot + Live Vouchers & M-Pesa)
                $sessions = array_merge(
                    $pppoeSessions,
                    $hotspotSessions,
                    array_values(array_filter($voucherSessions, fn ($s) => ! empty($s['is_live'])))
                );
                break;
        }

        // Apply search query filter if provided
        if ($search) {
            $searchLower = strtolower($search);
            $sessions = array_values(array_filter($sessions, function ($s) use ($searchLower) {
                return str_contains(strtolower($s['username'] ?? ''), $searchLower)
                    || str_contains(strtolower($s['voucher_code'] ?? ''), $searchLower)
                    || str_contains(strtolower($s['msisdn'] ?? ''), $searchLower)
                    || str_contains(strtolower($s['client_ip'] ?? ''), $searchLower)
                    || str_contains(strtolower($s['client_mac'] ?? ''), $searchLower)
                    || str_contains(strtolower($s['router_name'] ?? ''), $searchLower)
                    || str_contains(strtolower($s['package_name'] ?? ''), $searchLower);
            }));
        }

        return response()->json([
            'success' => true,
            'sessions' => array_values($sessions),
            'total' => count($sessions),
            'live_total' => $liveTotal,
            'pppoe_count' => $pppoeCount,
            'hotspot_count' => $hotspotCount,
            'voucher_count' => $voucherCount,
            'voucher_connected_count' => $voucherConnectedCount,
            'voucher_offline_count' => $voucherOfflineCount,
            'mpesa_count' => $mpesaCount,
            'mpesa_connected_count' => $mpesaConnectedCount,
            'mpesa_offline_count' => $mpesaOfflineCount,
            'errors' => $errors,
            'fetched_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * POST /api/sessions/pppoe/terminate
     * Terminate a specific PPPoE session by RADIUS acctuniqueid.
     *
     * Resolves the session via FreeRADIUS radacct, validates tenant authorization,
     * verifies router, IP, and MAC attributes against RouterOS live sessions,
     * and executes disconnect via RouterOS Native API. Does NOT fabricate an accounting stop.
     *
     * Body: { "acctuniqueid": "<id>" }
     */
    public function terminatePPPoE(Request $request): JsonResponse
    {
        $request->validate(['acctuniqueid' => 'required|string']);

        $acctUniqueId = trim($request->input('acctuniqueid'));
        $tenantId = $this->tenantId();

        // 1. Look up active session in FreeRADIUS radacct
        $radacct = DB::connection('radius')
            ->table('radacct')
            ->where('acctuniqueid', $acctUniqueId)
            ->whereNull('acctstoptime')
            ->first();

        if (! $radacct) {
            return response()->json([
                'success' => false,
                'message' => "No active accounting session found for acctuniqueid: {$acctUniqueId}",
            ], 404);
        }

        // 2. Authorize via tenant-scoped RadiusIdentity and resolve PPPoEService
        $radiusIdentity = RadiusIdentity::where('tenant_id', $tenantId)
            ->where('username', $radacct->username)
            ->with(['networkService.router', 'networkService.pppoeService'])
            ->first();

        if (! $radiusIdentity) {
            return response()->json([
                'success' => false,
                'message' => "No authorized subscriber found for user '{$radacct->username}'",
            ], 404);
        }

        $pppoeService = $radiusIdentity->networkService?->pppoeService
            ?? PPPoEService::where('tenant_id', $tenantId)
                ->where('username', $radacct->username)
                ->with('networkService.router')
                ->first();

        if (! $pppoeService) {
            return response()->json([
                'success' => false,
                'message' => "PPPoE service record not found for subscriber '{$radacct->username}'",
            ], 404);
        }

        // 3. Resolve assigned router and check NAS IP consistency
        $router = $pppoeService->networkService?->router;
        if (! $router) {
            return response()->json([
                'success' => false,
                'message' => "PPPoE service '{$pppoeService->username}' has no router assigned.",
            ], 422);
        }

        if (! empty($radacct->nasipaddress)) {
            if ($router->management_ip !== $radacct->nasipaddress && $router->hostname !== $radacct->nasipaddress) {
                Log::warning('ActiveSessionsController: NAS IP mismatch for PPPoE termination', [
                    'acctuniqueid' => $acctUniqueId,
                    'nas_ip' => $radacct->nasipaddress,
                    'router_mgmt_ip' => $router->management_ip,
                    'router_host' => $router->hostname,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => "Accounting session NAS IP '{$radacct->nasipaddress}' does not match assigned router endpoint.",
                ], 422);
            }
        }

        // 4. Query live RouterOS sessions for this subscriber (re-throwing communication errors)
        try {
            $liveSessions = $this->pppoeRouterService->getActiveSessionsForSubscriber($pppoeService);
        } catch (\Exception $e) {
            Log::error('ActiveSessionsController: Failed to query live RouterOS sessions', [
                'username' => $radacct->username,
                'router_id' => $router->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to communicate with RouterOS: '.$e->getMessage(),
            ], 502);
        }

        // 5. Correlate live sessions against radacct attributes (IP and normalized MAC)
        $radIp = $radacct->framedipaddress ? trim($radacct->framedipaddress) : null;
        $radMac = $this->pppoeRouterService->normalizeMac($radacct->callingstationid);

        $candidates = array_filter($liveSessions, function (array $session) use ($radIp, $radMac) {
            // Check IP match if radacct recorded framedipaddress
            if ($radIp !== null && ! empty($session['client_ip'])) {
                if (trim($session['client_ip']) !== $radIp) {
                    return false;
                }
            }

            // Check MAC match if radacct recorded callingstationid
            if ($radMac !== null && ! empty($session['client_mac'])) {
                $sessionMac = $this->pppoeRouterService->normalizeMac($session['client_mac']);
                if ($sessionMac !== null && $sessionMac !== $radMac) {
                    return false;
                }
            }

            return true;
        });

        $candidates = array_values($candidates);

        // Fail closed if correlation is not exactly 1:1
        if (count($candidates) === 0) {
            Log::warning('ActiveSessionsController: Live RouterOS session not found for accounting row', [
                'acctuniqueid' => $acctUniqueId,
                'username' => $radacct->username,
                'framed_ip' => $radIp,
                'calling_mac' => $radacct->callingstationid,
            ]);

            return response()->json([
                'success' => false,
                'message' => "Live RouterOS session could not be correlated with accounting record '{$acctUniqueId}'.",
            ], 404);
        }

        if (count($candidates) > 1) {
            Log::warning('ActiveSessionsController: Ambiguous live RouterOS sessions match accounting row', [
                'acctuniqueid' => $acctUniqueId,
                'username' => $radacct->username,
                'candidate_count' => count($candidates),
            ]);

            return response()->json([
                'success' => false,
                'message' => "Ambiguous live sessions: multiple RouterOS sessions match accounting record '{$acctUniqueId}'.",
            ], 409);
        }

        $targetSession = $candidates[0];
        $routerSessionId = $targetSession['router_session_id'] ?? null;

        if (empty($routerSessionId)) {
            return response()->json([
                'success' => false,
                'message' => 'Correlated RouterOS session lacks internal session identifier.',
            ], 500);
        }

        // 6. Execute live disconnect via RouterOS Native API
        try {
            $this->pppoeRouterService->disconnect($pppoeService, $routerSessionId);

            Log::info('ActiveSessionsController: PPPoE live session disconnected via RouterOS', [
                'acctuniqueid' => $acctUniqueId,
                'router_session_id' => $routerSessionId,
                'username' => $radacct->username,
                'admin_user' => Auth::id(),
                'tenant_id' => $tenantId,
            ]);

            return response()->json([
                'success' => true,
                'message' => "PPPoE live session for subscriber '{$radacct->username}' terminated successfully.",
                'data' => [
                    'acctuniqueid' => $acctUniqueId,
                    'router_session_id' => $routerSessionId,
                    'username' => $radacct->username,
                    'client_ip' => $targetSession['client_ip'] ?? null,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('ActiveSessionsController: Failed to disconnect RouterOS session', [
                'acctuniqueid' => $acctUniqueId,
                'router_session_id' => $routerSessionId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to terminate live RouterOS session: '.$e->getMessage(),
            ], 502);
        }
    }

    /**
     * POST /api/sessions/hotspot/terminate
     * Terminate a specific Hotspot session by RouterOS session .id.
     *
     * Body: { "site_id": <int>, "session_id": "<routeros .id>" }
     */
    public function terminateHotspot(Request $request): JsonResponse
    {
        $request->validate([
            'site_id' => 'required|integer',
            'session_id' => 'required|string',
        ]);

        $siteId = (int) $request->input('site_id');
        $sessionId = $request->input('session_id');
        $tenantId = Auth::user()->current_tenant_id ?? Auth::user()->tenant_id;

        $site = HotspotSite::where('id', $siteId)
            ->where('tenant_id', $tenantId)
            ->with('router')
            ->first();

        if (! $site) {
            return response()->json(['success' => false, 'message' => 'Hotspot site not found'], 404);
        }

        try {
            $this->hotspotSessionService->disconnect($site, $sessionId);

            Log::info('ActiveSessionsController: Hotspot session terminated', [
                'site_id' => $siteId,
                'session_id' => $sessionId,
                'admin_user' => Auth::id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => "Hotspot session '{$sessionId}' terminated",
            ]);
        } catch (\Exception $e) {
            Log::error('ActiveSessionsController: Failed to terminate hotspot session', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to terminate session: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Normalize a raw RouterOS hotspot session row to the unified session DTO.
     * Ensures consistent property names with PPPoE sessions in the frontend table.
     *
     * RouterOS hotspot fields:
     *  .id       → session_id (for disconnect)
     *  user      → username
     *  address   → client_ip
     *  mac-address → client_mac
     *  uptime    → uptime_raw
     *  bytes-in / bytes-out → traffic counters
     */
    private function normalizeHotspotSession(array $hs, HotspotSite $site): array
    {
        $bytesIn = (int) ($hs['bytes-in'] ?? 0);
        $bytesOut = (int) ($hs['bytes-out'] ?? 0);
        $uptime = $hs['uptime'] ?? '0s';

        return [
            'session_id' => $hs['.id'] ?? null,  // RouterOS .id for disconnect
            'username' => $hs['user'] ?? null,
            'client_ip' => $hs['address'] ?? null,
            'client_mac' => $hs['mac-address'] ?? null,
            'uptime_raw' => $uptime,
            'duration_seconds' => $this->parseUptime($uptime),
            'bytes_uploaded' => $bytesIn,
            'bytes_downloaded' => $bytesOut,
            'mb_uploaded' => round($bytesIn / 1024 / 1024, 2),
            'mb_downloaded' => round($bytesOut / 1024 / 1024, 2),
            'connected_at' => null, // RouterOS doesn't expose start timestamp directly
            'session_source' => 'routeros_hotspot',
            'access_type' => 'hotspot',
            'is_live' => true,
            'connection_status' => 'connected',
            'can_terminate' => ! empty($hs['.id']),
            'termination_key' => $hs['.id'] ?? null,
            'router_id' => $site->router_id,
            'router_name' => $site->router?->name,
            'site_id' => $site->id,
            'site_name' => $site->name,
        ];
    }

    private function normalizeVoucherSession(HotspotAccess $access, ?array $matchedHotspot = null): array
    {
        $code = $access->voucher?->code;
        $msisdn = $access->msisdn ?? $access->customer?->phone;
        $accessType = $access->access_type ?: 'voucher';

        if ($accessType === 'mpesa') {
            $username = $access->username
                ?: ($msisdn ? 'M-Pesa: '.$msisdn : ($access->customer?->name ?: 'M-Pesa User'));
        } else {
            $username = $access->username ?: ($code ?? 'Voucher access');
        }

        if (! empty($matchedHotspot)) {
            $bytesIn = $matchedHotspot['bytes_uploaded'] ?? 0;
            $bytesOut = $matchedHotspot['bytes_downloaded'] ?? 0;
            $uptime = $matchedHotspot['uptime_raw'] ?? null;
            $duration = $matchedHotspot['duration_seconds'] ?? ($access->starts_at ? $access->starts_at->diffInSeconds(now()) : 0);

            return [
                'session_id' => $matchedHotspot['session_id'] ?? ($accessType.'-'.$access->id),
                'username' => $username,
                'voucher_code' => $code,
                'msisdn' => $msisdn,
                'client_ip' => $matchedHotspot['client_ip'] ?? null,
                'client_mac' => $matchedHotspot['client_mac'] ?? null,
                'uptime_raw' => $uptime,
                'duration_seconds' => $duration,
                'bytes_uploaded' => $bytesIn,
                'bytes_downloaded' => $bytesOut,
                'mb_uploaded' => round($bytesIn / 1024 / 1024, 2),
                'mb_downloaded' => round($bytesOut / 1024 / 1024, 2),
                'connected_at' => $access->starts_at?->toIso8601String(),
                'expires_at' => $access->expires_at?->toIso8601String(),
                'session_source' => 'routeros_hotspot',
                'access_type' => $accessType,
                'is_live' => true,
                'connection_status' => 'connected',
                'site_id' => $matchedHotspot['site_id'] ?? $access->site_id,
                'site_name' => $matchedHotspot['site_name'] ?? $access->site?->name,
                'router_id' => $matchedHotspot['router_id'] ?? $access->router_id,
                'router_name' => $matchedHotspot['router_name'] ?? $access->router?->name,
                'package_name' => $access->plan?->name,
                'can_terminate' => ! empty($matchedHotspot['can_terminate']),
                'termination_key' => $matchedHotspot['termination_key'] ?? null,
            ];
        }

        return [
            'session_id' => $accessType.'-'.$access->id,
            'username' => $username,
            'voucher_code' => $code,
            'msisdn' => $msisdn,
            'client_ip' => null,
            'client_mac' => null,
            'uptime_raw' => null,
            'duration_seconds' => null,
            'bytes_uploaded' => null,
            'bytes_downloaded' => null,
            'mb_uploaded' => null,
            'mb_downloaded' => null,
            'connected_at' => $access->starts_at?->toIso8601String(),
            'expires_at' => $access->expires_at?->toIso8601String(),
            'session_source' => 'entitlement',
            'access_type' => $accessType,
            'is_live' => false,
            'connection_status' => 'not_connected',
            'site_id' => $access->site_id,
            'site_name' => $access->site?->name,
            'router_id' => $access->router_id,
            'router_name' => $access->router?->name,
            'package_name' => $access->plan?->name,
            'can_terminate' => false,
            'termination_key' => null,
        ];
    }

    private function tenantId(): int
    {
        $user = Auth::user();
        $tenantId = $user?->current_tenant_id ?? $user?->tenant_id;

        if (! $tenantId && $user) {
            $tenantId = TenantUser::where('user_id', $user->id)
                ->where('status', 'active')
                ->value('tenant_id');
        }

        return (int) ($tenantId ?: Tenant::query()->value('id'));
    }

    /**
     * Parse RouterOS uptime string to seconds (e.g. "2d3h10m5s" → 183005).
     */
    private function parseUptime(string $uptime): int
    {
        $seconds = 0;
        if (preg_match('/(\d+)d/', $uptime, $m)) {
            $seconds += (int) $m[1] * 86400;
        }
        if (preg_match('/(\d+)h/', $uptime, $m)) {
            $seconds += (int) $m[1] * 3600;
        }
        if (preg_match('/(\d+)m/', $uptime, $m)) {
            $seconds += (int) $m[1] * 60;
        }
        if (preg_match('/(\d+)s/', $uptime, $m)) {
            $seconds += (int) $m[1];
        }

        return $seconds;
    }
}
