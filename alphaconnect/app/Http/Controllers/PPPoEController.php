<?php

namespace App\Http\Controllers;

use App\Models\PPPoEService;
use App\Models\Customer;
use App\Models\RadiusIdentity;
use App\Repositories\PPPoESubscriberRepository;
use App\Repositories\PPPoESessionRepository;
use App\Http\Requests\PPPoE\StorePPPoERequest;
use App\Http\Requests\PPPoE\UpdatePPPoERequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PPPoEController
 *
 * REST API endpoints for PPPoE subscriber management and live session monitoring.
 *
 * Endpoints:
 * - POST   /api/pppoe                              → Create subscriber
 * - GET    /api/pppoe                              → List subscribers
 * - GET    /api/pppoe/{id}                         → Get subscriber detail
 * - PUT    /api/pppoe/{id}                         → Update subscriber
 * - PATCH  /api/pppoe/{id}/suspend                 → Suspend subscriber
 * - PATCH  /api/pppoe/{id}/reactivate              → Reactivate subscriber
 * - DELETE /api/pppoe/{id}                         → Terminate subscriber
 * - GET    /api/pppoe/sessions                     → List active sessions
 * - GET    /api/pppoe/sessions/{username}          → Get session detail
 * - GET    /api/pppoe/sessions/metrics/summary     → Get dashboard KPIs
 * - POST   /api/pppoe/sessions/{username}/terminate → Force close session
 */
class PPPoEController extends Controller
{
    public function __construct(
        protected PPPoESubscriberRepository $subscriberRepository,
        protected PPPoESessionRepository $sessionRepository,
    ) {}

    /**
     * POST /api/pppoe
     * Create new PPPoE subscriber
     */
    public function store(StorePPPoERequest $request): JsonResponse
    {
        $customer = Customer::findOrFail($request->input('customer_id'));

        // Verify tenant authorization
        $this->authorize('manage', $customer);

        $service = $this->subscriberRepository->create($customer, $request->validated());

        return response()->json([
            'success' => true,
            'message' => "PPPoE subscriber '{$service->username}' created successfully",
            'data' => $this->formatPPPoEService($service),
        ], 201);
    }

    /**
     * GET /api/pppoe
     * List PPPoE subscribers (with filters)
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = Auth::user()->current_tenant_id ?? Auth::user()->tenant_id;

        $filters = [
            'status' => $request->query('status'),
            'customer_id' => $request->query('customer_id'),
            'search' => $request->query('search'),
        ];

        $page = $request->query('page', 1);
        $perPage = min($request->query('per_page', 50), 100); // Max 100

        $subscribers = $this->subscriberRepository->getAll($tenantId, $filters, $perPage);

        return response()->json([
            'success' => true,
            'data' => $subscribers->items(),
            'pagination' => [
                'total' => $subscribers->total(),
                'per_page' => $subscribers->perPage(),
                'current_page' => $subscribers->currentPage(),
                'last_page' => $subscribers->lastPage(),
            ],
        ]);
    }

    /**
     * GET /api/pppoe/{id}
     * Get PPPoE subscriber detail with linked sessions
     */
    public function show(int $id): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        // Verify authorization
        $this->authorize('manage', $service->networkService->customer);

        // Get active sessions for this subscriber
        $activeSessions = $this->sessionRepository->getSessionByUsername($service->username);

        return response()->json([
            'success' => true,
            'data' => array_merge(
                $this->formatPPPoEService($service),
                ['active_session' => $activeSessions]
            ),
        ]);
    }

    /**
     * PUT /api/pppoe/{id}
     * Update PPPoE subscriber (username, password, MAC, IP)
     */
    public function update(int $id, UpdatePPPoERequest $request): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        // Verify authorization
        $this->authorize('manage', $service->networkService->customer);

        // Check username uniqueness if changing
        if (isset($request->validated()['username']) && $request->validated()['username'] !== $service->username) {
            if (!$this->subscriberRepository->isUsernameAvailable($request->validated()['username'], $service->tenant_id, $id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Username already in use',
                    'errors' => ['username' => ['This username is already taken']],
                ], 422);
            }
        }

        $service = $this->subscriberRepository->update($service, $request->validated());

        return response()->json([
            'success' => true,
            'message' => "PPPoE subscriber '{$service->username}' updated successfully",
            'data' => $this->formatPPPoEService($service),
        ]);
    }

    /**
     * PATCH /api/pppoe/{id}/suspend
     * Suspend PPPoE subscriber
     */
    public function suspend(int $id): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        // Verify authorization
        $this->authorize('manage', $service->networkService->customer);

        if ($service->networkService->status === 'suspended') {
            return response()->json(['success' => false, 'message' => 'Service already suspended'], 409);
        }

        $service = $this->subscriberRepository->suspend($service);

        return response()->json([
            'success' => true,
            'message' => "PPPoE subscriber '{$service->username}' suspended",
            'data' => $this->formatPPPoEService($service),
        ]);
    }

    /**
     * PATCH /api/pppoe/{id}/reactivate
     * Reactivate PPPoE subscriber
     */
    public function reactivate(int $id): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        // Verify authorization
        $this->authorize('manage', $service->networkService->customer);

        if ($service->networkService->status !== 'suspended') {
            return response()->json(['success' => false, 'message' => 'Service is not suspended'], 409);
        }

        $service = $this->subscriberRepository->reactivate($service);

        return response()->json([
            'success' => true,
            'message' => "PPPoE subscriber '{$service->username}' reactivated",
            'data' => $this->formatPPPoEService($service),
        ]);
    }

    /**
     * DELETE /api/pppoe/{id}
     * Terminate PPPoE subscriber (hard delete from RADIUS)
     */
    public function destroy(int $id): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        // Verify authorization
        $this->authorize('manage', $service->networkService->customer);

        $username = $service->username;
        $this->subscriberRepository->terminate($service);

        return response()->json([
            'success' => true,
            'message' => "PPPoE subscriber '{$username}' terminated and deprovisioned",
        ]);
    }

    /**
     * GET /api/pppoe/sessions
     * List all active PPPoE sessions
     */
    public function listSessions(Request $request): JsonResponse
    {
        $page = $request->query('page', 1);
        $perPage = min($request->query('per_page', 50), 100);

        $sessions = $this->sessionRepository->getActiveSessions($perPage, $page);

        return response()->json([
            'success' => true,
            'data' => $sessions->items(),
            'pagination' => [
                'total' => $sessions->total(),
                'per_page' => $sessions->perPage(),
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
            ],
        ]);
    }

    /**
     * GET /api/pppoe/sessions/{username}
     * Get all active sessions for a specific username
     * Returns array (supports multiple concurrent sessions per subscriber)
     */
    public function showSession(string $username): JsonResponse
    {
        // Return ALL active sessions for the username, not just the latest one
        $sessions = $this->sessionRepository->getSessionsByUsername($username);

        return response()->json([
            'success' => true,
            'data' => $sessions,
            'count' => count($sessions),
        ]);
    }

    /**
     * GET /api/pppoe/sessions/metrics/summary
     * Get dashboard KPIs
     */
    public function getSessionMetrics(): JsonResponse
    {
        $metrics = $this->sessionRepository->getSessionMetrics();

        return response()->json([
            'success' => true,
            'data' => $metrics,
        ]);
    }

    /**
     * POST /api/pppoe/sessions/terminate-by-id
     * Force close a specific active session by acctuniqueid.
     *
     * Delegates to ActiveSessionsController::terminatePPPoE to ensure live RouterOS
     * session disconnection without fabricating synthetic RADIUS accounting stops.
     *
     * Accepts: { "acctuniqueid": "<id>" }
     */
    public function terminateSession(Request $request): JsonResponse
    {
        return app(ActiveSessionsController::class)->terminatePPPoE($request);
    }

    /**
     * GET /api/pppoe/{id}/usage
     * Get per-user historical RADIUS usage summary for subscriber dashboard
     *
     * Returns lifetime totals, daily/monthly usage chart data,
     * current session, and session count.
     */
    public function getSubscriberUsage(int $id, Request $request): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        $this->authorize('manage', $service->networkService->customer);

        $usage = $this->sessionRepository->getSubscriberUsage(
            $service->username,
            $request->query('days', 30)
        );

        return response()->json([
            'success'  => true,
            'username' => $service->username,
            'data'     => $usage,
        ]);
    }

    /**
     * POST /api/pppoe/check-username
     * Check if username is available
     */
    public function checkUsername(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string|min:3|max:150',
            'exclude_id' => 'nullable|integer',
        ]);

        $tenantId = Auth::user()->current_tenant_id ?? Auth::user()->tenant_id;
        $available = $this->subscriberRepository->isUsernameAvailable(
            $request->input('username'),
            $tenantId,
            $request->input('exclude_id')
        );

        return response()->json([
            'success' => true,
            'available' => $available,
        ]);
    }

    /**
     * GET /api/pppoe/{id}/sync-logs
     * Get RADIUS sync history for a subscriber
     */
    public function getSyncLogs(int $id, Request $request): JsonResponse
    {
        $service = $this->subscriberRepository->getById($id);

        if (!$service) {
            return response()->json(['success' => false, 'message' => 'PPPoE service not found'], 404);
        }

        // Verify authorization
        $this->authorize('manage', $service->networkService->customer);

        $page = $request->query('page', 1);
        $perPage = min($request->query('per_page', 50), 100);

        $logs = \Illuminate\Support\Facades\DB::table('pppoe_sync_logs')
            ->where('pppoe_service_id', $id)
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'pagination' => [
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
            ],
        ]);
    }

    /**
     * Helper: Format PPPoEService for API response
     */
    protected function formatPPPoEService(PPPoEService $service): array
    {
        $networkService = $service->networkService;
        $customer = $networkService->customer;

        return [
            'id' => $service->id,
            'username' => $service->username,
            'service_name' => $service->service_name,
            'mac_address' => $service->mac_address,
            'static_ip' => $service->static_ip,
            'status' => $networkService->status,
            'provision_status' => $networkService->provision_status,
            'customer' => [
                'id' => $customer->id,
                'account_number' => $customer->account_number,
                'name' => $customer->name,
                'phone' => $customer->phone,
            ],
            'created_at' => $service->created_at->toIso8601String(),
            'updated_at' => $service->updated_at->toIso8601String(),
        ];
    }
}
