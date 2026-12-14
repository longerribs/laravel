<?php

namespace App\Services\AI\Tools\Write;

use App\Repositories\PPPoESubscriberRepository;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class SuspendPppoeTool implements WriteTool
{
    public function __construct(private readonly PPPoESubscriberRepository $repo) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'suspend_pppoe',
            description: 'Propose suspending a PPPoE subscriber account (R4, owner-only, typed confirmation).',
            label: 'Preparing PPPoE suspension...',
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
            summary: "Suspend PPPoE account '{$service->username}'.",
            proposedPayload: ['username' => $service->username, 'confirm_target' => $service->username],
            preview: ['username' => $service->username, 'action' => 'suspend', 'confirm_target' => $service->username],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $service = $this->repo->getByUsername((string) $proposedPayload['username'], (int) $ctx->tenant->id);
        if (! $service) {
            return ToolResult::notFound('PPPoE service not found in this workspace.');
        }

        $this->repo->suspend($service);

        return ToolResult::ok("Suspended PPPoE account '{$service->username}'.", ['username' => $service->username, 'status' => 'suspended'], 'pppoe_db', now()->toIso8601String(), 1);
    }
}

