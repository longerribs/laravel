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
        $preferredModel = config('services.gemini.model', 'gemini-3.5-flash-lite');
        $fallbackModels = config('services.gemini.fallback_models', [
            'gemini-flash-latest',
            'gemini-3.8-flash',
            'gemini-3.5-flash',
        ]);

        if (blank($apiKey)) {
            $fallback = 'I’m running in local fallback mode. ALPHACONNECT is an ISP billing and hotspot management app with PPPoE, RouterOS, billing, payments, and support workflows. Ask me about a specific dashboard area or feature and I’ll narrow it down.';

            return [
                'text' => $fallback,
                'prompt_tokens' => (int) ceil(mb_strlen($prompt) / 4),
                'completion_tokens' => (int) ceil(mb_strlen($fallback) / 4),
                'total_tokens' => (int) ceil((mb_strlen($prompt) + mb_strlen($fallback)) / 4),
                'model' => 'local-fallback',
            ];
        }

        $models = array_values(array_filter(array_unique(array_merge([$preferredModel], (array) $fallbackModels))));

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

                    if (! empty(trim($text))) {
                        $promptTokens = (int) data_get($data, 'usageMetadata.promptTokenCount', ceil(mb_strlen($prompt) / 4));
                        $completionTokens = (int) data_get($data, 'usageMetadata.candidatesTokenCount', ceil(mb_strlen($text) / 4));
                        $totalTokens = (int) data_get($data, 'usageMetadata.totalTokenCount', $promptTokens + $completionTokens);

                        return [
                            'text' => trim($text),
                            'prompt_tokens' => $promptTokens,
                            'completion_tokens' => $completionTokens,
                            'total_tokens' => $totalTokens,
                            'model' => $model,
                        ];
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
            'prompt_tokens' => (int) ceil(mb_strlen($prompt) / 4),
            'completion_tokens' => (int) ceil(mb_strlen($fallbackMsg) / 4),
            'total_tokens' => (int) ceil((mb_strlen($prompt) + mb_strlen($fallbackMsg)) / 4),
            'model' => $preferredModel,
        ];
    }

    public function stream(string $prompt, callable $onChunk): string
    {
        $apiKey = config('services.gemini.api_key');

        if (blank($apiKey)) {
            $fallback = 'I am running in local fallback mode. Ask me about ALPHACONNECT packages, subscribers, billing, payments, routers, or support.';
            foreach (preg_split('/(\s+)/u', $fallback, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $chunk) {
                $onChunk($chunk);
            }

            return $fallback;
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

                $answer = $this->readStream($response, function (string $chunk) use (&$modelAnswer, $onChunk): void {
                    $modelAnswer .= $chunk;
                    $onChunk($chunk);
                });
                if ($answer !== '') {
                    return $answer;
                }
            } catch (\Throwable $e) {
                Log::warning('Gemini streaming request failed', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);

                if ($modelAnswer !== '') {
                    return $modelAnswer;
                }
            }
        }

        $message = 'The AI service is temporarily unavailable. Please try again in a moment.';
        $onChunk($message);

        return $message;
    }

    protected function readStream($response, callable $onChunk): string
    {
        $stream = $response->toPsrResponse()->getBody();
        $buffer = '';
        $answer = '';

        while (! $stream->eof()) {
            $buffer .= $stream->read(2048);

            while (($lineEnd = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $lineEnd));
                $buffer = substr($buffer, $lineEnd + 1);
                $answer .= $this->emitSseLine($line, $onChunk);
            }
        }

        if (trim($buffer) !== '') {
            $answer .= $this->emitSseLine(trim($buffer), $onChunk);
        }

        return $answer;
    }

    protected function emitSseLine(string $line, callable $onChunk): string
    {
        if (! str_starts_with($line, 'data:')) {
            return '';
        }

        $payload = json_decode(trim(substr($line, 5)), true);
        $parts = data_get($payload, 'candidates.0.content.parts', []);
        $text = collect($parts)->pluck('text')->filter()->implode('');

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

    protected function models(): array
    {
        return array_values(array_filter(array_unique(array_merge(
            [config('services.gemini.model', 'gemini-2.5-flash')],
            (array) config('services.gemini.fallback_models', [])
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
