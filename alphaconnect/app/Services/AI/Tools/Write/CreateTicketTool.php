<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Customer;
use App\Models\SupportTicket;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;
use Illuminate\Support\Str;

final class CreateTicketTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'create_ticket',
            description: 'Propose creating a support ticket (requires confirmation).',
            label: 'Preparing support ticket...',
            parameters: [
                'properties' => [
                    'subject' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 200, 'description' => 'Ticket subject.'],
                    'description' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2000, 'description' => 'Ticket description.'],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'medium', 'high', 'urgent'], 'default' => 'normal', 'description' => 'Priority.'],
                    'customer_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Optional customer ID.'],
                ],
                'required' => ['subject', 'description'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R2',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $customerId = isset($args['customer_id']) ? (int) $args['customer_id'] : null;
        if ($customerId !== null && ! Customer::where('tenant_id', $ctx->tenant->id)->where('id', $customerId)->exists()) {
            return ToolResult::notFound('Customer not found in this workspace.');
        }

        $priority = (string) ($args['priority'] ?? 'normal');
        $priority = $priority === 'medium' ? 'normal' : $priority;

        $payload = [
            'subject' => trim((string) $args['subject']),
            'description' => trim((string) $args['description']),
            'priority' => $priority,
            'customer_id' => $customerId,
        ];

        return new ToolProposal(
            summary: "Create {$payload['priority']} support ticket: {$payload['subject']}.",
            proposedPayload: $payload,
            preview: $payload,
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $ticket = SupportTicket::create([
            'tenant_id' => $ctx->tenant->id,
            'customer_id' => $proposedPayload['customer_id'] ?? null,
            'created_by' => $ctx->user->id,
            'ticket_number' => 'TKT-'.strtoupper(Str::random(6)),
            'subject' => (string) $proposedPayload['subject'],
            'description' => (string) $proposedPayload['description'],
            'priority' => (string) ($proposedPayload['priority'] ?? 'normal') === 'medium'
                ? 'normal'
                : (string) ($proposedPayload['priority'] ?? 'normal'),
            'status' => 'open',
        ]);

        return ToolResult::ok("Created ticket {$ticket->ticket_number}.", ['ticket_id' => $ticket->id, 'ticket_number' => $ticket->ticket_number], 'tickets_db', now()->toIso8601String(), 1);
    }
}

