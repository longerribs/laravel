<?php

namespace App\Services\AI\Tools\Read;

use App\Repositories\PPPoESubscriberRepository;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class FindPppoeServiceTool implements ReadTool
{
    public function __construct(
        private readonly PPPoESubscriberRepository $repository,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'find_pppoe_service',
            description: 'Look up one PPPoE account by its exact username.',
            label: 'Looking up PPPoE service...',
            parameters: [
                'properties' => [
                    'username' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150, 'description' => 'Exact PPPoE username.'],
                ],
                'required' => ['username'],
            ],
            phase: 'a',
            maxRows: 1,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $username = (string) $args['username'];
        $service = $this->repository->getByUsername($username, (int) $ctx->tenant->id);

        if (! $service) {
            return ToolResult::notFound("PPPoE service '{$username}' was not found in this workspace.", 'pppoe_db');
        }

        return ToolResult::ok(
            "Found PPPoE service '{$service->username}'.",
            [
                'username' => $service->username,
                'status' => $service->networkService?->status ?? 'unknown',
                'service_name' => $service->service_name,
                'customer_name' => $service->networkService?->customer?->name,
                'created_at' => $service->created_at?->toIso8601String(),
            ],
            'pppoe_db',
            $ctx->now->toIso8601String(),
            1
        );
    }
}

