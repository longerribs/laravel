<?php

namespace App\Services\RouterOs;

use App\Models\Router;
use App\Models\RouterEvent;
use Illuminate\Support\Carbon;

class RouterHealthService
{
    /**
     * Compute multi-signal status and health score (0-100).
     *
     * Evaluates:
     * - Heartbeat (recent contact within last 5 minutes)
     * - SSTP (tunnel connectivity)
     * - RouterOS API (SSL reachability)
     * - RADIUS (AAA active status)
     */
    public function evaluateHealth(Router $router): array
    {
        $now = Carbon::now();
        $isHeartbeatRecent = $router->last_seen_at && $router->last_seen_at->diffInMinutes($now) <= 5;
        $isSstpConnected = $router->sstp_status === 'connected';
        $isApiReachable = $router->api_status === 'reachable' || $router->api_status === 'authenticated';
        $isRadiusActive = $router->radius_status === 'active';

        // In simulation mode, mark reachable if active
        if ($router->is_simulated && $router->status === 'online') {
            $isHeartbeatRecent = true;
            $isSstpConnected = true;
            $isApiReachable = true;
            $isRadiusActive = true;
        }

        $score = 100;
        if (! $isHeartbeatRecent) {
            $score -= 35;
        }
        if (! $isSstpConnected) {
            $score -= 25;
        }
        if (! $isApiReachable) {
            $score -= 20;
        }
        if (! $isRadiusActive) {
            $score -= 20;
        }

        $score = max(0, $score);

        $overallStatus = match (true) {
            $router->status === 'disabled' => 'disabled',
            $score >= 70                   => 'online',
            $score > 0                     => 'online', // degraded but reachable
            default                        => 'offline',
        };

        return [
            'health_score'     => $score,
            'status'           => $overallStatus,
            'heartbeat_recent' => $isHeartbeatRecent,
            'sstp_connected'   => $isSstpConnected,
            'api_reachable'    => $isApiReachable,
            'radius_active'    => $isRadiusActive,
        ];
    }

    /**
     * Update router telemetry and health score from incoming heartbeat payload.
     */
    public function recordHeartbeat(Router $router, array $payload): void
    {
        $probeStatus = $payload['probe_status'] ?? 'ok';

        if ($probeStatus !== 'ok') {
            $apiStatus = $probeStatus === 'auth_failed' ? 'error' : 'unreachable';
            $router->api_status = $apiStatus;
            $eval = $this->evaluateHealth($router);

            $router->update([
                'api_status'   => $apiStatus,
                'health_score' => $eval['health_score'],
                'status'       => $router->status === 'disabled' ? 'disabled' : ($eval['heartbeat_recent'] ? 'online' : 'offline'),
            ]);

            RouterEvent::create([
                'tenant_id'  => $router->tenant_id,
                'router_id'  => $router->id,
                'event_type' => 'probe_failed',
                'severity'   => 'warning',
                'message'    => "RouterOS poller probe failed ({$probeStatus}): " . ($payload['error'] ?? 'connection failed'),
            ]);

            return;
        }

        $totalMem = (int) ($payload['total_memory'] ?? (128 * 1024 * 1024));
        $freeMem = (int) ($payload['free_memory'] ?? ($router->is_simulated ? 73 * 1024 * 1024 : 0));
        $memPct = $totalMem > 0 ? round((($totalMem - $freeMem) / $totalMem) * 100, 1) : 0.0;

        $cpu = $payload['cpu_load'] ?? ($router->is_simulated ? rand(8, 22) : 0);
        $activePppoe = (int) ($payload['active_pppoe'] ?? 0);
        $activeHotspot = (int) ($payload['active_hotspot'] ?? ($router->is_simulated ? 7 : 0));
        $uptime = $payload['uptime'] ?? ($router->is_simulated ? '1d 3h' : 'unknown');

        $telemetry = [
            'cpu_load'          => (int) $cpu,
            'free_memory'       => $freeMem,
            'total_memory'      => $totalMem,
            'memory_used_pct'   => $memPct,
            'active_pppoe'      => $activePppoe,
            'active_hotspot'    => $activeHotspot,
            'total_sessions'    => $activePppoe + $activeHotspot,
            'uptime'            => $uptime,
            'down_mbps'         => (float) ($payload['down_mbps'] ?? ($router->is_simulated ? 3.1 : 0.0)),
            'up_mbps'           => (float) ($payload['up_mbps'] ?? ($router->is_simulated ? 0.2 : 0.0)),
            'recorded_at'       => Carbon::now()->toIso8601String(),
        ];

        $router->update([
            'telemetry_live' => $telemetry,
            'last_seen_at'   => Carbon::now(),
            'status'         => 'online',
            'sstp_status'    => 'connected',
            'api_status'     => 'authenticated',
            'radius_status'  => 'active',
            'health_score'   => 100,
        ]);
    }
}

