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
        $probeStatus = $payload['probe_status'];

        if ($probeStatus !== 'ok') {
            $apiStatus = 'unreachable';
            $router->api_status = $apiStatus;
            $eval = $this->evaluateHealth($router);

            $router->update([
                'api_status'   => $apiStatus,
                'health_score' => $eval['health_score'],
                'status'       => $router->status === 'disabled' ? 'disabled' : 'offline',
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

        if ($router->is_simulated) {
            $totalMem = (int) ($payload['total_memory'] ?? (128 * 1024 * 1024));
            $freeMem = (int) ($payload['free_memory'] ?? (73 * 1024 * 1024));
            $activePppoe = (int) ($payload['active_pppoe'] ?? 0);
            $activeHotspot = (int) ($payload['active_hotspot'] ?? 7);
            $telemetry = [
                'cpu_load'        => (int) ($payload['cpu_load'] ?? rand(8, 22)),
                'free_memory'     => $freeMem,
                'total_memory'    => $totalMem,
                'memory_used_pct' => $totalMem > 0 ? round((($totalMem - $freeMem) / $totalMem) * 100, 1) : 0.0,
                'active_pppoe'    => $activePppoe,
                'active_hotspot'  => $activeHotspot,
                'total_sessions'  => $activePppoe + $activeHotspot,
                'uptime'          => $payload['uptime'] ?? '1d 3h',
                'down_mbps'       => (float) ($payload['down_mbps'] ?? 3.1),
                'up_mbps'         => (float) ($payload['up_mbps'] ?? 0.2),
                'recorded_at'     => Carbon::now()->toIso8601String(),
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
            return;
        }

        $telemetry = [];
        foreach (['cpu_load', 'free_memory', 'total_memory', 'uptime', 'down_mbps', 'up_mbps'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] !== null) {
                $telemetry[$key] = $payload[$key];
            }
        }
        foreach (['active_pppoe', 'active_hotspot'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] !== null) {
                $telemetry[$key] = $payload[$key];
            }
        }
        foreach (['active_pppoe_available', 'active_hotspot_available'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] !== null) {
                $telemetry[$key] = (bool) $payload[$key];
            }
        }
        if (isset($payload['total_memory'], $payload['free_memory']) && (int) $payload['total_memory'] > 0) {
            $telemetry['memory_used_pct'] = round((((int) $payload['total_memory'] - (int) $payload['free_memory']) / (int) $payload['total_memory']) * 100, 1);
        }
        if (array_key_exists('active_pppoe', $payload) && array_key_exists('active_hotspot', $payload)) {
            $telemetry['total_sessions'] = (int) $payload['active_pppoe'] + (int) $payload['active_hotspot'];
        }
        $telemetry['recorded_at'] = Carbon::now()->toIso8601String();

        $router->api_status = 'authenticated';
        $router->last_seen_at = Carbon::now();
        $eval = $this->evaluateHealth($router);
        $router->update([
            'telemetry_live' => $telemetry,
            'last_seen_at'   => Carbon::now(),
            'api_status'     => 'authenticated',
            'health_score'   => $eval['health_score'],
            'status'         => $router->status === 'disabled' ? 'disabled' : $eval['status'],
        ]);
    }
}

