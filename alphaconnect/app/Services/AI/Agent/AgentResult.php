<?php

namespace App\Services\AI\Agent;

final readonly class AgentResult
{
    public function __construct(
        public string $text,
        public int $turns,
        public UsageAccumulator $usage,
        public array $toolCalls,
        public ?string $finishReason,
        public ?string $error,
        public bool $completed,
    ) {
    }

    public function toControllerResult(): array
    {
        return [
            'content' => $this->text,
            'text' => $this->text,
            'prompt_tokens' => $this->usage->hasAnyUsage() ? $this->usage->promptTokens : null,
            'completion_tokens' => $this->usage->hasAnyUsage() ? $this->usage->completionTokens : null,
            'total_tokens' => $this->usage->hasAnyUsage() ? $this->usage->totalTokens : null,
            'model' => $this->usage->primaryModel(),
            'completed' => $this->completed,
            'usage_available' => $this->usage->hasAnyUsage(),
            'finish_reason' => $this->finishReason,
            'error' => $this->error,
            'agent' => [
                'turns' => $this->turns,
                'provider_calls' => $this->usage->providerCalls,
                'models' => array_values(array_unique($this->usage->models)),
                'finish_reason' => $this->finishReason,
                'tool_calls' => array_slice(array_map(fn(array $tc): array => [
                    'name' => $tc['name'],
                    'status' => $tc['status'],
                    'latency_ms' => $tc['latency_ms'],
                ], $this->toolCalls), 0, (int) config('ai.tools.max_total_calls', 6)),
                'errors' => $this->error ? [$this->error] : [],
                'usage' => $this->usage->toArray(),
            ],
        ];
    }
}

