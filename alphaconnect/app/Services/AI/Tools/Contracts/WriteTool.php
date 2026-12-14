<?php

namespace App\Services\AI\Tools\Contracts;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

interface WriteTool
{
    public function definition(): ToolDefinition;

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult;

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult;
}

