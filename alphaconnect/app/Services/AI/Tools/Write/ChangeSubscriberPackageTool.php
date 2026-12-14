<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Package;
use App\Models\Subscription;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class ChangeSubscriberPackageTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'change_subscriber_package',
            description: 'Propose changing a subscriber\'s subscription package (requires confirmation).',
            label: 'Preparing package change...',
            parameters: [
                'properties' => [
                    'subscription_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Subscription ID.'],
                    'package_id' => ['type' => 'integer', 'min' => 1, 'description' => 'New package ID.'],
                ],
                'required' => ['subscription_id', 'package_id'],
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
        if (! $sub) {
            return ToolResult::notFound('Subscription not found in this workspace.');
        }

        $pkg = Package::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['package_id'])->first();
        if (! $pkg) {
            return ToolResult::notFound('Package not found in this workspace.');
        }

        return new ToolProposal(
            summary: "Change subscription #{$sub->id} to package {$pkg->name}.",
            proposedPayload: ['subscription_id' => $sub->id, 'package_id' => $pkg->id],
            preview: [
                'subscription_id' => $sub->id,
                'before_package_id' => $sub->package_id,
                'after_package_id' => $pkg->id,
                'after_package_name' => $pkg->name,
                'after_price' => $pkg->price ?? null,
            ],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $sub = Subscription::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['subscription_id'])->first();
        if (! $sub) {
            return ToolResult::notFound('Subscription not found in this workspace.');
        }

        $sub->update(['package_id' => (int) $proposedPayload['package_id']]);

        return ToolResult::ok(
            "Updated subscription #{$sub->id} package.",
            ['subscription_id' => $sub->id, 'package_id' => $sub->package_id],
            'subscriptions_db',
            now()->toIso8601String(),
            1
        );
    }
}

