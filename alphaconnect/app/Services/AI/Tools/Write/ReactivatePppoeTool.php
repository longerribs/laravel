<?php

namespace App\Services\AI\Tools\Write;

use App\Repositories\PPPoESubscriberRepository;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class ReactivatePppoeTool implements WriteTool
{
    public function __construct(private readonly PPPoESubscriberRepository $repo) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'reactivate_pppoe',
            description: 'Propose reactivating a suspended PPPoE subscriber account (R4, owner-only, typed confirmation).',
            label: 'Preparing PPPoE reactivation...',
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
        $service = $this->repo->getByUsername((string) $args['username'], (int) $ctx->tenant->id);
        if (! $service) {
            return ToolResult::notFound('PPPoE service not found in this workspace.');
        }

        return new ToolProposal(
            summary: "Reactivate PPPoE account '{$service->username}'.",
            proposedPayload: ['username' => $service->username, 'confirm_target' => $service->username],
            preview: ['username' => $service->username, 'action' => 'reactivate', 'confirm_target' => $service->username],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $service = $this->repo->getByUsername((string) $proposedPayload['username'], (int) $ctx->tenant->id);
        if (! $service) {
            return ToolResult::notFound('PPPoE service not found in this workspace.');
        }

        $this->repo->reactivate($service);

        return ToolResult::ok("Reactivated PPPoE account '{$service->username}'.", ['username' => $service->username, 'status' => 'active'], 'pppoe_db', now()->toIso8601String(), 1);
    }
}

