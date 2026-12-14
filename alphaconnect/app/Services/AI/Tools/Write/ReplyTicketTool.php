<?php

namespace App\Services\AI\Tools\Write;

use App\Models\SupportTicket;
use App\Models\TicketReply;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class ReplyTicketTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'reply_ticket',
            description: 'Propose adding a reply to a support ticket (requires confirmation).',
            label: 'Preparing ticket reply...',
            parameters: [
                'properties' => [
                    'ticket_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Support ticket ID.'],
                    'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000, 'description' => 'Reply message.'],
                ],
                'required' => ['ticket_id', 'message'],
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

        $message = trim((string) $args['message']);

        return new ToolProposal(
            summary: "Reply to ticket #{$ticket->id} ({$ticket->subject}).",
            proposedPayload: ['ticket_id' => $ticket->id, 'message' => $message],
            preview: ['ticket_id' => $ticket->id, 'subject' => $ticket->subject, 'message' => $message],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $ticket = SupportTicket::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['ticket_id'])->first();
        if (! $ticket) {
            return ToolResult::notFound('Support ticket not found in this workspace.');
        }

        $reply = TicketReply::create([
            'ticket_id' => $ticket->id,
            'user_id' => $ctx->user->id,
            'body' => (string) $proposedPayload['message'],
            'is_internal' => false,
        ]);

        return ToolResult::ok("Added reply #{$reply->id} to ticket #{$ticket->id}.", ['reply_id' => $reply->id], 'tickets_db', now()->toIso8601String(), 1);
    }
}

