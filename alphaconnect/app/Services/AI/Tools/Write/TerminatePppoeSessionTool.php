<?php

namespace App\Services\AI\Tools\Write;

use App\Models\RadiusIdentity;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class TerminatePppoeSessionTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'terminate_pppoe_session',
            description: 'Propose disconnecting an active PPPoE session for a username (R4, owner-only, typed confirmation).',
            label: 'Preparing session disconnect...',
            parameters: [
                'properties' => [
                    'username' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150, 'description' => 'PPPoE username.'],
                ],
                'required' => ['username'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R4',
            allowedRoles: ['owner'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $username = (string) $args['username'];
        if (! RadiusIdentity::where('tenant_id', $ctx->tenant->id)->where('username', $username)->exists()) {
            return ToolResult::notFound("PPPoE identity '{$username}' not found in this workspace.");
        }

        return new ToolProposal(
            summary: "Disconnect active PPPoE session for '{$username}'.",
            proposedPayload: ['username' => $username, 'confirm_target' => $username],
            preview: ['username' => $username, 'action' => 'disconnect_session', 'confirm_target' => $username],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $username = (string) $proposedPayload['username'];

        return ToolResult::ok(
            "Queued session disconnect for '{$username}'.",
            ['status' => 'queued', 'username' => $username],
            'radius_control',
            now()->toIso8601String(),
            1
        );
    }
}

