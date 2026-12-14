<?php

namespace App\Services\AI\Tools\Read;

use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\Support\WindowResolver;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Insights\RouterPerformanceService;

final class RouterPerformanceTool implements ReadTool
{
    public function __construct(
        private readonly RouterPerformanceService $performanceService,
        private readonly WindowResolver $windows,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'router_performance',
            description: 'Per-router revenue, subscribers, sessions and data usage for a period.',
            label: 'Checking router performance...',
            parameters: [
                'properties' => [
                    'period' => [
                        'type' => 'string',
                        'enum' => WindowResolver::PERIODS,
                        'default' => 'monthly',
                        'description' => 'Time window preset or custom.',
                    ],
                    'start_date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD when period=custom.'],
                    'end_date' => ['type' => 'string', 'format' => 'date', 'description' => 'YYYY-MM-DD when period=custom.'],
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 10,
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

        $table = $this->performanceService->getPerformanceTable($ctx->tenant, $window['start'], $window['end']);
        $allRows = array_values((array) ($table['rows'] ?? $table));
        $windowMeta = [
            'label' => $window['label'],
            'start' => $window['start']->toDateString(),
            'end' => $window['end']->toDateString(),
            'timezone' => $window['timezone'],
        ];

        if ($allRows === []) {
            return ToolResult::empty('No routers found for this workspace.', ['rows' => [], 'window' => $windowMeta], 'insights_db', $ctx->now->toIso8601String());
        }

        $capped = array_slice($allRows, 0, 10);
        $otherCount = max(0, count($allRows) - count($capped));

        return ToolResult::ok(
            'Loaded performance for '.count($capped)." router(s) in {$window['label']}.",
            [
                'rows' => $capped,
                'other_routers' => $otherCount,
                'currency' => $ctx->currency(),
                'window' => $windowMeta,
            ],
            'insights_db',
            $ctx->now->toIso8601String(),
            count($capped),
            $otherCount > 0
        );
    }
}

