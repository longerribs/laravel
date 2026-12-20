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
use Illuminate\Validation\ValidationException;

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
     * Return active, non-simulated routers for the Go fleet poller.
     */
    public function pollTargets(): JsonResponse
    {
        $sslVerify = (bool) config('routeros.ssl_options.verify_peer', true);

        $targets = Router::query()
            ->where('is_simulated', false)
            ->where('status', '!=', 'disabled')
            ->get()
            ->map(function (Router $router) use ($sslVerify): ?array {
                $host = $router->tunnel_ip ?: ($router->management_ip ?: $router->hostname);
                if (! $host || ! $router->api_username || ! $router->secret_key) {
                    return null;
                }

                return [
                    'id'         => $router->id,
                    'host'       => $host,
                    'port'       => (int) ($router->api_port ?: ($router->api_ssl ? 8729 : 8728)),
                    'ssl'        => (bool) $router->api_ssl,
                    'username'   => $router->api_username,
                    'password'   => $router->secret_key,
                    'ssl_verify' => $sslVerify,
                ];
            })
            ->filter()
            ->values();

        return response()->json(['targets' => $targets]);
    }

    /**
     * Periodic telemetry heartbeat from Go fleet poller or RouterOS scheduler.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'router_id'              => ['required', 'integer', 'exists:routers,id'],
            'token'                  => ['nullable', 'string', 'max:512'],
            'probe_status'           => ['required', 'string', 'in:ok,unreachable,auth_failed'],
            'cpu_load'               => ['nullable', 'integer', 'min:0', 'max:100'],
            'free_memory'            => ['nullable', 'integer', 'min:0', 'max:9223372036854775807'],
            'total_memory'           => ['nullable', 'integer', 'min:0', 'max:9223372036854775807'],
            'active_pppoe'           => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'active_pppoe_available' => ['nullable', 'boolean'],
            'active_hotspot'         => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'active_hotspot_available' => ['nullable', 'boolean'],
            'uptime'                 => ['nullable', 'string', 'max:100'],
            'down_mbps'              => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'up_mbps'                => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'error'                  => ['nullable', 'string', 'max:500'],
        ]);

        $probeStatus = $validated['probe_status'];
        $countFields = ['active_pppoe', 'active_pppoe_available', 'active_hotspot', 'active_hotspot_available'];
        if ($probeStatus !== 'ok') {
            foreach ($countFields as $field) {
                if (array_key_exists($field, $validated) && $validated[$field] !== null) {
                    throw ValidationException::withMessages([$field => 'Count fields may only be reported for successful probes.']);
                }
            }
        } else {
            foreach (['active_pppoe', 'active_hotspot'] as $countField) {
                $availabilityField = $countField.'_available';
                $hasCount = array_key_exists($countField, $validated) && $validated[$countField] !== null;
                $hasAvailability = array_key_exists($availabilityField, $validated) && $validated[$availabilityField] !== null;

                if ($hasCount && ! $hasAvailability) {
                    throw ValidationException::withMessages([$availabilityField => 'Availability is required when a count is reported.']);
                }
                if ($hasAvailability && $validated[$availabilityField] && ! $hasCount) {
                    throw ValidationException::withMessages([$countField => 'Count is required when it is reported as available.']);
                }
                if ($hasAvailability && ! $validated[$availabilityField] && $hasCount) {
                    throw ValidationException::withMessages([$countField => 'Count must be omitted when it is reported as unavailable.']);
                }
            }
        }

        $router = Router::find((int) $validated['router_id']);
        if (! $router) {
            return response()->json(['error' => 'Router not found'], 404);
        }

        $configuredPollerToken = (string) config('routeros.poller_token', '');
        $bearerToken = (string) $request->bearerToken();
        $isPollerAuth = $configuredPollerToken !== '' && $bearerToken !== '' && hash_equals($configuredPollerToken, $bearerToken);

        $routerToken = (string) ($validated['token'] ?? '');
        $isRouterAuth = $router->tunnel_password && $routerToken !== '' && hash_equals((string) $router->tunnel_password, $routerToken);

        if (! $isPollerAuth && ! $isRouterAuth) {
            return response()->json(['error' => 'Unauthorized heartbeat'], 401);
        }

        $this->healthService->recordHeartbeat($router, $validated);

        return response()->json(['success' => true]);
    }
}

