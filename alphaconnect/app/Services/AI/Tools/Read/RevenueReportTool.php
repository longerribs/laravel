<?php

namespace App\Services\AI\Tools\Read;

use App\Models\Router;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\Support\WindowResolver;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Insights\RevenueAnalyticsService;

final class RevenueReportTool implements ReadTool
{
    public function __construct(
        private readonly RevenueAnalyticsService $revenueService,
        private readonly WindowResolver $windows,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'revenue_report',
            description: 'Revenue and payment KPIs, payment trend, revenue mix, or payment methods for a period.',
            label: 'Checking revenue...',
            parameters: [
                'properties' => [
                    'report' => [
                        'type' => 'string',
                        'enum' => ['kpis', 'trend', 'mix', 'methods'],
                        'default' => 'kpis',
                        'description' => 'Which revenue report to return.',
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
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 12,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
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

        $report = (string) ($args['report'] ?? 'kpis');
        $service = (string) ($args['service'] ?? 'all');
        $start = $window['start'];
        $end = $window['end'];

        $windowMeta = [
            'label' => $window['label'],
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'timezone' => $window['timezone'],
        ];

        if ($report === 'trend') {
            if (($args['period'] ?? 'monthly') === 'daily') {
                return ToolResult::failure(ToolResult::STATUS_INVALID_ARGS, 'Trend report is not supported for daily period.', 'invalid_args');
            }
            $trend = $this->revenueService->getPaymentsTrend(
                $ctx->tenant,
                $service,
                $window['current_intervals'],
                $window['previous_intervals'],
                $routerId ? (int) $routerId : null
            );

            return ToolResult::ok(
                "Payment trend for {$window['label']}.",
                ['report' => 'trend', 'service' => $service, 'window' => $windowMeta, 'trend' => $trend],
                'insights_db',
                $ctx->now->toIso8601String()
            );
        }

        if ($report === 'mix') {
            $mix = $this->revenueService->getRevenueMix($ctx->tenant, $start, $end, $routerId ? (int) $routerId : null, $service);

            return ToolResult::ok(
                "Revenue mix for {$window['label']}.",
                ['report' => 'mix', 'service' => $service, 'window' => $windowMeta, 'mix' => $mix],
                'insights_db',
                $ctx->now->toIso8601String()
            );
        }

        if ($report === 'methods') {
            $methods = $this->revenueService->getPaymentMethods($ctx->tenant, $start, $end, $routerId ? (int) $routerId : null, $service);

            return ToolResult::ok(
                "Payment methods for {$window['label']}.",
                ['report' => 'methods', 'service' => $service, 'window' => $windowMeta, 'payment_methods' => $methods],
                'insights_db',
                $ctx->now->toIso8601String()
            );
        }

        $kpis = $this->revenueService->getCommercialKpis($ctx->tenant, $service, $start, $end, $routerId ? (int) $routerId : null);
        $paymentCount = (int) ($kpis['payment_count'] ?? 0);
        $revenue = (float) ($kpis['revenue'] ?? 0);

        $data = [
            'report' => 'kpis',
            'service' => $service,
            'currency' => $ctx->currency(),
            'revenue' => $revenue,
            'revenue_formatted' => $kpis['revenue_formatted'] ?? null,
            'mrr' => $kpis['mrr'] ?? 0,
            'arpu' => $kpis['arpu'] ?? 0,
            'revenue_this_month' => $kpis['revenue_this_month'] ?? 0,
            'projected_month_revenue' => $kpis['projected_month_revenue'] ?? 0,
            'pace_pct' => $kpis['pace_pct'] ?? 0,
            'payment_count' => $paymentCount,
            'window' => $windowMeta,
        ];

        if ($paymentCount === 0 && $revenue <= 0.0) {
            return ToolResult::empty('No revenue recorded in this window.', $data, 'insights_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            "Revenue for {$window['label']}: {$ctx->currency()} ".number_format($revenue, 2)." across {$paymentCount} payments.",
            $data,
            'insights_db',
            $ctx->now->toIso8601String()
        );
    }
}

