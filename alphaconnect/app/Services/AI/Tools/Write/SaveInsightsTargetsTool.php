<?php

namespace App\Services\AI\Tools\Write;

use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;
use App\Services\Insights\InsightsTargetService;

final class SaveInsightsTargetsTool implements WriteTool
{
    public function __construct(
        private readonly InsightsTargetService $targetService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'save_insights_targets',
            description: 'Propose saving monthly revenue and subscriber targets for this workspace (requires user confirmation).',
            label: 'Preparing target update...',
            parameters: [
                'properties' => [
                    'year' => ['type' => 'integer', 'min' => 2000, 'max' => 2100, 'description' => 'Target year.'],
                    'month' => ['type' => 'integer', 'min' => 1, 'max' => 12, 'description' => 'Target month (1-12).'],
                    'target_revenue' => ['type' => 'number', 'min' => 0, 'max' => 1000000000, 'description' => 'Monthly revenue target.'],
                    'target_subscribers' => ['type' => 'integer', 'min' => 0, 'max' => 1000000, 'description' => 'Monthly subscriber target.'],
                ],
                'required' => ['year', 'month', 'target_revenue', 'target_subscribers'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R1',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $year = (int) $args['year'];
        $month = (int) $args['month'];
        $targetRevenue = round((float) $args['target_revenue'], 2);
        $targetSubscribers = (int) $args['target_subscribers'];

        $current = $this->targetService->getTargets($ctx->tenant, $year, $month);

        return new ToolProposal(
            summary: sprintf(
                'Update %04d-%02d targets: revenue %s %s (was %s), subscribers %d (was %d).',
                $year,
                $month,
                $ctx->currency(),
                number_format($targetRevenue, 2),
                number_format((float) ($current['target_revenue'] ?? 0), 2),
                $targetSubscribers,
                (int) ($current['target_subscribers'] ?? 0),
            ),
            proposedPayload: [
                'year' => $year,
                'month' => $month,
                'target_revenue' => $targetRevenue,
                'target_subscribers' => $targetSubscribers,
            ],
            preview: [
                'period' => sprintf('%04d-%02d', $year, $month),
                'currency' => $ctx->currency(),
                'before' => [
                    'target_revenue' => (float) ($current['target_revenue'] ?? 0),
                    'target_subscribers' => (int) ($current['target_subscribers'] ?? 0),
                ],
                'after' => [
                    'target_revenue' => $targetRevenue,
                    'target_subscribers' => $targetSubscribers,
                ],
            ],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $saved = $this->targetService->saveTargets(
            $ctx->tenant,
            (int) $proposedPayload['year'],
            (int) $proposedPayload['month'],
            (float) $proposedPayload['target_revenue'],
            (int) $proposedPayload['target_subscribers'],
        );

        return ToolResult::ok(
            sprintf('Saved targets for %04d-%02d.', $saved->year, $saved->month),
            [
                'year' => (int) $saved->year,
                'month' => (int) $saved->month,
                'target_revenue' => (float) $saved->target_revenue,
                'target_subscribers' => (int) $saved->target_subscribers,
            ],
            'insights_db',
            now()->toIso8601String(),
            1
        );
    }
}

