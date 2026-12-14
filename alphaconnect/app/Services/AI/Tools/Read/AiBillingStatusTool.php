<?php

namespace App\Services\AI\Tools\Read;

use App\Services\AI\AiMeteredBillingService;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class AiBillingStatusTool implements ReadTool
{
    public function __construct(
        private readonly AiMeteredBillingService $billingService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'ai_billing_status',
            description: 'This tenant\'s AI usage tier, free credits remaining, budget consumption, and whether prompting is allowed.',
            label: 'Checking AI billing status...',
            parameters: [
                'properties' => [
                    'month' => ['type' => 'string', 'format' => 'month', 'description' => 'Optional YYYY-MM month key (defaults to current month).'],
                ],
                'required' => [],
            ],
            phase: 'b',
            maxRows: 1,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $monthKey = $args['month'] ?? null;
        $status = $this->billingService->getBillingStatus($ctx->tenant, $monthKey);

        // Strip internal pricing multiplier from tool output
        unset($status['pricing']);

        return ToolResult::ok(
            "AI billing tier is {$status['tier']}; can_prompt=".($status['can_prompt'] ? 'true' : 'false').'.',
            $status,
            'ai_billing',
            $ctx->now->toIso8601String()
        );
    }
}

