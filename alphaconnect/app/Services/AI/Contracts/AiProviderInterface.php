<?php

namespace App\Services\AI\Contracts;

interface AiProviderInterface
{
    public function generate(string $prompt): string;

    public function generateWithUsage(string $prompt): array;

    public function stream(string $prompt, callable $onChunk, ?callable $onModel = null): array;

    public function generateContents(array $contents, array $options = []): array;

    public function streamContents(array $contents, callable $onChunk, ?callable $onModel = null, array $options = []): array;
}
