<?php

namespace App\Modules\Network\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Router;
use App\Models\RouterEvent;
use App\Services\RouterOs\RouterHealthService;
use App\Services\RouterOs\RouterProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class RouterProvisioningController extends Controller
{
    public function __construct(
        private readonly RouterProvisioningService $provisioningService,
        private readonly RouterHealthService $healthService,
    ) {}

    /**
     * Download dynamic .rsc provisioning script.
     * Enforces single-token validation, no-cache headers, and download auditing.
     */
    public function download(Request $request, string $token, string $filename): Response
    {
        $router = $this->provisioningService->findRouterByToken($token);

        if (! $router) {
            abort(404, 'Invalid or expired provisioning token.');
        }

        $script = $this->provisioningService->generateScript($router);

        $router->update([
            'provisioning_status' => 'downloaded',
            'last_seen_at'        => Carbon::now(),
        ]);

        RouterEvent::create([
            'tenant_id'  => $router->tenant_id,
            'router_id'  => $router->id,
            'event_type' => 'script_download',
            'severity'   => 'info',
            'message'    => "Provisioning script [{$filename}] downloaded by IP: {$request->ip()}.",
            'metadata'   => ['ip' => $request->ip(), 'user_agent' => $request->userAgent()],
        ]);

        return response($script, 200, [
            'Content-Type'        => 'text/plain; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'              => 'no-cache',
        ]);
    }

    /**
     * Callback received from RouterOS script import completion.
     */
    public function callback(Request $request): JsonResponse
    {
        $routerId = (int) $request->input('router_id');
        $status = $request->input('status', 'applied');

        $router = Router::find($routerId);
        if (! $router) {
            return response()->json(['error' => 'Router not found'], 404);
        }

        $router->update([
            'provisioning_status' => 'applied',
            'last_provisioned_at' => Carbon::now(),
            'last_seen_at'        => Carbon::now(),
            'status'              => 'online',
        ]);

        RouterEvent::create([
            'tenant_id'  => $router->tenant_id,
            'router_id'  => $router->id,
            'event_type' => 'provision_complete',
            'severity'   => 'info',
            'message'    => "RouterOS provisioning script applied successfully on the router.",
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Periodic telemetry heartbeat from RouterOS scheduler.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $routerId = (int) $request->input('router_id');
        $router = Router::find($routerId);

        if (! $router) {
            return response()->json(['error' => 'Router not found'], 404);
        }

        $this->healthService->recordHeartbeat($router, $request->all());

        return response()->json(['success' => true]);
    }
}

