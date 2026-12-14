<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Subscription;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class ExtendSubscriberValidityTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'extend_subscriber_validity',
            description: 'Propose extending a subscriber\'s active subscription by N days (requires confirmation).',
            label: 'Preparing validity extension...',
            parameters: [
                'properties' => [
                    'subscription_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Subscription ID.'],
                    'days' => ['type' => 'integer', 'min' => 1, 'max' => 90, 'description' => 'Days to add (1-90).'],
                ],
                'required' => ['subscription_id', 'days'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R3',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $sub = Subscription::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['subscription_id'])->first();
        if (!$sub) {
            return ToolResult::notFound('Subscription not found in this workspace.');
        }

        $days = (int) $args['days'];
        $before = $sub->expires_at ?? now();
        $after = $before->copy()->addDays($days);

        return new ToolProposal(
            summary: "Extend subscription #{$sub->id} by {$days} day(s) (until {$after->toDateString()}).",
            proposedPayload: ['subscription_id' => $sub->id, 'days' => $days],
            preview: [
                'subscription_id' => $sub->id,
                'before_expiry' => $before->toIso8601String(),
                'after_expiry' => $after->toIso8601String(),
                'days_added' => $days,
            ],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $sub = Subscription::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['subscription_id'])->first();
        if (!$sub) {
            return ToolResult::notFound('Subscription not found in this workspace.');
        }

        $base = $sub->expires_at ?? now();
        $newEnd = $base->copy()->addDays((int) $proposedPayload['days']);
        $sub->update(['expires_at' => $newEnd]);

        return ToolResult::ok(
            "Extended subscription #{$sub->id} to {$newEnd->toDateString()}.",
            ['subscription_id' => $sub->id, 'expires_at' => $newEnd->toIso8601String()],
            'subscriptions_db',
            now()->toIso8601String(),
            1
        );
    }
}

