<?php

namespace App\Services\AI\Agent;

final class UsageAccumulator
{
    public int $promptTokens = 0;

    public int $completionTokens = 0;

    public int $candidateTokens = 0;

    public int $thoughtTokens = 0;

    public int $toolUsePromptTokens = 0;

    public int $totalTokens = 0;

    public int $providerCalls = 0;

    public int $callsWithUsage = 0;

    /** @var list<string> */
    public array $models = [];

    /** @var list<array<string, mixed>> */
    public array $perCallUsage = [];

    public function add(array $providerResult): void
    {
        $this->providerCalls++;
        $model = (string) ($providerResult['model'] ?? '');
        if ($model !== '' && !in_array($model, ['local-fallback', 'unavailable'], true)) {
            $this->models[] = $model;
        }

        if (!($providerResult['usage_available'] ?? false)) {
            return;
        }

        $this->callsWithUsage++;
        $prompt = (int) ($providerResult['prompt_tokens'] ?? 0);
        $completion = (int) ($providerResult['completion_tokens'] ?? 0);
        $candidate = (int) ($providerResult['candidate_tokens'] ?? $completion);
        $thought = (int) ($providerResult['thought_tokens'] ?? 0);
        $toolUse = (int) ($providerResult['tool_use_prompt_tokens'] ?? 0);
        $total = (int) ($providerResult['total_tokens'] ?? ($prompt + $completion));

        $this->promptTokens += $prompt;
        $this->completionTokens += $completion;
        $this->candidateTokens += $candidate;
        $this->thoughtTokens += $thought;
        $this->toolUsePromptTokens += $toolUse;
        $this->totalTokens += $total;

        $this->perCallUsage[] = [
            'model' => $model,
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'candidate_tokens' => $candidate,
            'thought_tokens' => $thought,
            'tool_use_prompt_tokens' => $toolUse,
            'total_tokens' => $total,
            'finish_reason' => $providerResult['finish_reason'] ?? null,
        ];
    }

    public function hasAnyUsage(): bool
    {
        return $this->callsWithUsage > 0;
    }

    public function primaryModel(): string
    {
        return $this->models[0] ?? (string) config('services.gemini.model', 'gemini-2.5-flash-lite');
    }

    public function toArray(): array
    {
        return [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->totalTokens,
            'thoughts_tokens' => $this->thoughtTokens,
            'tool_use_prompt_tokens' => $this->toolUsePromptTokens,
        ];
    }
}

