<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\Contracts\WriteTool;
use InvalidArgumentException;

final class ToolRegistry
{
    /** @var array<string, ReadTool|WriteTool> */
    private array $tools = [];

    /**
     * @param iterable<ReadTool|WriteTool> $tools
     */
    public function __construct(iterable $tools = [])
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }
    }

    public function register(ReadTool|WriteTool $tool): void
    {
        $name = $tool->definition()->name;
        if (isset($this->tools[$name])) {
            throw new InvalidArgumentException("Duplicate tool registration: {$name}");
        }
        $this->tools[$name] = $tool;
    }

    public function get(string $name): ReadTool|WriteTool|null
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return list<ReadTool>
     */
    public function all(): array
    {
        return array_values($this->tools);
    }

    /**
     * @return list<ReadTool>
     */
    public function forContext(ToolContext $ctx): array
    {
        if (!$this->isEnabledForContext($ctx)) {
            return [];
        }

        $phase = strtolower((string) ($ctx->flags['phase'] ?? config('ai.tools.phase', 'a')));
        $allowedPhases = match ($phase) {
            'b' => ['b'],
            'all' => ['a', 'b'],
            default => ['a'],
        };

        $liveRouter = (bool) ($ctx->flags['live_router_calls'] ?? $ctx->liveRouter);

        return array_values(array_filter($this->tools, function (ReadTool|WriteTool $tool) use ($ctx, $allowedPhases, $liveRouter): bool {
            $def = $tool->definition();
            if (!in_array($def->phase, $allowedPhases, true)) {
                return false;
            }
            if (!in_array($ctx->role, $def->allowedRoles, true)) {
                return false;
            }
            if ($def->requiresLiveRouter && !$liveRouter) {
                return false;
            }
            if ($def->riskTier === 'R4' && ! (bool) ($ctx->flags['r4_enabled'] ?? config('ai.tools.r4_enabled', false))) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function declarationsFor(ToolContext $ctx): array
    {
        return array_map(
            fn(ReadTool|WriteTool $tool): array => $tool->definition()->toGeminiDeclaration(),
            $this->forContext($ctx)
        );
    }

    public function isEnabledForContext(ToolContext $ctx): bool
    {
        if (!$ctx->canUseTools) {
            return false;
        }
        $enabled = (bool) ($ctx->flags['enabled'] ?? config('ai.tools.enabled', false));
        if (!$enabled) {
            return false;
        }

        $allowlist = $ctx->flags['tenant_allowlist'] ?? config('ai.tools.tenant_allowlist', []);
        if (is_array($allowlist) && $allowlist !== [] && !in_array((int) $ctx->tenant->id, array_map('intval', $allowlist), true)) {
            return false;
        }

        return true;
    }
}

