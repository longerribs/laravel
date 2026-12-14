<?php

namespace App\Services\AI\Tools\Read;

use App\Models\HotspotSite;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\RouterOs\HotspotSessionService;
use InvalidArgumentException;
use RuntimeException;

final class ListHotspotSessionsTool implements ReadTool
{
    public function __construct(
        private readonly HotspotSessionService $hotspotSessionService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'list_hotspot_sessions',
            description: 'List active hotspot sessions on one hotspot site (live router query).',
            label: 'Checking live hotspot sessions...',
            parameters: [
                'properties' => [
                    'site_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Hotspot site ID (optional if workspace has only one site).'],
                    'search' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Optional username substring filter.'],
                    'limit' => ['type' => 'integer', 'min' => 1, 'max' => 50, 'default' => 25, 'description' => 'Max rows (1-50).'],
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 25,
            timeoutClass: 'slow',
            requiresLiveRouter: true,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        if (! (bool) ($ctx->flags['live_router_calls'] ?? $ctx->liveRouter)) {
            return ToolResult::disabled('Live router access is disabled in this environment.');
        }

        $tenantId = (int) $ctx->tenant->id;
        if (isset($args['site_id'])) {
            $site = HotspotSite::where('tenant_id', $tenantId)->where('id', (int) $args['site_id'])->first();
            if (! $site) {
                return ToolResult::notFound('Hotspot site not found in this workspace.');
            }
        } else {
            $sites = HotspotSite::where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name', 'router_id', 'hotspot_server_name']);
            if ($sites->isEmpty()) {
                return ToolResult::empty('No hotspot sites configured in this workspace.', ['rows' => []], 'routeros');
            }
            if ($sites->count() > 1) {
                return new ToolResult(
                    status: ToolResult::STATUS_NEEDS_SITE,
                    summary: 'Multiple hotspot sites exist. Ask the user which site to check.',
                    data: [
                        'sites' => $sites->map(fn (HotspotSite $s): array => ['id' => $s->id, 'name' => $s->name])->all(),
                    ],
                    source: 'routeros',
                    asOf: $ctx->now->toIso8601String(),
                );
            }
            $site = $sites->first();
        }

        if ($site->router && (int) $site->router->tenant_id !== $tenantId) {
            return ToolResult::notFound('Hotspot site router does not belong to this workspace.');
        }

        try {
            $rawRows = $this->hotspotSessionService->list($site);
        } catch (InvalidArgumentException|RuntimeException|\Throwable) {
            return ToolResult::unavailable('The hotspot router could not be reached right now.', 'router_unavailable', 'routeros');
        }

        $search = isset($args['search']) ? strtolower(trim((string) $args['search'])) : '';
        $limit = (int) ($args['limit'] ?? 25);
        $rows = [];

        foreach ($rawRows as $row) {
            $row = (array) $row;
            $user = (string) ($row['user'] ?? '');
            if ($search !== '' && ! str_contains(strtolower($user), $search)) {
                continue;
            }
            $rows[] = [
                'user' => $user,
                'uptime' => $row['uptime'] ?? null,
                'bytes_in' => (int) ($row['bytes-in'] ?? $row['bytes_in'] ?? 0),
                'bytes_out' => (int) ($row['bytes-out'] ?? $row['bytes_out'] ?? 0),
                'server' => $row['server'] ?? $site->hotspot_server_name,
            ];
            if (count($rows) >= $limit) {
                break;
            }
        }

        $simulated = (bool) ($site->router?->is_simulated ?? config('routeros.simulation_mode', false));
        $data = [
            'site' => ['id' => $site->id, 'name' => $site->name],
            'rows' => $rows,
            'simulated' => $simulated,
        ];

        if ($rows === []) {
            return ToolResult::empty("No active hotspot sessions on '{$site->name}'.", $data, 'routeros', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            'Found '.count($rows)." active hotspot session(s) on '{$site->name}'".($simulated ? ' (simulated).' : '.'),
            $data,
            'routeros',
            $ctx->now->toIso8601String(),
            count($rows),
            count($rawRows) > count($rows)
        );
    }
}

