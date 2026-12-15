<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NvidiaProvider implements AiProviderInterface
{
    public function generate(string $prompt): string
    {
        return $this->generateWithUsage($prompt)['text'];
    }

    public function generateWithUsage(string $prompt): array
    {
        $result = $this->generateContents([[
            'role' => 'user',
            'parts' => [['text' => $prompt]],
        ]], [
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => (int) config('services.nvidia.max_output_tokens', 350),
            ],
            'timeout' => 25,
            'require_text' => true,
        ]);

        if (($result['error'] ?? null) === 'provider_unconfigured') {
            $result['text'] = 'I’m running in local fallback mode. ALPHACONNECT is an ISP billing and hotspot management app with PPPoE, RouterOS, billing, payments, and support workflows. Ask me about a specific dashboard area or feature and I’ll narrow it down.';
        } elseif (! ($result['completed'] ?? false) && trim((string) ($result['text'] ?? '')) === '') {
            $result['text'] = 'The AI service is temporarily unavailable. Please try again in a moment.';
        }

        return [
            'text' => $result['text'],
            'prompt_tokens' => $result['prompt_tokens'],
            'completion_tokens' => $result['completion_tokens'],
            'total_tokens' => $result['total_tokens'],
            'model' => $result['model'],
            'completed' => $result['completed'],
            'usage_available' => $result['usage_available'],
            'finish_reason' => $result['finish_reason'],
            'error' => $result['error'],
        ];
    }

    public function stream(string $prompt, callable $onChunk, ?callable $onModel = null): array
    {
        $result = $this->streamContents([[
            'role' => 'user',
            'parts' => [['text' => $prompt]],
        ]], $onChunk, $onModel, [
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => (int) config('services.nvidia.max_output_tokens', 350),
            ],
            'timeout' => 60,
        ]);

        return [
            'text' => $result['text'],
            'prompt_tokens' => $result['prompt_tokens'],
            'completion_tokens' => $result['completion_tokens'],
            'total_tokens' => $result['total_tokens'],
            'model' => $result['model'],
            'completed' => $result['completed'],
            'usage_available' => $result['usage_available'],
            'finish_reason' => $result['finish_reason'],
            'error' => $result['error'],
        ];
    }

    public function generateContents(array $contents, array $options = []): array
    {
        $apiKey = config('services.nvidia.api_key');
        if (blank($apiKey)) {
            return $this->emptyNormalizedResult('local-fallback', 'provider_unconfigured');
        }

        $model = (string) ($options['pinnedModel'] ?? config('services.nvidia.model', 'nvidia/nemotron-3.5-lightning-30b-a3b'));
        $timeout = (int) ($options['timeout'] ?? config('services.nvidia.agent_timeout_seconds', 20));
        $payload = $this->buildChatPayload($contents, $model, $options, false);
        $requireText = (bool) ($options['require_text'] ?? false);

        try {
            $response = Http::withOptions($this->resolveHttpOptions())
                ->withToken($apiKey)
                ->timeout($timeout)
                ->post($this->endpointUrl(), $payload);

            if ($response->successful()) {
                $normalized = $this->normalizeGenerateResponse((array) $response->json(), $model);
                if ($requireText && trim($normalized['text']) === '' && $normalized['function_calls'] === []) {
                    return $this->emptyNormalizedResult($model, $normalized['error'] ?? 'generation_incomplete');
                }

                return $normalized;
            }

            return $this->handleErrorResponse($response, $model);
        } catch (\Throwable $e) {
            Log::warning('NVIDIA NIM API call failed', [
                'model' => $model,
                'error' => $e->getMessage(),
            ]);

            return $this->emptyNormalizedResult($model, 'provider_unavailable');
        }
    }

    public function streamContents(array $contents, callable $onChunk, ?callable $onModel = null, array $options = []): array
    {
        $apiKey = config('services.nvidia.api_key');
        if (blank($apiKey)) {
            return $this->emptyNormalizedResult('local-fallback', 'provider_unconfigured');
        }

        $model = (string) ($options['pinnedModel'] ?? config('services.nvidia.model', 'nvidia/nemotron-3.5-lightning-30b-a3b'));
        $timeout = (int) ($options['timeout'] ?? config('services.nvidia.agent_timeout_seconds', 20));
        $payload = $this->buildChatPayload($contents, $model, $options, true);

        if ($onModel !== null) {
            $onModel($model);
        }

        try {
            $response = Http::withOptions(array_merge($this->resolveHttpOptions(), ['stream' => true]))
                ->withToken($apiKey)
                ->timeout($timeout)
                ->post($this->endpointUrl(), $payload);

            if (! $response->successful()) {
                return $this->handleErrorResponse($response, $model);
            }

            $streamResult = $this->readStream($response, $onChunk);
            if ($streamResult['error'] !== null) {
                return $this->emptyNormalizedResult($model, $streamResult['error']);
            }

            return $this->generationResult(
                text: $streamResult['text'],
                promptTokens: $streamResult['prompt_tokens'],
                completionTokens: $streamResult['completion_tokens'],
                totalTokens: $streamResult['total_tokens'],
                model: $model,
                completed: $streamResult['completed'],
                usageAvailable: $streamResult['usage_available'],
                finishReason: $streamResult['finish_reason'],
                error: $streamResult['completed'] ? null : 'generation_incomplete',
                functionCalls: $streamResult['function_calls'],
            );
        } catch (\Throwable $e) {
            Log::warning('NVIDIA NIM streaming call failed', [
                'model' => $model,
                'error' => $e->getMessage(),
            ]);

            return $this->emptyNormalizedResult($model, 'provider_unavailable');
        }
    }

    protected function endpointUrl(): string
    {
        $baseUrl = rtrim((string) config('services.nvidia.base_url', 'https://integrate.api.nvidia.com/v1'), '/');

        return $baseUrl.'/chat/completions';
    }

    protected function buildChatPayload(array $contents, string $model, array $options, bool $stream): array
    {
        $messages = [];

        if (! empty($options['systemInstruction']['parts'][0]['text'])) {
            $messages[] = [
                'role' => 'system',
                'content' => (string) $options['systemInstruction']['parts'][0]['text']
                    ."\n\nFormatting rule: Do not use Markdown tables (|---|) or **bold** asterisks. Use plain text and simple bullet points.",
            ];
        }

        foreach ($contents as $item) {
            $role = ($item['role'] ?? 'user') === 'model' ? 'assistant' : (string) ($item['role'] ?? 'user');
            $parts = (array) ($item['parts'] ?? []);
            $textParts = [];
            $toolCalls = [];
            $toolResponses = [];

            foreach ($parts as $idx => $part) {
                if (isset($part['text'])) {
                    $textParts[] = (string) $part['text'];
                } elseif (isset($part['functionCall'])) {
                    $call = (array) $part['functionCall'];
                    $toolCalls[] = [
                        'id' => (string) ($call['id'] ?? 'call_'.$idx),
                        'type' => 'function',
                        'function' => [
                            'name' => (string) ($call['name'] ?? ''),
                            'arguments' => json_encode((array) ($call['args'] ?? []), JSON_UNESCAPED_SLASHES) ?: '{}',
                        ],
                    ];
                } elseif (isset($part['functionResponse'])) {
                    $resp = (array) $part['functionResponse'];
                    $toolResponses[] = [
                        'role' => 'tool',
                        'tool_call_id' => (string) ($resp['id'] ?? 'call_'.$idx),
                        'name' => (string) ($resp['name'] ?? ''),
                        'content' => json_encode($resp['response'] ?? [], JSON_UNESCAPED_SLASHES) ?: '{}',
                    ];
                }
            }

            if ($textParts !== [] || $toolCalls !== []) {
                $msg = ['role' => $role];
                if ($textParts !== []) {
                    $msg['content'] = implode("\n", $textParts);
                } elseif ($toolCalls !== []) {
                    $msg['content'] = null;
                }
                if ($toolCalls !== []) {
                    $msg['tool_calls'] = $toolCalls;
                }
                $messages[] = $msg;
            }

            foreach ($toolResponses as $toolMsg) {
                $messages[] = $toolMsg;
            }
        }

        $genConfig = (array) ($options['generationConfig'] ?? []);
        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => (float) ($genConfig['temperature'] ?? 0.2),
            'max_tokens' => (int) ($genConfig['maxOutputTokens'] ?? config('services.nvidia.max_output_tokens', 350)),
            'stream' => $stream,
        ];

        if ($stream) {
            $payload['stream_options'] = ['include_usage' => true];
        }

        if (! config('services.nvidia.enable_thinking', false)) {
            $payload['chat_template_kwargs'] = ['enable_thinking' => false];
        }

        $tools = $this->translateTools((array) ($options['tools'] ?? []));
        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        return $payload;
    }

    protected function translateTools(array $geminiTools): array
    {
        $tools = [];
        foreach ($geminiTools as $item) {
            $declarations = isset($item['functionDeclarations']) && is_array($item['functionDeclarations'])
                ? $item['functionDeclarations']
                : [$item];

            foreach ($declarations as $decl) {
                if (empty($decl['name'])) {
                    continue;
                }
                $tools[] = [
                    'type' => 'function',
                    'function' => [
                        'name' => (string) $decl['name'],
                        'description' => (string) ($decl['description'] ?? ''),
                        'parameters' => (array) ($decl['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()]),
                    ],
                ];
            }
        }

        return $tools;
    }

    protected function normalizeGenerateResponse(array $data, string $model): array
    {
        $choice = $data['choices'][0] ?? [];
        $message = (array) ($choice['message'] ?? []);
        $text = (string) ($message['content'] ?? '');
        $finishReason = isset($choice['finish_reason']) ? strtoupper((string) $choice['finish_reason']) : null;
        $usage = (array) ($data['usage'] ?? []);

        $functionCalls = [];
        foreach ((array) ($message['tool_calls'] ?? []) as $tc) {
            $fn = (array) ($tc['function'] ?? []);
            $args = json_decode((string) ($fn['arguments'] ?? '{}'), true);
            $functionCalls[] = [
                'id' => (string) ($tc['id'] ?? ''),
                'name' => (string) ($fn['name'] ?? ''),
                'args' => is_array($args) ? $args : [],
            ];
        }

        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));
        $usageAvailable = isset($usage['prompt_tokens']) || isset($usage['completion_tokens']);
        $completed = in_array($finishReason, ['STOP', 'TOOL_CALLS', 'FUNCTION_CALL'], true) || $text !== '' || $functionCalls !== [];

        return $this->generationResult(
            text: $text,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: $totalTokens,
            model: (string) ($data['model'] ?? $model),
            completed: $completed,
            usageAvailable: $usageAvailable,
            finishReason: $finishReason,
            error: $completed ? null : 'generation_incomplete',
            functionCalls: $functionCalls,
        );
    }

    protected function readStream($response, callable $onChunk): array
    {
        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        $result = [
            'text' => '',
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'usage_available' => false,
            'finish_reason' => null,
            'completed' => false,
            'error' => null,
            'function_calls' => [],
        ];
        $toolCallChunks = [];

        while (! $body->eof()) {
            $buffer .= $body->read(4096);
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                if ($line === '' || ! str_starts_with($line, 'data:')) {
                    continue;
                }

                $payload = trim(substr($line, 5));
                if ($payload === '[DONE]') {
                    $result['completed'] = true;
                    break 2;
                }

                $decoded = json_decode($payload, true);
                if (! is_array($decoded)) {
                    continue;
                }

                if (isset($decoded['usage']) && is_array($decoded['usage'])) {
                    $result['prompt_tokens'] = (int) ($decoded['usage']['prompt_tokens'] ?? 0);
                    $result['completion_tokens'] = (int) ($decoded['usage']['completion_tokens'] ?? 0);
                    $result['total_tokens'] = (int) ($decoded['usage']['total_tokens'] ?? ($result['prompt_tokens'] + $result['completion_tokens']));
                    $result['usage_available'] = true;
                }

                $choice = $decoded['choices'][0] ?? null;
                if (! is_array($choice)) {
                    continue;
                }

                if (isset($choice['finish_reason']) && $choice['finish_reason'] !== null) {
                    $result['finish_reason'] = strtoupper((string) $choice['finish_reason']);
                    $result['completed'] = true;
                }

                $delta = (array) ($choice['delta'] ?? []);
                if (isset($delta['content']) && is_string($delta['content']) && $delta['content'] !== '') {
                    $result['text'] .= $delta['content'];
                    $onChunk($delta['content']);
                }

                if (! empty($delta['tool_calls']) && is_array($delta['tool_calls'])) {
                    foreach ($delta['tool_calls'] as $tc) {
                        $idx = (int) ($tc['index'] ?? 0);
                        if (! isset($toolCallChunks[$idx])) {
                            $toolCallChunks[$idx] = ['id' => '', 'name' => '', 'arguments' => ''];
                        }
                        if (! empty($tc['id'])) {
                            $toolCallChunks[$idx]['id'] .= (string) $tc['id'];
                        }
                        if (! empty($tc['function']['name'])) {
                            $toolCallChunks[$idx]['name'] .= (string) $tc['function']['name'];
                        }
                        if (! empty($tc['function']['arguments'])) {
                            $toolCallChunks[$idx]['arguments'] .= (string) $tc['function']['arguments'];
                        }
                    }
                }
            }
        }

        foreach ($toolCallChunks as $tc) {
            $args = json_decode($tc['arguments'] ?: '{}', true);
            $result['function_calls'][] = [
                'id' => $tc['id'],
                'name' => $tc['name'],
                'args' => is_array($args) ? $args : [],
            ];
        }

        return $result;
    }

    private function handleErrorResponse($response, string $model): array
    {
        $status = $response->status();
        Log::warning('NVIDIA NIM API returned non-200 status', [
            'model' => $model,
            'status' => $status,
            'body_hash' => hash('sha256', $response->body()),
        ]);

        $errorCode = match (true) {
            $status === 429 => 'rate_limited',
            $status === 400 => 'invalid_request',
            default => 'provider_unavailable',
        };

        return $this->emptyNormalizedResult($model, $errorCode);
    }

    private function emptyNormalizedResult(?string $model, ?string $error, ?string $providerMessage = null): array
    {
        return $this->generationResult(
            text: '',
            promptTokens: 0,
            completionTokens: 0,
            totalTokens: 0,
            model: $model ?? 'unavailable',
            completed: false,
            usageAvailable: false,
            finishReason: null,
            error: $error,
            providerMessage: $providerMessage,
        );
    }

    private function generationResult(
        string $text,
        int $promptTokens,
        int $completionTokens,
        int $totalTokens,
        string $model,
        bool $completed,
        bool $usageAvailable,
        ?string $finishReason,
        ?string $error,
        ?string $providerMessage = null,
        array $functionCalls = [],
        array $rawParts = []
    ): array {
        return [
            'text' => $text,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'model' => $model,
            'completed' => $completed,
            'usage_available' => $usageAvailable,
            'finish_reason' => $finishReason,
            'error' => $error,
            'provider_message' => $providerMessage,
            'function_calls' => $functionCalls,
            'raw_parts' => $rawParts,
        ];
    }

    protected function resolveHttpOptions(): array
    {
        $caBundle = config('services.nvidia.ca_bundle');
        if (is_string($caBundle) && $caBundle !== '' && file_exists($caBundle)) {
            return ['verify' => $caBundle];
        }

        return [];
    }
}
