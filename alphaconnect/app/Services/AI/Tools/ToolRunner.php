<?php

namespace App\Services\AI\Tools;

use App\Models\AiToolAction;
use App\Models\AiToolCall;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\Support\PayloadShaper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class ToolRunner
{
    public function __construct(
        private readonly ToolRegistry $registry,
        private readonly ToolArgumentValidator $validator,
        private readonly PayloadShaper $shaper,
    ) {
    }

    /**
     * @param list<array{name: string, args: array<string, mixed>, id?: string|null}> $calls
     * @return list<array{name: string, id: string|null, result: ToolResult, latency_ms: int, label: string}>
     */
    public function executeAll(
        ToolContext $ctx,
        array $calls,
        int $turnIndex,
        int &$totalExecuted,
        Carbon $deadline,
        ?callable $onToolStart = null
    ): array {
        $maxPerTurn = (int) config('ai.tools.max_calls_per_turn', 3);
        $maxTotal = (int) config('ai.tools.max_total_calls', 6);
        $defaultMaxRows = (int) config('ai.tools.max_rows', 25);
        $maxBytes = (int) config('ai.tools.result_max_bytes', 12000);

        $outcomes = [];

        foreach ($calls as $callIndex => $call) {
            $name = (string) ($call['name'] ?? '');
            $rawArgs = is_array($call['args'] ?? null) ? $call['args'] : [];
            $callId = isset($call['id']) ? (string) $call['id'] : null;

            if (now()->greaterThan($deadline)) {
                $result = ToolResult::failure(ToolResult::STATUS_SKIPPED, 'Execution skipped: request deadline exceeded.', 'deadline_exceeded');
                $this->recordAudit($ctx, $turnIndex, $callIndex, $name, $rawArgs, $result, 0);
                $outcomes[] = ['name' => $name, 'id' => $callId, 'result' => $result, 'latency_ms' => 0, 'label' => $name];
                continue;
            }

            if ($callIndex >= $maxPerTurn || $totalExecuted >= $maxTotal) {
                $result = ToolResult::failure(ToolResult::STATUS_SKIPPED, 'Tool execution budget exceeded for this message.', 'tool_budget_exceeded');
                $this->recordAudit($ctx, $turnIndex, $callIndex, $name, $rawArgs, $result, 0);
                $outcomes[] = ['name' => $name, 'id' => $callId, 'result' => $result, 'latency_ms' => 0, 'label' => $name];
                continue;
            }

            $tool = $this->registry->get($name);
            if (!$tool || !$this->isToolAllowedForContext($ctx, $tool->definition())) {
                $result = ToolResult::failure(ToolResult::STATUS_DENIED, 'Requested tool is not registered or not enabled.', 'tool_not_registered');
                $this->recordAudit($ctx, $turnIndex, $callIndex, $name, $rawArgs, $result, 0);
                $outcomes[] = ['name' => $name, 'id' => $callId, 'result' => $result, 'latency_ms' => 0, 'label' => $name];
                continue;
            }

            $definition = $tool->definition();
            if ($onToolStart !== null) {
                $onToolStart($name, $definition->label, $turnIndex);
            }

            $validation = $this->validator->validate($definition, $rawArgs);
            if (!$validation['valid']) {
                $result = ToolResult::failure(
                    ToolResult::STATUS_INVALID_ARGS,
                    'Invalid arguments for ' . $name . ': ' . implode('; ', array_map(
                        fn($k, $v) => "{$k}: {$v}",
                        array_keys($validation['errors']),
                        $validation['errors']
                    )),
                    'invalid_args',
                    null,
                    ['field_errors' => $validation['errors']]
                );
                $this->recordAudit($ctx, $turnIndex, $callIndex, $name, $rawArgs, $result, 0);
                $outcomes[] = ['name' => $name, 'id' => $callId, 'result' => $result, 'latency_ms' => 0, 'label' => $definition->label];
                continue;
            }

            $totalExecuted++;
            $startedAt = microtime(true);

            try {
                if ($tool instanceof WriteTool) {
                    $proposalOrResult = $tool->propose($ctx, $validation['args']);
                    if ($proposalOrResult instanceof ToolProposal) {
                        $latencyMs = max(0, (int) round((microtime(true) - $startedAt) * 1000));
                        $auditCall = $this->recordAudit($ctx, $turnIndex, $callIndex, $name, $validation['args'], ToolResult::ok($proposalOrResult->summary, $proposalOrResult->preview, 'ai_tool_actions'), $latencyMs, $definition->riskTier);

                        $action = AiToolAction::create([
                            'tenant_id' => $ctx->tenant->id,
                            'user_id' => $ctx->user->id,
                            'conversation_id' => $ctx->conversation->id,
                            'tool_call_id' => $auditCall?->id,
                            'tool_name' => $name,
                            'risk_tier' => $definition->riskTier,
                            'status' => AiToolAction::STATUS_PROPOSED,
                            'proposed_payload' => $proposalOrResult->proposedPayload,
                            'preview' => $proposalOrResult->preview,
                            'idempotency_key' => (string) Str::uuid(),
                            'expires_at' => now()->addMinutes($proposalOrResult->ttlMinutes),
                        ]);

                        $shaped = ToolResult::ok(
                            $proposalOrResult->summary,
                            [
                                'action_id' => $action->id,
                                'status' => AiToolAction::STATUS_PROPOSED,
                                'risk_tier' => $definition->riskTier,
                                'expires_at' => $action->expires_at->toIso8601String(),
                                'preview' => $proposalOrResult->preview,
                            ],
                            'ai_tool_actions',
                            $ctx->now->toIso8601String(),
                            1
                        );

                        $outcomes[] = [
                            'name' => $name,
                            'id' => $callId,
                            'result' => $shaped,
                            'latency_ms' => $latencyMs,
                            'label' => $definition->label,
                        ];
                        continue;
                    }
                    $rawResult = $proposalOrResult;
                } else {
                    $rawResult = $tool->execute($ctx, $validation['args']);
                }
                $shaped = $this->shaper->shape($rawResult, min($defaultMaxRows, $definition->maxRows), $maxBytes);
            } catch (\Throwable $e) {
                Log::channel('ai_tools')->warning('Tool execution threw exception', [
                    'request_id' => $ctx->requestId,
                    'tenant_id' => $ctx->tenant->id,
                    'user_id' => $ctx->user->id,
                    'tool_name' => $name,
                    'exception' => $e::class,
                ]);
                $shaped = ToolResult::failure(
                    ToolResult::STATUS_ERROR,
                    'The lookup failed due to an internal error.',
                    'tool_exception',
                    Str::limit($e->getMessage(), 200, '')
                );
            }

            $latencyMs = max(0, (int) round((microtime(true) - $startedAt) * 1000));
            $this->recordAudit($ctx, $turnIndex, $callIndex, $name, $validation['args'], $shaped, $latencyMs, $definition->riskTier);

            $outcomes[] = [
                'name' => $name,
                'id' => $callId,
                'result' => $shaped,
                'latency_ms' => $latencyMs,
                'label' => $definition->label,
            ];
        }

        return $outcomes;
    }

    private function isToolAllowedForContext(ToolContext $ctx, ToolDefinition $definition): bool
    {
        foreach ($this->registry->forContext($ctx) as $allowedTool) {
            if ($allowedTool->definition()->name === $definition->name) {
                return true;
            }
        }

        return false;
    }

    private function recordAudit(
        ToolContext $ctx,
        int $turnIndex,
        int $callIndex,
        string $toolName,
        array $args,
        ToolResult $result,
        int $latencyMs,
        string $riskTier = 'R0'
    ): ?AiToolCall {
        $sanitisedArgs = $args;
        if (isset($sanitisedArgs['message']) && is_string($sanitisedArgs['message'])) {
            $sanitisedArgs['message'] = Str::limit($sanitisedArgs['message'], 160, '...');
        }

        $auditCall = null;
        try {
            $auditCall = AiToolCall::create([
                'tenant_id' => $ctx->tenant->id,
                'user_id' => $ctx->user->id,
                'conversation_id' => $ctx->conversation->id,
                'request_id' => $ctx->requestId,
                'turn_index' => $turnIndex,
                'call_index' => $callIndex,
                'tool_name' => Str::limit($toolName, 64, ''),
                'risk_tier' => $riskTier,
                'status' => $result->auditStatus(),
                'arguments' => $sanitisedArgs,
                'result' => $result->toArray(),
                'error_code' => $result->errorCode ? Str::limit($result->errorCode, 64, '') : null,
                'error_message' => $result->errorMessage ? Str::limit($result->errorMessage, 255, '') : null,
                'latency_ms' => $latencyMs,
                'rows_returned' => $result->rowsReturned,
                'truncated' => $result->truncated,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai_tools')->error('Failed to persist ai_tool_calls audit row', [
                'request_id' => $ctx->requestId,
                'tenant_id' => $ctx->tenant->id,
                'tool_name' => $toolName,
                'exception' => $e::class,
            ]);
        }

        Log::channel('ai_tools')->info('Tool call executed', [
            'request_id' => $ctx->requestId,
            'tenant_id' => $ctx->tenant->id,
            'user_id' => $ctx->user->id,
            'conversation_id' => $ctx->conversation->id,
            'turn_index' => $turnIndex,
            'call_index' => $callIndex,
            'tool_name' => $toolName,
            'risk_tier' => $riskTier,
            'status' => $result->auditStatus(),
            'error_code' => $result->errorCode,
            'latency_ms' => $latencyMs,
            'rows_returned' => $result->rowsReturned,
            'truncated' => $result->truncated,
        ]);

        return $auditCall;
    }
}

