<?php

namespace App\Services\AI\Tools\Read;

use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Insights\InsightsTargetService;

final class InsightsTargetsTool implements ReadTool
{
    public function __construct(
        private readonly InsightsTargetService $targetService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'insights_targets',
            description: 'Revenue and subscriber targets for a month, with trailing 3-month averages.',
            label: 'Checking monthly targets...',
            parameters: [
                'properties' => [
                    'year' => ['type' => 'integer', 'min' => 2000, 'max' => 2100, 'description' => 'Target year (defaults to current).'],
                    'month' => ['type' => 'integer', 'min' => 1, 'max' => 12, 'description' => 'Target month 1-12 (defaults to current).'],
                    'include_trailing_averages' => ['type' => 'boolean', 'default' => true, 'description' => 'Include trailing 3-month averages.'],
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 5,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $localNow = $ctx->now->copy()->setTimezone($ctx->timezone());
        $year = (int) ($args['year'] ?? $localNow->year);
        $month = (int) ($args['month'] ?? $localNow->month);
        $includeAvg = (bool) ($args['include_trailing_averages'] ?? true);

        $targets = $this->targetService->getTargets($ctx->tenant, $year, $month);
        $data = [
            'year' => $year,
            'month' => $month,
            'currency' => $ctx->currency(),
            'target_revenue' => $targets['target_revenue'] ?? 0,
            'target_subscribers' => $targets['target_subscribers'] ?? 0,
            'is_configured' => (bool) ($targets['is_configured'] ?? false),
        ];

        if ($includeAvg) {
            $data['averages'] = $this->targetService->getTrailing3MonthAverages($ctx->tenant, $localNow);
        }

        if (! $data['is_configured'] && ! $includeAvg) {
            return ToolResult::empty("No targets configured for {$year}-".str_pad((string) $month, 2, '0', STR_PAD_LEFT).'.', $data, 'insights_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            "Targets for {$year}-".str_pad((string) $month, 2, '0', STR_PAD_LEFT).': '.($data['is_configured'] ? 'configured' : 'not configured').'.',
            $data,
            'insights_db',
            $ctx->now->toIso8601String()
        );
    }
}

