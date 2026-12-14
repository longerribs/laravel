<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Customer;
use App\Models\CustomerNote;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class AddSubscriberNoteTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'add_subscriber_note',
            description: 'Propose adding an internal note to a subscriber profile (requires confirmation).',
            label: 'Preparing subscriber note...',
            parameters: [
                'properties' => [
                    'customer_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Customer ID.'],
                    'note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'Note content.'],
                ],
                'required' => ['customer_id', 'note'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R2',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $customer = Customer::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['customer_id'])->first();
        if (! $customer) {
            return ToolResult::notFound('Customer not found in this workspace.');
        }

        $note = trim((string) $args['note']);

        return new ToolProposal(
            summary: "Add note to subscriber {$customer->name}.",
            proposedPayload: ['customer_id' => $customer->id, 'note' => $note],
            preview: ['customer' => $customer->name, 'note' => $note],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $customer = Customer::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['customer_id'])->first();
        if (! $customer) {
            return ToolResult::notFound('Customer not found in this workspace.');
        }

        $record = CustomerNote::create([
            'tenant_id' => $ctx->tenant->id,
            'customer_id' => $customer->id,
            'user_id' => $ctx->user->id,
            'note' => (string) $proposedPayload['note'],
        ]);

        return ToolResult::ok("Added note #{$record->id} to {$customer->name}.", ['note_id' => $record->id], 'customers_db', now()->toIso8601String(), 1);
    }
}

