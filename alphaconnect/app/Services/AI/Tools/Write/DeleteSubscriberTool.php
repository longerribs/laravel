<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Customer;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class DeleteSubscriberTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'delete_subscriber',
            description: 'Propose deleting a subscriber record (R4, owner-only, typed confirmation).',
            label: 'Preparing subscriber deletion...',
            parameters: [
                'properties' => [
                    'customer_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Customer ID.'],
                ],
                'required' => ['customer_id'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R4',
            allowedRoles: ['owner'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $customer = Customer::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['customer_id'])->first();
        if (! $customer) {
            return ToolResult::notFound('Subscriber not found in this workspace.');
        }

        $target = (string) ($customer->account_number ?: $customer->name);

        return new ToolProposal(
            summary: "Delete subscriber '{$customer->name}' ({$target}).",
            proposedPayload: ['customer_id' => $customer->id, 'confirm_target' => $target],
            preview: ['customer_id' => $customer->id, 'name' => $customer->name, 'confirm_target' => $target],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $customer = Customer::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['customer_id'])->first();
        if (! $customer) {
            return ToolResult::notFound('Subscriber not found in this workspace.');
        }

        $name = $customer->name;
        $customer->delete();

        return ToolResult::ok("Deleted subscriber '{$name}'.", ['deleted' => true], 'customers_db', now()->toIso8601String(), 1);
    }
}

