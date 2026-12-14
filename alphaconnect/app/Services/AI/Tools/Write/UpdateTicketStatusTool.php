<?php

namespace App\Services\AI\Tools\Write;

use App\Models\SupportTicket;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class UpdateTicketStatusTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'update_ticket_status',
            description: 'Propose updating a support ticket status (requires confirmation).',
            label: 'Preparing ticket status update...',
            parameters: [
                'properties' => [
                    'ticket_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Support ticket ID.'],
                    'status' => ['type' => 'string', 'enum' => ['open', 'in_progress', 'resolved', 'closed'], 'description' => 'New status.'],
                ],
                'required' => ['ticket_id', 'status'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R2',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $ticket = SupportTicket::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['ticket_id'])->first();
        if (! $ticket) {
            return ToolResult::notFound('Support ticket not found in this workspace.');
        }

        $newStatus = (string) $args['status'];

        return new ToolProposal(
            summary: "Update ticket #{$ticket->id} status from {$ticket->status} to {$newStatus}.",
            proposedPayload: ['ticket_id' => $ticket->id, 'status' => $newStatus],
            preview: ['ticket_id' => $ticket->id, 'before' => $ticket->status, 'after' => $newStatus],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $ticket = SupportTicket::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['ticket_id'])->first();
        if (! $ticket) {
            return ToolResult::notFound('Support ticket not found in this workspace.');
        }

        $ticket->update(['status' => (string) $proposedPayload['status']]);

        return ToolResult::ok("Updated ticket #{$ticket->id} to {$ticket->status}.", ['ticket_id' => $ticket->id, 'status' => $ticket->status], 'tickets_db', now()->toIso8601String(), 1);
    }
}

