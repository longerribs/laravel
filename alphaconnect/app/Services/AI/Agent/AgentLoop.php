<?php

namespace App\Services\AI\Agent;

use App\Services\AI\AIPromptBuilder;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolRunner;
use Illuminate\Support\Facades\Log;

final class AgentLoop
{
    public function __construct(
        private readonly AiProviderInterface $provider,
        private readonly AIPromptBuilder $promptBuilder,
        private readonly ToolRegistry $registry,
        private readonly ToolRunner $runner,
    ) {}

    public function run(
        ToolContext $ctx,
        string $userMessage,
        array $documents = [],
        bool $stream = false,
        ?callable $onChunk = null,
        ?callable $onToolStart = null,
    ): AgentResult {
        $declarations = $this->registry->declarationsFor($ctx);
        $systemInstruction = $this->promptBuilder->buildAgentSystemInstruction($ctx, $documents);

        $maxRounds = max(1, (int) config('ai.tools.max_rounds', 2));
        $maxProviderCalls = max(2, (int) config('ai.tools.max_provider_calls', 4));
        $deadlineSeconds = max(5, (int) config('ai.tools.deadline_seconds', 45));
        $turnTimeout = max(5, (int) config('ai.tools.turn_timeout_seconds', 20));
        $maxOutputTokens = (int) config('ai.tools.max_output_tokens', 600);

        $deadline = now()->addSeconds($deadlineSeconds);
        $usage = new UsageAccumulator();
        $toolSummary = [];
        $totalToolsExecuted = 0;
        $pinnedModel = null;
        $lastUsableText = '';
        $lastFinishReason = null;
        $turns = 0;

        $contents = [[
            'role' => 'user',
            'parts' => [['text' => $userMessage]],
        ]];

        for ($round = 0; $round <= $maxRounds; $round++) {
            if (now()->greaterThan($deadline)) {
                return $this->finish(
                    $lastUsableText !== '' ? $lastUsableText : 'That lookup took too long. Please try narrowing your question.',
                    $turns,
                    $usage,
                    $toolSummary,
                    $lastFinishReason,
                    'deadline_exceeded',
                    $lastUsableText !== '' && $usage->hasAnyUsage(),
                    $stream,
                    $onChunk
                );
            }

            if ($usage->providerCalls >= $maxProviderCalls - 1 && $round > 0) {
                break;
            }

            $turns++;
            $response = $this->provider->generateContents($contents, [
                'tools' => $declarations,
                'toolConfig' => ['mode' => 'AUTO'],
                'systemInstruction' => $systemInstruction,
                'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => $maxOutputTokens],
                'timeout' => $turnTimeout,
                'pinnedModel' => $pinnedModel,
            ]);

            $usage->add($response);
            $lastFinishReason = $response['finish_reason'] ?? $lastFinishReason;
            $servedModel = (string) ($response['model'] ?? '');
            if ($pinnedModel === null && $servedModel !== '' && ! in_array($servedModel, ['local-fallback', 'unavailable'], true)) {
                $pinnedModel = $servedModel;
            }

            if (! empty($response['text'])) {
                $lastUsableText = (string) $response['text'];
            }

            $this->logProviderTurn($ctx, $round, $response);

            if (! empty($response['error'])) {
                $fallbackText = $lastUsableText !== ''
                    ? $lastUsableText
                    : $this->friendlyErrorMessage((string) $response['error']);

                return $this->finish(
                    $fallbackText,
                    $turns,
                    $usage,
                    $toolSummary,
                    $lastFinishReason,
                    (string) $response['error'],
                    false,
                    $stream && $lastUsableText !== '',
                    $onChunk
                );
            }

            $functionCalls = $response['function_calls'] ?? [];
            if ($functionCalls === []) {
                $finalText = trim((string) ($response['text'] ?? ''));
                if ($finalText === '') {
                    return $this->finish(
                        'I could not produce a clear answer right now. Please try again.',
                        $turns,
                        $usage,
                        $toolSummary,
                        $lastFinishReason,
                        'generation_incomplete',
                        false,
                        false,
                        $onChunk
                    );
                }

                return $this->finish(
                    $finalText,
                    $turns,
                    $usage,
                    $toolSummary,
                    $lastFinishReason,
                    null,
                    $usage->hasAnyUsage() && $lastFinishReason === 'STOP',
                    $stream,
                    $onChunk
                );
            }

            if ($round === $maxRounds) {
                $limitMsg = 'That needs more lookups than I can do in one turn. Try narrowing the question (for example, one router or one month).';

                return $this->finish(
                    $limitMsg,
                    $turns,
                    $usage,
                    $toolSummary,
                    'STOP',
                    null,
                    $usage->hasAnyUsage(),
                    $stream,
                    $onChunk
                );
            }

            $outcomes = $this->runner->executeAll(
                $ctx,
                $functionCalls,
                $round,
                $totalToolsExecuted,
                $deadline,
                $onToolStart
            );

            foreach ($outcomes as $outcome) {
                $toolSummary[] = [
                    'name' => $outcome['name'],
                    'status' => $outcome['result']->auditStatus(),
                    'latency_ms' => $outcome['latency_ms'],
                ];
            }

            $rawModelContent = $response['raw_content'] ?? [];
            if (! isset($rawModelContent['role'])) {
                $rawModelContent['role'] = 'model';
            }
            if (! isset($rawModelContent['parts'])) {
                $rawModelContent['parts'] = $response['parts'] ?? [];
            }
            $contents[] = $rawModelContent;

            $responseParts = [];
            foreach ($outcomes as $outcome) {
                $fnResponse = [
                    'name' => $outcome['name'],
                    'response' => $outcome['result']->toArray(),
                ];
                if ($outcome['id'] !== null && $outcome['id'] !== '') {
                    $fnResponse['id'] = $outcome['id'];
                }
                $responseParts[] = ['functionResponse' => $fnResponse];
            }
            $contents[] = [
                'role' => 'user',
                'parts' => $responseParts,
            ];
        }

        $turns++;
        $finalOptions = [
            'tools' => $declarations,
            'toolConfig' => ['mode' => 'NONE'],
            'systemInstruction' => $systemInstruction,
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => $maxOutputTokens],
            'timeout' => $turnTimeout,
            'pinnedModel' => $pinnedModel,
        ];

        $finalResponse = $stream && $onChunk !== null
            ? $this->provider->streamContents($contents, $onChunk, null, $finalOptions)
            : $this->provider->generateContents($contents, $finalOptions);

        $usage->add($finalResponse);
        $lastFinishReason = $finalResponse['finish_reason'] ?? $lastFinishReason;
        $this->logProviderTurn($ctx, $turns - 1, $finalResponse);

        $finalText = trim((string) ($finalResponse['text'] ?? ''));
        if (! empty($finalResponse['error']) || $finalText === '') {
            if ($lastUsableText !== '') {
                return $this->finish(
                    $lastUsableText,
                    $turns,
                    $usage,
                    $toolSummary,
                    $lastFinishReason,
                    null,
                    $usage->hasAnyUsage(),
                    $stream && $finalText === '',
                    $onChunk
                );
            }

            return new AgentResult(
                text: $this->friendlyErrorMessage((string) ($finalResponse['error'] ?? 'generation_incomplete')),
                turns: $turns,
                usage: $usage,
                toolCalls: $toolSummary,
                finishReason: $lastFinishReason,
                error: (string) ($finalResponse['error'] ?? 'generation_incomplete'),
                completed: false,
            );
        }

        return new AgentResult(
            text: $finalText,
            turns: $turns,
            usage: $usage,
            toolCalls: $toolSummary,
            finishReason: $lastFinishReason,
            error: null,
            completed: $usage->hasAnyUsage() && $lastFinishReason === 'STOP',
        );
    }

    private function finish(
        string $text,
        int $turns,
        UsageAccumulator $usage,
        array $toolSummary,
        ?string $finishReason,
        ?string $error,
        bool $completed,
        bool $emitChunk,
        ?callable $onChunk
    ): AgentResult {
        if ($emitChunk && $onChunk !== null && $text !== '') {
            $onChunk($text);
        }

        return new AgentResult(
            text: $text,
            turns: $turns,
            usage: $usage,
            toolCalls: $toolSummary,
            finishReason: $finishReason,
            error: $error,
            completed: $completed,
        );
    }

    private function friendlyErrorMessage(string $errorCode): string
    {
        return match ($errorCode) {
            'provider_rate_limited' => 'ELARA is busy right now. Please try again in a moment.',
            'deadline_exceeded' => 'That lookup took too long. Please try narrowing your question.',
            'tool_protocol_error', 'missing_thought_signature' => 'I could not complete that lookup right now. Please try rephrasing your question.',
            default => 'The AI service could not complete this response. Please try again.',
        };
    }

    private function logProviderTurn(ToolContext $ctx, int $turnIndex, array $response): void
    {
        Log::channel('ai_tools')->info('Agent provider turn', [
            'request_id' => $ctx->requestId,
            'tenant_id' => $ctx->tenant->id,
            'user_id' => $ctx->user->id,
            'conversation_id' => $ctx->conversation->id,
            'turn_index' => $turnIndex,
            'model' => $response['model'] ?? null,
            'finish_reason' => $response['finish_reason'] ?? null,
            'error' => $response['error'] ?? null,
            'provider_message' => $response['provider_message'] ?? null,
            'function_call_count' => count($response['function_calls'] ?? []),
            'prompt_tokens' => $response['prompt_tokens'] ?? null,
            'completion_tokens' => $response['completion_tokens'] ?? null,
            'thought_tokens' => $response['thought_tokens'] ?? null,
            'tool_use_prompt_tokens' => $response['tool_use_prompt_tokens'] ?? null,
        ]);
    }
}
