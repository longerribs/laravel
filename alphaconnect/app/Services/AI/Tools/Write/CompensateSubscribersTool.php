<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Subscription;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class CompensateSubscribersTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'compensate_subscribers',
            description: 'Propose compensating active subscribers on a tenant by adding N hours to their subscriptions (requires confirmation).',
            label: 'Preparing subscriber compensation...',
            parameters: [
                'properties' => [
                    'hours' => ['type' => 'integer', 'min' => 1, 'max' => 168, 'description' => 'Hours to add (1-168).'],
                ],
                'required' => ['hours'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R3',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $hours = (int) $args['hours'];
        $count = Subscription::where('tenant_id', $ctx->tenant->id)->where('status', 'active')->count();

        if ($count === 0) {
            return ToolResult::empty('No active subscriptions found to compensate.', [], 'subscriptions_db');
        }

        return new ToolProposal(
            summary: "Compensate {$count} active subscription(s) with +{$hours} hour(s).",
            proposedPayload: ['hours' => $hours],
            preview: ['active_subscriptions' => $count, 'hours_added' => $hours],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $hours = (int) $proposedPayload['hours'];
        $subs = Subscription::where('tenant_id', $ctx->tenant->id)->where('status', 'active')->get();

        foreach ($subs as $sub) {
            $base = $sub->current_period_ends_at ?? now();
            $sub->update(['current_period_ends_at' => $base->copy()->addHours($hours)]);
        }

        return ToolResult::ok(
            'Compensated '.$subs->count()." subscription(s) with +{$hours} hour(s).",
            ['updated_count' => $subs->count(), 'hours' => $hours],
            'subscriptions_db',
            now()->toIso8601String(),
            $subs->count()
        );
    }
}

