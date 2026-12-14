<?php

namespace App\Services\AI\Tools\Read;

use App\Models\Router;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\Support\PayloadShaper;
use App\Services\AI\Tools\Support\WindowResolver;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Insights\RevenueAnalyticsService;

final class TopPerformersTool implements ReadTool
{
    public function __construct(
        private readonly RevenueAnalyticsService $revenueService,
        private readonly WindowResolver $windows,
        private readonly PayloadShaper $shaper,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'top_performers',
            description: 'Ranked top packages or top paying customers for a period.',
            label: 'Checking top performers...',
            parameters: [
                'properties' => [
                    'type' => [
                        'type' => 'string',
                        'enum' => ['packages', 'customers'],
                        'description' => 'Whether to rank packages or customers.',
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
                    'limit' => ['type' => 'integer', 'min' => 1, 'max' => 10, 'default' => 5, 'description' => 'Max rows (1-10).'],
                ],
                'required' => ['type'],
            ],
            phase: 'a',
            maxRows: 10,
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

        $type = (string) $args['type'];
        $service = (string) ($args['service'] ?? 'all');
        $limit = (int) ($args['limit'] ?? 5);

        $raw = $type === 'customers'
            ? $this->revenueService->getTopCustomers($ctx->tenant, $service, $window['start'], $window['end'], $routerId ? (int) $routerId : null, $limit)
            : $this->revenueService->getTopPackages($ctx->tenant, $service, $window['start'], $window['end'], $routerId ? (int) $routerId : null, $limit);

        $rows = [];
        foreach (array_values((array) $raw) as $idx => $item) {
            $item = (array) $item;
            $name = (string) ($item['name'] ?? $item['package_name'] ?? $item['customer_name'] ?? 'Unknown');
            // Never expose raw MSISDN if an unlinked customer row used phone as fallback key
            if (preg_match('/^\+?\d{7,15}$/', preg_replace('/\s+/', '', $name) ?? '')) {
                $name = 'Customer '.($this->shaper->redactPhone($name) ?? '***');
            }
            $rows[] = [
                'rank' => $idx + 1,
                'name' => $name,
                'amount' => $item['amount'] ?? $item['revenue'] ?? $item['spent'] ?? $item['total'] ?? 0,
                'count' => $item['count'] ?? $item['payments'] ?? $item['purchases'] ?? null,
                'percentage' => $item['percentage'] ?? null,
            ];
        }

        $windowMeta = [
            'label' => $window['label'],
            'start' => $window['start']->toDateString(),
            'end' => $window['end']->toDateString(),
            'timezone' => $window['timezone'],
        ];

        if ($rows === []) {
            return ToolResult::empty("No {$type} data found for {$window['label']}.", ['type' => $type, 'rows' => [], 'window' => $windowMeta], 'insights_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            'Found '.count($rows)." top {$type} for {$window['label']}.",
            ['type' => $type, 'currency' => $ctx->currency(), 'rows' => $rows, 'window' => $windowMeta],
            'insights_db',
            $ctx->now->toIso8601String(),
            count($rows)
        );
    }
}

