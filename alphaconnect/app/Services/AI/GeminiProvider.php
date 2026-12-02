<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider
{
    public function generate(string $prompt): string
    {
        return $this->generateWithUsage($prompt)['text'];
    }

    public function generateWithUsage(string $prompt): array
    {
        $apiKey = config('services.gemini.api_key');
        $models = $this->models();
        $preferredModel = $models[0] ?? 'gemini-2.5-flash-lite';

        if (blank($apiKey)) {
            $fallback = 'I’m running in local fallback mode. ALPHACONNECT is an ISP billing and hotspot management app with PPPoE, RouterOS, billing, payments, and support workflows. Ask me about a specific dashboard area or feature and I’ll narrow it down.';

            return [
                'text' => $fallback,
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'model' => 'local-fallback',
                'completed' => false,
                'usage_available' => false,
                'finish_reason' => null,
                'error' => 'provider_unconfigured',
            ];
        }

        $options = $this->resolveHttpOptions();

        foreach ($models as $model) {
            try {
                $response = Http::withOptions($options)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->timeout(25)
                    ->post(
                        'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent',
                        $this->requestPayload($prompt)
                    );

                if ($response->successful()) {
                    $data = $response->json();
                    $parts = data_get($data, 'candidates.0.content.parts', []);
                    $text = collect($parts)->pluck('text')->filter()->implode("\n");
                    $finishReason = data_get($data, 'candidates.0.finishReason');
                    $promptTokens = data_get($data, 'usageMetadata.promptTokenCount');
                    $completionTokens = data_get($data, 'usageMetadata.candidatesTokenCount');
                    $totalTokens = data_get($data, 'usageMetadata.totalTokenCount');
                    $usageAvailable = is_numeric($promptTokens)
                        && is_numeric($completionTokens)
                        && is_numeric($totalTokens);

                    if (trim($text) !== '') {
                        return $this->generationResult(
                            trim($text),
                            $model,
                            $usageAvailable ? (int) $promptTokens : null,
                            $usageAvailable ? (int) $completionTokens : null,
                            $usageAvailable ? (int) $totalTokens : null,
                            $finishReason,
                            $usageAvailable && $finishReason === 'STOP',
                            $usageAvailable ? null : 'usage_unavailable'
                        );
                    }
                } else {
                    Log::warning('Gemini API call returned non-200 status', [
                        'model' => $model,
                        'status' => $response->status(),
                        'response' => $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Gemini API request failed', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }
        }

        $fallbackMsg = 'The AI service is temporarily unavailable. Please try again in a moment.';

        return [
            'text' => $fallbackMsg,
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'total_tokens' => null,
            'model' => 'unavailable',
            'completed' => false,
            'usage_available' => false,
            'finish_reason' => null,
            'error' => 'provider_unavailable',
        ];
    }

    public function stream(string $prompt, callable $onChunk, ?callable $onModel = null): array
    {
        $apiKey = config('services.gemini.api_key');

        if (blank($apiKey)) {
            $result = [
                'text' => '',
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'model' => 'local-fallback',
                'completed' => false,
                'usage_available' => false,
                'finish_reason' => null,
                'error' => 'provider_unconfigured',
            ];
            $onModel?->__invoke('local-fallback');

            return $result;
        }

        $models = $this->models();
        $options = array_merge($this->resolveHttpOptions(), ['stream' => true]);

        foreach ($models as $model) {
            $modelAnswer = '';

            try {
                $response = Http::withOptions($options)
                    ->withHeaders([
                        'x-goog-api-key' => $apiKey,
                        'Accept' => 'text/event-stream',
                    ])
                    ->timeout(60)
                    ->post(
                        'https://generativelanguage.googleapis.com/v1beta/models/'.$model.':streamGenerateContent?alt=sse',
                        $this->requestPayload($prompt)
                    );

                if (! $response->successful()) {
                    Log::warning('Gemini streaming request returned non-200 status', [
                        'model' => $model,
                        'status' => $response->status(),
                    ]);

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
                    $result = [
                        'text' => $modelAnswer,
                        'prompt_tokens' => null,
                        'completion_tokens' => null,
                        'total_tokens' => null,
                        'model' => $model,
                        'completed' => false,
                        'usage_available' => false,
                        'finish_reason' => null,
                        'error' => 'stream_transport_failed',
                    ];
                    $onModel?->__invoke($model);

                    return $result;
                }
            }
        }

        $result = [
            'text' => '',
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'total_tokens' => null,
            'model' => 'unavailable',
            'completed' => false,
            'usage_available' => false,
            'finish_reason' => null,
            'error' => 'provider_unavailable',
        ];
        $onModel?->__invoke('unavailable');

        return $result;
    }

    protected function readStream($response, callable $onChunk): array
    {
        $stream = $response->toPsrResponse()->getBody();
        $buffer = '';
        $answer = '';
        $result = [
            'text' => '',
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'total_tokens' => null,
            'model' => null,
            'completed' => false,
            'usage_available' => false,
            'finish_reason' => null,
            'error' => null,
        ];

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

        if ($finishReason !== null) {
            $result['finish_reason'] = $finishReason;
        }
        if (is_numeric($promptTokens) && is_numeric($completionTokens) && is_numeric($totalTokens)) {
            $result['prompt_tokens'] = (int) $promptTokens;
            $result['completion_tokens'] = (int) $completionTokens;
            $result['total_tokens'] = (int) $totalTokens;
            $result['usage_available'] = true;
        }

        if ($text !== '') {
            $onChunk($text);
        }

        return $text;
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
            [config('services.gemini.model', 'gemini-2.5-flash-lite')],
            (array) config('services.gemini.fallback_models', ['gemini-3.5-flash-lite'])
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
