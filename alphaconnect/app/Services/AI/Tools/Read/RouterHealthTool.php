<?php

namespace App\Services\AI\Tools\Read;

use App\Models\Router;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\RouterOs\RouterHealthService;

final class RouterHealthTool implements ReadTool
{
    public function __construct(
        private readonly RouterHealthService $healthService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'router_health',
            description: 'Stored health status for routers: online/offline signal, SSTP, API, RADIUS, and health score. Last known telemetry, not a live probe.',
            label: 'Checking router health...',
            parameters: [
                'properties' => [
                    'router_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Optional tenant-owned router ID.'],
                    'status' => [
                        'type' => 'string',
                        'enum' => ['all', 'online', 'offline'],
                        'default' => 'all',
                        'description' => 'Filter by evaluated status.',
                    ],
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 10,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $query = Router::where('tenant_id', $ctx->tenant->id)->orderBy('name');
        if (isset($args['router_id'])) {
            $query->where('id', (int) $args['router_id']);
        }

        $routers = $query->get();
        if ($routers->isEmpty()) {
            return isset($args['router_id'])
                ? ToolResult::notFound('Router not found in this workspace.')
                : ToolResult::empty('No routers configured in this workspace.', ['routers' => [], 'live' => false], 'stored_telemetry');
        }

        $statusFilter = (string) ($args['status'] ?? 'all');
        $rows = [];
        $maxSeenAt = null;

        foreach ($routers as $router) {
            $eval = $this->healthService->evaluateHealth($router);
            if ($statusFilter !== 'all' && ($eval['status'] ?? null) !== $statusFilter) {
                continue;
            }
            if ($router->last_seen_at && ($maxSeenAt === null || $router->last_seen_at->greaterThan($maxSeenAt))) {
                $maxSeenAt = $router->last_seen_at;
            }
            $rows[] = [
                'name' => $router->name,
                'status' => $eval['status'] ?? 'offline',
                'health_score' => $eval['health_score'] ?? 0,
                'heartbeat_age_minutes' => $router->last_seen_at ? (int) $router->last_seen_at->diffInMinutes($ctx->now) : null,
                'sstp' => $eval['sstp_connected'] ?? false,
                'api' => $eval['api_reachable'] ?? false,
                'radius' => $eval['radius_active'] ?? false,
                'simulated' => (bool) $router->is_simulated,
            ];
        }

        if ($rows === []) {
            return ToolResult::empty("No routers matched status={$statusFilter}.", ['routers' => [], 'live' => false], 'stored_telemetry');
        }

        $capped = array_slice($rows, 0, 10);

        return ToolResult::ok(
            'Stored telemetry for '.count($capped).' router(s) (not a live probe).',
            ['routers' => $capped, 'live' => false],
            'stored_telemetry',
            $maxSeenAt?->toIso8601String() ?? $ctx->now->toIso8601String(),
            count($capped),
            count($rows) > count($capped)
        );
    }
}

