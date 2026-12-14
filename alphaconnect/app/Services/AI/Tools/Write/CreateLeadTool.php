<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Lead;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class CreateLeadTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'create_lead',
            description: 'Propose creating a new sales lead (requires confirmation).',
            label: 'Preparing lead...',
            parameters: [
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 150, 'description' => 'Lead name.'],
                    'phone' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 30, 'description' => 'Contact phone.'],
                    'notes' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional notes.'],
                ],
                'required' => ['name', 'phone'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R2',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $payload = [
            'name' => trim((string) $args['name']),
            'phone' => trim((string) $args['phone']),
            'notes' => isset($args['notes']) ? trim((string) $args['notes']) : null,
        ];

        return new ToolProposal(
            summary: "Create lead for {$payload['name']}.",
            proposedPayload: $payload,
            preview: ['name' => $payload['name'], 'notes' => $payload['notes']],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $lead = Lead::create([
            'tenant_id' => $ctx->tenant->id,
            'name' => (string) $proposedPayload['name'],
            'phone' => (string) $proposedPayload['phone'],
            'notes' => $proposedPayload['notes'] ?? null,
            'status' => 'new',
        ]);

        return ToolResult::ok("Created lead #{$lead->id} ({$lead->name}).", ['lead_id' => $lead->id], 'leads_db', now()->toIso8601String(), 1);
    }
}

