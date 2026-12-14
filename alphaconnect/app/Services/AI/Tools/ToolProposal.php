<?php

namespace App\Services\AI\Tools;

final readonly class ToolProposal
{
    public function __construct(
        public string $summary,
        public array $proposedPayload,
        public array $preview,
        public int $ttlMinutes = 10,
    ) {}
}

