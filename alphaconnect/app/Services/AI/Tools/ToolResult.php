<?php

namespace App\Services\AI\Tools;

final class ToolResult
{
    public const STATUS_OK = 'ok';

    public const STATUS_EMPTY = 'empty';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_UNSUPPORTED = 'unsupported';

    public const STATUS_DENIED = 'denied';

    public const STATUS_INVALID_ARGS = 'invalid_args';

    public const STATUS_UNAVAILABLE = 'unavailable';

    public const STATUS_DISABLED = 'disabled';

    public const STATUS_NEEDS_SITE = 'needs_site';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_ERROR = 'error';

    public function __construct(
        public readonly string $status,
        public readonly string $summary,
        public readonly array $data = [],
        public readonly string $source = 'database',
        public readonly ?string $asOf = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly ?int $rowsReturned = null,
        public readonly bool $truncated = false,
    ) {
    }

    public static function ok(
        string $summary,
        array $data = [],
        string $source = 'database',
        ?string $asOf = null,
        ?int $rowsReturned = null,
        bool $truncated = false
    ): self {
        return new self(
            status: self::STATUS_OK,
            summary: $summary,
            data: $data,
            source: $source,
            asOf: $asOf,
            rowsReturned: $rowsReturned,
            truncated: $truncated,
        );
    }

    public static function empty(string $summary, array $data = [], string $source = 'database', ?string $asOf = null): self
    {
        return new self(
            status: self::STATUS_EMPTY,
            summary: $summary,
            data: $data,
            source: $source,
            asOf: $asOf,
            rowsReturned: 0,
        );
    }

    public static function notFound(string $summary, string $source = 'database'): self
    {
        return new self(
            status: self::STATUS_NOT_FOUND,
            summary: $summary,
            source: $source,
            errorCode: 'not_found',
            errorMessage: $summary,
        );
    }

    public static function unsupported(string $summary, string $source = 'database'): self
    {
        return new self(
            status: self::STATUS_UNSUPPORTED,
            summary: $summary,
            source: $source,
            errorCode: 'unsupported',
            errorMessage: $summary,
        );
    }

    public static function unavailable(string $summary, string $errorCode = 'unavailable', string $source = 'external'): self
    {
        return new self(
            status: self::STATUS_UNAVAILABLE,
            summary: $summary,
            source: $source,
            errorCode: $errorCode,
            errorMessage: $summary,
        );
    }

    public static function disabled(string $summary, string $source = 'config'): self
    {
        return new self(
            status: self::STATUS_DISABLED,
            summary: $summary,
            source: $source,
            errorCode: 'disabled',
            errorMessage: $summary,
        );
    }

    public static function failure(
        string $status,
        string $summary,
        string $errorCode,
        ?string $errorMessage = null,
        array $data = []
    ): self {
        return new self(
            status: $status,
            summary: $summary,
            data: $data,
            source: 'tool_runner',
            errorCode: $errorCode,
            errorMessage: $errorMessage ?? $summary,
        );
    }

    public function auditStatus(): string
    {
        return match ($this->status) {
            self::STATUS_OK, self::STATUS_EMPTY, self::STATUS_NEEDS_SITE => 'succeeded',
            self::STATUS_NOT_FOUND => 'not_found',
            self::STATUS_UNSUPPORTED => 'unsupported',
            self::STATUS_DENIED => 'denied',
            self::STATUS_INVALID_ARGS => 'invalid_args',
            self::STATUS_UNAVAILABLE, self::STATUS_DISABLED => 'unavailable',
            self::STATUS_SKIPPED => 'skipped',
            default => 'failed',
        };
    }

    public function toArray(): array
    {
        $payload = [
            'status' => $this->status,
            'summary' => $this->summary,
            'source' => $this->source,
            'as_of' => $this->asOf ?? now()->toIso8601String(),
        ];

        if ($this->data !== []) {
            $payload['data'] = $this->data;
        }
        if ($this->rowsReturned !== null) {
            $payload['rows_returned'] = $this->rowsReturned;
        }
        if ($this->truncated) {
            $payload['truncated'] = true;
        }
        if ($this->errorCode !== null) {
            $payload['error_code'] = $this->errorCode;
        }

        return $payload;
    }
}

