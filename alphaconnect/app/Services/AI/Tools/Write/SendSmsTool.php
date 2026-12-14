<?php

namespace App\Services\AI\Tools\Write;

use App\Jobs\SendSmsJob;
use App\Models\Customer;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\Support\PayloadShaper;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class SendSmsTool implements WriteTool
{
    public function __construct(
        private readonly SmsPricingService $pricing,
        private readonly SmsWalletService $wallet,
        private readonly PayloadShaper $shaper,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'send_sms',
            description: 'Propose sending a single SMS to a tenant customer (requires confirmation; queued).',
            label: 'Preparing SMS...',
            parameters: [
                'properties' => [
                    'customer_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Customer ID.'],
                    'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 480, 'description' => 'SMS body.'],
                ],
                'required' => ['customer_id', 'message'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R3',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $customer = Customer::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['customer_id'])->first();
        if (! $customer || empty($customer->phone)) {
            return ToolResult::notFound('Customer or phone number not found in this workspace.');
        }

        $message = trim((string) $args['message']);
        $cost = $this->pricing->calculateSmsCost((int) $ctx->tenant->id, $message);
        $units = (int) ($cost['units_required'] ?? 1);
        $balance = $this->wallet->getBalance((int) $ctx->tenant->id);
        $available = (float) ($balance['available_units'] ?? 0);

        return new ToolProposal(
            summary: "Send SMS ({$units} unit(s)) to {$customer->name} (".$this->shaper->redactPhone($customer->phone).').',
            proposedPayload: ['customer_id' => $customer->id, 'message' => $message],
            preview: [
                'recipient' => $customer->name,
                'masked_phone' => $this->shaper->redactPhone($customer->phone),
                'segments' => (int) ($cost['raw_segments'] ?? 1),
                'units_required' => $units,
                'available_units' => $available,
                'can_afford' => $available >= $units,
            ],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $customer = Customer::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['customer_id'])->first();
        if (! $customer || empty($customer->phone)) {
            return ToolResult::notFound('Customer or phone number not found in this workspace.');
        }

        SendSmsJob::dispatch((int) $ctx->tenant->id, (string) $customer->phone, (string) $proposedPayload['message']);

        return ToolResult::ok(
            "Queued SMS to {$customer->name}.",
            ['status' => 'queued', 'customer_id' => $customer->id],
            'sms_queue',
            now()->toIso8601String(),
            1
        );
    }
}

