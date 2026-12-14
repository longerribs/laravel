<?php

namespace App\Services\AI\Tools\Contracts;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

interface ReadTool
{
    public function definition(): ToolDefinition;

    public function execute(ToolContext $ctx, array $args): ToolResult;
}

