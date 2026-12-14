<?php

namespace App\Services\AI\Tools\Read;

use App\Models\Router;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\Support\WindowResolver;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Insights\NetworkTelemetryService;

final class NetworkTelemetryTool implements ReadTool
{
    public function __construct(
        private readonly NetworkTelemetryService $telemetry,
        private readonly WindowResolver $windows,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'network_telemetry',
            description: 'Network telemetry: online users now, bandwidth, top talkers, heatmap, sessions trend, or data trend. Not for revenue.',
            label: 'Checking network telemetry...',
            parameters: [
                'properties' => [
                    'metric' => [
                        'type' => 'string',
                        'enum' => ['online_now', 'bandwidth', 'usage_by_plan', 'top_talkers', 'heatmap', 'sessions_trend', 'data_trend'],
                        'description' => 'Telemetry metric to query.',
                    ],
                    'period' => [
                        'type' => 'string',
                        'enum' => WindowResolver::PERIODS,
                        'default' => 'monthly',
                        'description' => 'Time window preset or custom.',
                    ],
                    'start_date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD when period=custom.'],
                    'end_date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD when period=custom.'],
                    'service' => [
                        'type' => 'string',
                        'enum' => ['all', 'pppoe', 'hotspot'],
                        'default' => 'all',
                        'description' => 'Service filter.',
                    ],
                    'router_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Optional tenant-owned router ID.'],
                    'limit' => ['type' => 'integer', 'min' => 1, 'max' => 10, 'default' => 5, 'description' => 'Max rows for top_talkers (1-10).'],
                ],
                'required' => ['metric'],
            ],
            phase: 'a',
            maxRows: 12,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $metric = (string) $args['metric'];
        if ($metric === 'usage_by_plan') {
            return ToolResult::unsupported('Per-plan traffic is not available yet.', 'network_telemetry');
        }

        $routerId = $args['router_id'] ?? null;
        if ($routerId !== null) {
            $owned = Router::where('tenant_id', $ctx->tenant->id)->where('id', (int) $routerId)->exists();
            if (! $owned) {
                return ToolResult::notFound('Router not found in this workspace.');
            }
        }

        try {
            $window = $this->windows->resolve(
                (string) ($args['period'] ?? 'monthly'),
                $args['start_date'] ?? null,
                $args['end_date'] ?? null,
                $ctx->now,
                $ctx->timezone()
            );
        } catch (\InvalidArgumentException $e) {
            return ToolResult::failure(ToolResult::STATUS_INVALID_ARGS, $e->getMessage(), 'invalid_args');
        }

        $service = (string) ($args['service'] ?? 'all');
        $rId = $routerId ? (int) $routerId : null;
        $windowMeta = [
            'label' => $window['label'],
            'start' => $window['start']->toDateString(),
            'end' => $window['end']->toDateString(),
            'timezone' => $window['timezone'],
        ];

        return match ($metric) {
            'online_now' => $this->handleOnlineNow($ctx, $rId, $service, $windowMeta),
            'bandwidth' => $this->handleBandwidth($ctx, $window['start'], $window['end'], $rId, $service, $windowMeta),
            'top_talkers' => $this->handleTopTalkers($ctx, $window['start'], $window['end'], $rId, (int) ($args['limit'] ?? 5), $service, $windowMeta),
            'heatmap' => $this->handleHeatmap($ctx, $window['start'], $window['end'], $rId, $service, $windowMeta),
            'sessions_trend' => $this->handleSessionsTrend($ctx, $window['current_intervals'], $window['previous_intervals'], $rId, $service, $windowMeta),
            'data_trend' => $this->handleDataTrend($ctx, $window['current_intervals'], $window['previous_intervals'], $rId, $service, $windowMeta),
            default => ToolResult::unsupported("Unknown telemetry metric: {$metric}"),
        };
    }

    private function handleOnlineNow(ToolContext $ctx, ?int $routerId, string $service, array $windowMeta): ToolResult
    {
        $online = $this->telemetry->getOnlineNow($ctx->tenant, $routerId, $service);

        return ToolResult::ok(
            "Currently {$online} online session(s) ({$service}).",
            ['metric' => 'online_now', 'online' => $online, 'service' => $service, 'window' => $windowMeta],
            'radius_db',
            $ctx->now->toIso8601String()
        );
    }

    private function handleBandwidth(ToolContext $ctx, $start, $end, ?int $routerId, string $service, array $windowMeta): ToolResult
    {
        $bw = $this->telemetry->getBandwidthDistribution($ctx->tenant, $start, $end, $routerId, $service);
        $total = (float) ($bw['total_gb'] ?? 0);
        $data = array_merge(['metric' => 'bandwidth', 'service' => $service, 'window' => $windowMeta], $bw);

        if ($total <= 0.0) {
            return ToolResult::empty('No bandwidth usage recorded in this window.', $data, 'radius_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            "Total bandwidth in {$windowMeta['label']}: {$total} GB.",
            $data,
            'radius_db',
            $ctx->now->toIso8601String()
        );
    }

    private function handleTopTalkers(ToolContext $ctx, $start, $end, ?int $routerId, int $limit, string $service, array $windowMeta): ToolResult
    {
        $rows = array_values((array) $this->telemetry->getTopTalkers($ctx->tenant, $start, $end, $routerId, $limit, $service));
        if ($rows === []) {
            return ToolResult::empty('No subscriber traffic recorded in this window.', ['metric' => 'top_talkers', 'rows' => [], 'service' => $service, 'window' => $windowMeta], 'radius_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            'Top '.count($rows)." talker(s) for {$windowMeta['label']}.",
            ['metric' => 'top_talkers', 'rows' => $rows, 'service' => $service, 'window' => $windowMeta],
            'radius_db',
            $ctx->now->toIso8601String(),
            count($rows)
        );
    }

    private function handleHeatmap(ToolContext $ctx, $start, $end, ?int $routerId, string $service, array $windowMeta): ToolResult
    {
        $heatmap = $this->telemetry->getTrafficHeatmap($ctx->tenant, $start, $end, $routerId, $service);
        $peak = $heatmap['peak'] ?? null;

        return ToolResult::ok(
            "Traffic heatmap summary for {$windowMeta['label']}.",
            ['metric' => 'heatmap', 'peak' => $peak, 'service' => $service, 'window' => $windowMeta],
            'radius_db',
            $ctx->now->toIso8601String()
        );
    }

    private function handleSessionsTrend(ToolContext $ctx, array $current, array $previous, ?int $routerId, string $service, array $windowMeta): ToolResult
    {
        $series = $this->telemetry->getActiveSessionsTrend($ctx->tenant, $current, $previous, $routerId, $service);

        return ToolResult::ok(
            "Active sessions trend for {$windowMeta['label']}.",
            ['metric' => 'sessions_trend', 'series' => $series, 'service' => $service, 'window' => $windowMeta],
            'radius_db',
            $ctx->now->toIso8601String()
        );
    }

    private function handleDataTrend(ToolContext $ctx, array $current, array $previous, ?int $routerId, string $service, array $windowMeta): ToolResult
    {
        $series = $this->telemetry->getDataUsageTrend($ctx->tenant, $current, $previous, $routerId, $service);

        return ToolResult::ok(
            "Data usage trend for {$windowMeta['label']}.",
            ['metric' => 'data_trend', 'series' => $series, 'service' => $service, 'window' => $windowMeta],
            'radius_db',
            $ctx->now->toIso8601String()
        );
    }
}

