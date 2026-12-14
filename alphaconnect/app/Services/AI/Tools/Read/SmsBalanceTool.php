<?php

namespace App\Services\AI\Tools\Read;

use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class SmsBalanceTool implements ReadTool
{
    public function __construct(
        private readonly SmsWalletService $walletService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'sms_balance',
            description: 'Current SMS wallet balance in units.',
            label: 'Checking SMS balance...',
            parameters: [
                'properties' => [],
                'required' => [],
            ],
            phase: 'b',
            maxRows: 1,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $balance = $this->walletService->getBalance((int) $ctx->tenant->id);
        $available = (float) ($balance['available_units'] ?? 0);

        return ToolResult::ok(
            "SMS wallet has {$available} available unit(s).",
            [
                'balance_units' => (float) ($balance['balance_units'] ?? 0),
                'reserved_units' => (float) ($balance['reserved_units'] ?? 0),
                'available_units' => $available,
                'low_balance' => $available < 10.0,
            ],
            'sms_wallet',
            $ctx->now->toIso8601String()
        );
    }
}

