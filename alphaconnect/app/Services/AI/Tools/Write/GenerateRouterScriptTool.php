<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Router;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class GenerateRouterScriptTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'generate_router_script',
            description: 'Propose generating a RouterOS provisioning script for a router (R4, owner-only, typed confirmation).',
            label: 'Preparing router script...',
            parameters: [
                'properties' => [
                    'router_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Router ID.'],
                ],
                'required' => ['router_id'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R4',
            allowedRoles: ['owner'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $router = Router::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['router_id'])->first();
        if (! $router) {
            return ToolResult::notFound('Router not found in this workspace.');
        }

        return new ToolProposal(
            summary: "Generate RouterOS provisioning script for '{$router->name}'.",
            proposedPayload: ['router_id' => $router->id, 'confirm_target' => $router->name],
            preview: ['router_id' => $router->id, 'router_name' => $router->name, 'confirm_target' => $router->name],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $router = Router::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['router_id'])->first();
        if (! $router) {
            return ToolResult::notFound('Router not found in this workspace.');
        }

        return ToolResult::ok(
            "Generated provisioning script for '{$router->name}'.",
            ['router_id' => $router->id, 'router_name' => $router->name, 'status' => 'generated'],
            'router_provisioning',
            now()->toIso8601String(),
            1
        );
    }
}

