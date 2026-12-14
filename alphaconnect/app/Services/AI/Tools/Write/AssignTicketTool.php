<?php

namespace App\Services\AI\Tools\Write;

use App\Models\SupportTicket;
use App\Models\TenantUser;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class AssignTicketTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'assign_ticket',
            description: 'Propose assigning a support ticket to an active workspace member (requires confirmation).',
            label: 'Preparing ticket assignment...',
            parameters: [
                'properties' => [
                    'ticket_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Support ticket ID.'],
                    'assigned_to' => ['type' => 'integer', 'min' => 1, 'description' => 'Target user ID.'],
                ],
                'required' => ['ticket_id', 'assigned_to'],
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

        $assigneeId = (int) $args['assigned_to'];
        if (! TenantUser::where('tenant_id', $ctx->tenant->id)->where('user_id', $assigneeId)->where('status', 'active')->exists()) {
            return ToolResult::notFound('Target user is not an active member of this workspace.');
        }

        return new ToolProposal(
            summary: "Assign ticket #{$ticket->id} to user #{$assigneeId}.",
            proposedPayload: ['ticket_id' => $ticket->id, 'assigned_to' => $assigneeId],
            preview: ['ticket_id' => $ticket->id, 'before_assigned_to' => $ticket->assigned_to, 'after_assigned_to' => $assigneeId],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $ticket = SupportTicket::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['ticket_id'])->first();
        if (! $ticket) {
            return ToolResult::notFound('Support ticket not found in this workspace.');
        }

        $ticket->update(['assigned_to' => (int) $proposedPayload['assigned_to']]);

        return ToolResult::ok("Assigned ticket #{$ticket->id}.", ['ticket_id' => $ticket->id, 'assigned_to' => $ticket->assigned_to], 'tickets_db', now()->toIso8601String(), 1);
    }
}

