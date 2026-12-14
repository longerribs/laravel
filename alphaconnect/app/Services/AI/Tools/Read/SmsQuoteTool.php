<?php

namespace App\Services\AI\Tools\Read;

use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class SmsQuoteTool implements ReadTool
{
    public function __construct(
        private readonly SmsPricingService $pricingService,
        private readonly SmsWalletService $walletService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'sms_quote',
            description: 'Estimate the SMS units a message would cost for one or more recipients. Does not send.',
            label: 'Estimating SMS units...',
            parameters: [
                'properties' => [
                    'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 480, 'description' => 'Draft SMS text.'],
                    'recipient_count' => ['type' => 'integer', 'min' => 1, 'max' => 10000, 'default' => 1, 'description' => 'Number of recipients.'],
                ],
                'required' => ['message'],
            ],
            phase: 'b',
            maxRows: 1,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $message = trim((string) ($args['message'] ?? ''));
        if ($message === '') {
            return ToolResult::failure(ToolResult::STATUS_INVALID_ARGS, 'SMS message cannot be empty.', 'invalid_args');
        }

        $recipientCount = (int) ($args['recipient_count'] ?? 1);
        $cost = $this->pricingService->calculateSmsCost((int) $ctx->tenant->id, $message);
        $perRecipientUnits = (int) ($cost['units_required'] ?? $this->pricingService->calculateSegments($message));
        $totalUnitsRequired = $perRecipientUnits * $recipientCount;

        $wallet = $this->walletService->getBalance((int) $ctx->tenant->id);
        $availableUnits = (float) ($wallet['available_units'] ?? 0);

        return ToolResult::ok(
            "Estimated {$totalUnitsRequired} SMS unit(s) for {$recipientCount} recipient(s) ({$perRecipientUnits} unit(s) each, {$cost['raw_segments']} segment(s)).",
            [
                'char_count' => (int) ($cost['char_count'] ?? mb_strlen($message)),
                'raw_segments' => (int) ($cost['raw_segments'] ?? 0),
                'per_recipient_units' => $perRecipientUnits,
                'recipient_count' => $recipientCount,
                'total_units_required' => $totalUnitsRequired,
                'available_units' => $availableUnits,
                'can_afford' => $availableUnits >= $totalUnitsRequired,
                'unit_currency' => 'units',
            ],
            'sms_pricing',
            $ctx->now->toIso8601String()
        );
    }
}

