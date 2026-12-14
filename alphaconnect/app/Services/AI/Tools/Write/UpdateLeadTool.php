<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Lead;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class UpdateLeadTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'update_lead',
            description: 'Propose updating a lead status or notes (requires confirmation).',
            label: 'Preparing lead update...',
            parameters: [
                'properties' => [
                    'lead_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Lead ID.'],
                    'status' => ['type' => 'string', 'enum' => ['new', 'contacted', 'qualified', 'converted', 'lost'], 'description' => 'New status.'],
                    'notes' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Updated notes.'],
                ],
                'required' => ['lead_id'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R2',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $lead = Lead::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['lead_id'])->first();
        if (! $lead) {
            return ToolResult::notFound('Lead not found in this workspace.');
        }

        $payload = ['lead_id' => $lead->id];
        if (isset($args['status'])) {
            $payload['status'] = (string) $args['status'];
        }
        if (isset($args['notes'])) {
            $payload['notes'] = trim((string) $args['notes']);
        }

        return new ToolProposal(
            summary: "Update lead #{$lead->id} ({$lead->name}).",
            proposedPayload: $payload,
            preview: ['lead_id' => $lead->id, 'before_status' => $lead->status, 'after' => $payload],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $lead = Lead::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['lead_id'])->first();
        if (! $lead) {
            return ToolResult::notFound('Lead not found in this workspace.');
        }

        $updates = array_intersect_key($proposedPayload, array_flip(['status', 'notes']));
        $lead->update($updates);

        return ToolResult::ok("Updated lead #{$lead->id}.", ['lead_id' => $lead->id, 'status' => $lead->status], 'leads_db', now()->toIso8601String(), 1);
    }
}

