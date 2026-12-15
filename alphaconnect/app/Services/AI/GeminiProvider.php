<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider implements AiProviderInterface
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
                'maxOutputTokens' => (int) config('services.gemini.max_output_tokens', 350),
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
                'maxOutputTokens' => (int) config('services.gemini.max_output_tokens', 350),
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
        $apiKey = config('services.gemini.api_key');
        if (blank($apiKey)) {
            return $this->emptyNormalizedResult('local-fallback', 'provider_unconfigured');
        }

        $models = ! empty($options['pinnedModel']) ? [(string) $options['pinnedModel']] : $this->models();
        $httpOptions = $this->resolveHttpOptions();
        $timeout = (int) ($options['timeout'] ?? config('services.gemini.agent_timeout_seconds', 20));
        $payload = $this->buildContentsPayload($contents, $options);
        $requireText = (bool) ($options['require_text'] ?? false);
        $lastError = 'provider_unavailable';

        foreach ($models as $model) {
            try {
                $response = Http::withOptions($httpOptions)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->timeout($timeout)
                    ->post(
                        'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent',
                        $payload
                    );

                if ($response->successful()) {
                    $normalized = $this->normalizeGenerateResponse((array) $response->json(), $model);
                    if ($requireText && trim($normalized['text']) === '' && $normalized['function_calls'] === []) {
                        $lastError = $normalized['error'] ?? 'generation_incomplete';
                        continue;
                    }

                    return $normalized;
                }

                $status = $response->status();
                $body = $response->body();
                Log::warning('Gemini API call returned non-200 status', [
                    'model' => $model,
                    'status' => $status,
                    'body_hash' => hash('sha256', $body),
                ]);

                if ($status === 400) {
                    $errorCode = stripos($body, 'thought') !== false && stripos($body, 'signature') !== false
                        ? 'missing_thought_signature'
                        : 'invalid_request';

                    return $this->emptyNormalizedResult($model, $errorCode, $this->providerErrorMessage($response));
                }

                if ($status === 429) {
                    $lastError = 'provider_rate_limited';
                    if (! empty($options['pinnedModel'])) {
                        return $this->emptyNormalizedResult($model, $lastError);
                    }
                    continue;
                }

                $lastError = 'provider_unavailable';
            } catch (\Throwable $e) {
                Log::warning('Gemini API request failed', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);
                $lastError = 'transport_failed';
                if (! empty($options['pinnedModel'])) {
                    return $this->emptyNormalizedResult($model, $lastError);
                }
            }
        }

        return $this->emptyNormalizedResult('unavailable', $lastError);
    }

    public function streamContents(array $contents, callable $onChunk, ?callable $onModel = null, array $options = []): array
    {
        $apiKey = config('services.gemini.api_key');
        if (blank($apiKey)) {
            $result = $this->emptyNormalizedResult('local-fallback', 'provider_unconfigured');
            $onModel?->__invoke('local-fallback');

            return $result;
        }

        $models = ! empty($options['pinnedModel']) ? [(string) $options['pinnedModel']] : $this->models();
        $httpOptions = array_merge($this->resolveHttpOptions(), ['stream' => true]);
        $timeout = (int) ($options['timeout'] ?? 60);
        $payload = $this->buildContentsPayload($contents, $options);
        $lastError = 'provider_unavailable';

        foreach ($models as $model) {
            $modelAnswer = '';

            try {
                $response = Http::withOptions($httpOptions)
                    ->withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Accept' => 'text/event-stream',
                    ])
                    ->timeout($timeout)
                    ->post(
                        'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':streamGenerateContent?alt=sse',
                        $payload
                    );

                if (! $response->successful()) {
                    $status = $response->status();
                    $body = $response->body();
                    Log::warning('Gemini streaming request returned non-200 status', [
                        'model' => $model,
                        'status' => $status,
                        'body_hash' => hash('sha256', $body),
                    ]);

                    if ($status === 400) {
                        $errorCode = stripos($body, 'thought') !== false && stripos($body, 'signature') !== false
                            ? 'missing_thought_signature'
                            : 'invalid_request';
                        $onModel?->__invoke($model);

                        return $this->emptyNormalizedResult($model, $errorCode, $this->providerErrorMessage($response));
                    }

                    $lastError = $status === 429 ? 'provider_rate_limited' : 'provider_unavailable';
                    if (! empty($options['pinnedModel'])) {
                        $onModel?->__invoke($model);

                        return $this->emptyNormalizedResult($model, $lastError);
                    }
                    continue;
                }

                $result = $this->readStream($response, function (string $chunk) use (&$modelAnswer, $onChunk): void {
                    $modelAnswer .= $chunk;
                    $onChunk($chunk);
                });
                $result['model'] = $model;

                if ($modelAnswer !== '' || $result['completed']) {
                    $onModel?->__invoke($model);

                    return $result;
                }
            } catch (\Throwable $e) {
                Log::warning('Gemini streaming request failed', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);

                if ($modelAnswer !== '') {
                    $result = $this->emptyNormalizedResult($model, 'stream_transport_failed');
                    $result['text'] = $modelAnswer;
                    $onModel?->__invoke($model);

                    return $result;
                }
                $lastError = 'transport_failed';
            }
        }

        $result = $this->emptyNormalizedResult('unavailable', $lastError);
        $onModel?->__invoke('unavailable');

        return $result;
    }

    protected function readStream($response, callable $onChunk): array
    {
        $stream = $response->toPsrResponse()->getBody();
        $buffer = '';
        $answer = '';
        $result = $this->emptyNormalizedResult(null, null);

        while (! $stream->eof()) {
            $buffer .= $stream->read(2048);

            while (($lineEnd = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $lineEnd));
                $buffer = substr($buffer, $lineEnd + 1);
                $answer .= $this->emitSseLine($line, $onChunk, $result);
            }
        }

        if (trim($buffer) !== '') {
            $answer .= $this->emitSseLine(trim($buffer), $onChunk, $result);
        }

        $result['text'] = $answer;
        $result['completed'] = $result['usage_available'] && $result['finish_reason'] === 'STOP' && trim($answer) !== '';
        if (! $result['usage_available']) {
            $result['error'] = 'usage_unavailable';
        } elseif ($result['finish_reason'] !== 'STOP') {
            $result['error'] = 'generation_incomplete';
        }

        return $result;
    }

    protected function emitSseLine(string $line, callable $onChunk, array &$result): string
    {
        if (! str_starts_with($line, 'data:')) {
            return '';
        }

        $payload = json_decode(trim(substr($line, 5)), true);
        if (! is_array($payload)) {
            return '';
        }

        $parts = data_get($payload, 'candidates.0.content.parts', []);
        $text = collect($parts)->pluck('text')->filter()->implode('');
        $finishReason = data_get($payload, 'candidates.0.finishReason');
        $promptTokens = data_get($payload, 'usageMetadata.promptTokenCount');
        $completionTokens = data_get($payload, 'usageMetadata.candidatesTokenCount');
        $totalTokens = data_get($payload, 'usageMetadata.totalTokenCount');
        $thoughtTokens = data_get($payload, 'usageMetadata.thoughtsTokenCount');
        $toolUsePromptTokens = data_get($payload, 'usageMetadata.toolUsePromptTokenCount');

        if ($finishReason !== null) {
            $result['finish_reason'] = $finishReason;
        }
        if (is_numeric($promptTokens) && is_numeric($completionTokens) && is_numeric($totalTokens)) {
            $toolPrompt = is_numeric($toolUsePromptTokens) ? (int) $toolUsePromptTokens : 0;
            $thoughts = is_numeric($thoughtTokens) ? (int) $thoughtTokens : 0;
            $result['prompt_tokens'] = (int) $promptTokens + $toolPrompt;
            $result['completion_tokens'] = (int) $completionTokens + $thoughts;
            $result['candidate_tokens'] = (int) $completionTokens;
            $result['thought_tokens'] = $thoughts;
            $result['tool_use_prompt_tokens'] = $toolPrompt;
            $result['total_tokens'] = (int) $totalTokens;
            $result['usage_available'] = true;
        }
        if (isset($payload['responseId'])) {
            $result['response_id'] = (string) $payload['responseId'];
        }

        if ($text !== '') {
            $onChunk($text);
        }

        return $text;
    }

    protected function buildContentsPayload(array $contents, array $options = []): array
    {
        $payload = [
            'contents' => $contents,
            'generationConfig' => array_merge([
                'temperature' => 0.2,
                'maxOutputTokens' => (int) config('ai.tools.max_output_tokens', 600),
            ], $options['generationConfig'] ?? []),
        ];

        if (! empty($options['systemInstruction'])) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => (string) $options['systemInstruction']]],
            ];
        }

        if (! empty($options['tools']) && is_array($options['tools'])) {
            $payload['tools'] = [
                ['functionDeclarations' => array_values($options['tools'])],
            ];
        }

        if (! empty($options['toolConfig']) && is_array($options['toolConfig'])) {
            $payload['toolConfig'] = [
                'functionCallingConfig' => $options['toolConfig'],
            ];
        }

        return $payload;
    }

    protected function normalizeGenerateResponse(array $data, string $model): array
    {
        $content = data_get($data, 'candidates.0.content', []);
        $parts = is_array($content['parts'] ?? null) ? $content['parts'] : [];
        foreach ($parts as $index => $part) {
            if (is_array($part)
                && is_array($part['functionCall'] ?? null)
                && ($part['functionCall']['args'] ?? null) === []) {
                $parts[$index]['functionCall']['args'] = new \stdClass();
            }
        }
        if ($parts !== []) {
            $content['parts'] = $parts;
        }
        $text = trim(collect($parts)->filter(fn ($p) => is_array($p) && isset($p['text']) && empty($p['thought']))->pluck('text')->implode("\n"));
        if ($text === '') {
            $text = trim(collect($parts)->filter(fn ($p) => is_array($p) && isset($p['text']))->pluck('text')->implode("\n"));
        }

        $functionCalls = [];
        foreach ($parts as $part) {
            if (is_array($part) && isset($part['functionCall']) && is_array($part['functionCall'])) {
                $fc = $part['functionCall'];
                $functionCalls[] = [
                    'name' => (string) ($fc['name'] ?? ''),
                    'args' => is_array($fc['args'] ?? null) ? $fc['args'] : [],
                    'id' => isset($fc['id']) ? (string) $fc['id'] : null,
                ];
            }
        }

        $finishReason = data_get($data, 'candidates.0.finishReason');
        $promptTokens = data_get($data, 'usageMetadata.promptTokenCount');
        $completionTokens = data_get($data, 'usageMetadata.candidatesTokenCount');
        $totalTokens = data_get($data, 'usageMetadata.totalTokenCount');
        $thoughtTokens = data_get($data, 'usageMetadata.thoughtsTokenCount');
        $toolUsePromptTokens = data_get($data, 'usageMetadata.toolUsePromptTokenCount');
        $usageAvailable = is_numeric($promptTokens) && is_numeric($completionTokens) && is_numeric($totalTokens);

        $toolPrompt = is_numeric($toolUsePromptTokens) ? (int) $toolUsePromptTokens : 0;
        $thoughts = is_numeric($thoughtTokens) ? (int) $thoughtTokens : 0;

        $error = null;
        if (in_array($finishReason, ['MALFORMED_FUNCTION_CALL', 'UNEXPECTED_TOOL_CALL', 'TOO_MANY_TOOL_CALLS'], true)) {
            $error = 'tool_protocol_error';
        } elseif ($finishReason === 'MISSING_THOUGHT_SIGNATURE') {
            $error = 'missing_thought_signature';
        } elseif (! $usageAvailable) {
            $error = 'usage_unavailable';
        } elseif ($finishReason !== 'STOP') {
            $error = 'generation_incomplete';
        }

        $completed = $usageAvailable && $finishReason === 'STOP' && $error === null && ($text !== '' || $functionCalls !== []);

        return [
            'text' => $text,
            'parts' => $parts,
            'raw_content' => $content,
            'function_calls' => $functionCalls,
            'model' => $model,
            'finish_reason' => $finishReason,
            'prompt_tokens' => $usageAvailable ? ((int) $promptTokens + $toolPrompt) : null,
            'completion_tokens' => $usageAvailable ? ((int) $completionTokens + $thoughts) : null,
            'candidate_tokens' => $usageAvailable ? (int) $completionTokens : null,
            'thought_tokens' => $usageAvailable ? $thoughts : null,
            'tool_use_prompt_tokens' => $usageAvailable ? $toolPrompt : null,
            'total_tokens' => $usageAvailable ? (int) $totalTokens : null,
            'usage_available' => $usageAvailable,
            'response_id' => isset($data['responseId']) ? (string) $data['responseId'] : null,
            'error' => $error,
            'completed' => $completed,
        ];
    }

    private function providerErrorMessage($response): ?string
    {
        $message = data_get($response->json(), 'error.message');
        if (! is_string($message) || trim($message) === '') {
            return null;
        }

        return mb_substr(trim($message), 0, 500);
    }

    private function emptyNormalizedResult(?string $model, ?string $error, ?string $providerMessage = null): array
    {
        return [
            'text' => '',
            'parts' => [],
            'raw_content' => [],
            'function_calls' => [],
            'model' => $model,
            'finish_reason' => null,
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'candidate_tokens' => null,
            'thought_tokens' => null,
            'tool_use_prompt_tokens' => null,
            'total_tokens' => null,
            'usage_available' => false,
            'response_id' => null,
            'provider_message' => $providerMessage,
            'error' => $error,
            'completed' => false,
        ];
    }

    protected function requestPayload(string $prompt): array
    {
        return [
            'contents' => [[
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => 350,
            ],
        ];
    }

    private function generationResult(
        string $text,
        string $model,
        ?int $promptTokens,
        ?int $completionTokens,
        ?int $totalTokens,
        ?string $finishReason,
        bool $completed,
        ?string $error
    ): array {
        return [
            'text' => $text,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'model' => $model,
            'completed' => $completed,
            'usage_available' => $promptTokens !== null && $completionTokens !== null && $totalTokens !== null,
            'finish_reason' => $finishReason,
            'error' => $error ?? ($completed ? null : 'generation_incomplete'),
        ];
    }

    protected function models(): array
    {
        return array_values(array_filter(array_unique(array_merge(
            [config('services.gemini.model', 'gemini-3.5-flash-lite')],
            (array) config('services.gemini.fallback_models', ['gemini-flash-lite-latest'])
        ))));
    }

    protected function resolveHttpOptions(): array
    {
        $options = [];
        $caCandidates = [
            config('services.gemini.ca_bundle'),
            config('services.mpesa.ca_bundle'),
            'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt',
            'C:/xammp/apache/bin/curl-ca-bundle.crt',
            'C:/xammp/perl/vendor/lib/Mozilla/CA/cacert.pem',
        ];

        foreach ($caCandidates as $ca) {
            if (! empty($ca) && file_exists($ca)) {
                $options['verify'] = $ca;
                break;
            }
        }

        return $options;
    }
}
