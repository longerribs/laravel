<?php

namespace App\Services\AI\Tools\Read;

use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\Support\WindowResolver;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Analytics\CustomerActivityService;
use App\Services\Analytics\CustomerChurnService;
use App\Services\Analytics\CustomerGrowthService;
use App\Services\Analytics\CustomerRetentionService;

final class CustomerAnalyticsTool implements ReadTool
{
    public function __construct(
        private readonly CustomerChurnService $churnService,
        private readonly CustomerGrowthService $growthService,
        private readonly CustomerRetentionService $retentionService,
        private readonly CustomerActivityService $activityService,
        private readonly WindowResolver $windows,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'customer_analytics',
            description: 'Churn, growth, retention or activity analytics for hotspot or PPPoE customers.',
            label: 'Checking customer analytics...',
            parameters: [
                'properties' => [
                    'metric' => [
                        'type' => 'string',
                        'enum' => ['churn', 'growth', 'retention', 'activity'],
                        'description' => 'Customer analytics metric.',
                    ],
                    'service' => [
                        'type' => 'string',
                        'enum' => ['hotspot', 'pppoe'],
                        'default' => 'hotspot',
                        'description' => 'Service type (hotspot or pppoe).',
                    ],
                    'period' => [
                        'type' => 'string',
                        'enum' => WindowResolver::PERIODS,
                        'default' => 'monthly',
                        'description' => 'Time window preset or custom.',
                    ],
                    'start_date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD when period=custom.'],
                    'end_date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD when period=custom.'],
                    'inactivity_days' => ['type' => 'integer', 'min' => 1, 'max' => 365, 'default' => 60, 'description' => 'Inactivity threshold in days (churn/activity only).'],
                ],
                'required' => ['metric'],
            ],
            phase: 'a',
            maxRows: 12,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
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

        $metric = (string) $args['metric'];
        $service = (string) ($args['service'] ?? 'hotspot');
        $helperPeriod = $window['helper_period'];
        $startStr = $window['start']->toDateString();
        $endStr = $window['end']->toDateString();
        $inactivityDays = (int) ($args['inactivity_days'] ?? 60);

        $raw = match ($metric) {
            'churn' => $this->churnService->getChurnData($ctx->tenant, $service, $helperPeriod, $startStr, $endStr, $inactivityDays),
            'growth' => $this->growthService->getGrowthData($ctx->tenant, $service, $helperPeriod, $startStr, $endStr),
            'retention' => $this->retentionService->getRetentionData($ctx->tenant, $service, $helperPeriod, $startStr, $endStr),
            'activity' => $this->activityService->getActivityData($ctx->tenant, $service, $helperPeriod, $startStr, $endStr, $inactivityDays),
            default => [],
        };

        $series = array_slice(array_values((array) ($raw['series'] ?? $raw['intervals'] ?? [])), -12);
        $summaryData = $raw['summary'] ?? [];
        unset($raw['series'], $raw['intervals']);

        $data = [
            'metric' => $metric,
            'service' => $service,
            'window' => [
                'label' => $window['label'],
                'start' => $startStr,
                'end' => $endStr,
                'timezone' => $window['timezone'],
            ],
            'summary_metrics' => $summaryData !== [] ? $summaryData : $raw,
            'series' => $series,
        ];

        if ($series === [] && empty($summaryData)) {
            return ToolResult::empty("No {$metric} analytics data available for {$service}.", $data, 'analytics_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            "Customer {$metric} analytics ({$service}) for {$window['label']}.",
            $data,
            'analytics_db',
            $ctx->now->toIso8601String(),
            count($series)
        );
    }
}

