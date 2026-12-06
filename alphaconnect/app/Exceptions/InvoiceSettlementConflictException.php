<?php

namespace App\Exceptions;

use RuntimeException;

class InvoiceSettlementConflictException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly array $payload = [],
        public readonly int $httpStatus = 409
    ) {
        parent::__construct($message);
    }
}

