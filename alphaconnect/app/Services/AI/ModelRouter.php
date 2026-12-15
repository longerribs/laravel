<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Log;

class ModelRouter implements AiProviderInterface
{
    public function __construct(
        private readonly GeminiProvider $geminiProvider,
        private readonly NvidiaProvider $nvidiaProvider,
    ) {
    }

    public function generate(string $prompt): string
    {
        return $this->generateWithUsage($prompt)['text'];
    }

    public function generateWithUsage(string $prompt): array
    {
        $providers = $this->orderedProviders();
        $lastResult = null;

        foreach ($providers as $index => $provider) {
            $result = $provider->generateWithUsage($prompt);
            $lastResult = $result;

            if (($result['completed'] ?? false) && ! $this->isFailoverError($result['error'] ?? null)) {
                return $result;
            }

            if ($index < count($providers) - 1) {
                Log::info('ModelRouter failing over after non-streaming error', [
                    'failed_model' => $result['model'] ?? 'unknown',
                    'error' => $result['error'] ?? 'unknown',
                ]);
            }
        }

        return $lastResult ?? $this->geminiProvider->generateWithUsage($prompt);
    }

    public function stream(string $prompt, callable $onChunk, ?callable $onModel = null): array
    {
        return $this->streamContents([[
            'role' => 'user',
            'parts' => [['text' => $prompt]],
        ]], $onChunk, $onModel, [
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => (int) config('services.gemini.max_output_tokens', 350),
            ],
            'timeout' => 60,
        ]);
    }

    public function generateContents(array $contents, array $options = []): array
    {
        $providers = $this->orderedProviders($options);
        $lastResult = null;

        foreach ($providers as $index => $provider) {
            $result = $provider->generateContents($contents, $options);
            $lastResult = $result;

            if (! $this->isFailoverError($result['error'] ?? null)) {
                return $result;
            }

            if ($index < count($providers) - 1) {
                Log::info('ModelRouter failing over generateContents', [
                    'failed_model' => $result['model'] ?? 'unknown',
                    'error' => $result['error'] ?? 'unknown',
                ]);
            }
        }

        return $lastResult ?? $this->geminiProvider->generateContents($contents, $options);
    }

    public function streamContents(array $contents, callable $onChunk, ?callable $onModel = null, array $options = []): array
    {
        $providers = $this->orderedProviders($options);
        $lastResult = null;

        foreach ($providers as $index => $provider) {
            $chunkEmitted = false;
            $wrappedOnChunk = static function (string $chunk) use ($onChunk, &$chunkEmitted): void {
                if ($chunk !== '') {
                    $chunkEmitted = true;
                }
                $onChunk($chunk);
            };

            $result = $provider->streamContents($contents, $wrappedOnChunk, $onModel, $options);
            $lastResult = $result;

            // Mid-stream recovery rule: never splice a second provider onto an already-started stream.
            if ($chunkEmitted || ! $this->isFailoverError($result['error'] ?? null)) {
                return $result;
            }

            if ($index < count($providers) - 1) {
                Log::info('ModelRouter failing over streamContents before first chunk', [
                    'failed_model' => $result['model'] ?? 'unknown',
                    'error' => $result['error'] ?? 'unknown',
                ]);
            }
        }

        return $lastResult ?? $this->geminiProvider->streamContents($contents, $onChunk, $onModel, $options);
    }

    /**
     * @return array<int, AiProviderInterface>
     */
    protected function orderedProviders(array $options = []): array
    {
        $pinnedProvider = $options['provider'] ?? null;
        if ($pinnedProvider === 'nvidia') {
            return [$this->nvidiaProvider];
        }
        if ($pinnedProvider === 'gemini') {
            return [$this->geminiProvider];
        }

        $pinnedModel = (string) ($options['pinnedModel'] ?? '');
        if ($pinnedModel !== '' && str_starts_with($pinnedModel, 'nvidia/')) {
            return [$this->nvidiaProvider];
        }
        if ($pinnedModel !== '' && str_starts_with($pinnedModel, 'gemini-')) {
            return [$this->geminiProvider];
        }

        $primary = (string) config('ai.routing.primary_provider', 'gemini');
        $fallback = (string) config('ai.routing.fallback_provider', 'nvidia');

        $map = [
            'gemini' => $this->geminiProvider,
            'nvidia' => $this->nvidiaProvider,
        ];

        $ordered = [];
        if (isset($map[$primary])) {
            $ordered[] = $map[$primary];
        }
        if (isset($map[$fallback]) && $fallback !== $primary) {
            $ordered[] = $map[$fallback];
        }

        return $ordered !== [] ? $ordered : [$this->geminiProvider, $this->nvidiaProvider];
    }

    protected function isFailoverError(?string $error): bool
    {
        return in_array($error, [
            'provider_unavailable',
            'rate_limited',
            'provider_rate_limited',
            'provider_unconfigured',
            'generation_incomplete',
        ], true);
    }
}
