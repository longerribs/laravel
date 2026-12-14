<?php

namespace App\Services\AI\Tools\Write;

use App\Jobs\SendSmsJob;
use App\Models\Customer;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;
use App\Services\Hotspot\HotspotAudienceService;

final class NotifyExpiringCustomersTool implements WriteTool
{
    public function __construct(
        private readonly HotspotAudienceService $audienceService,
        private readonly SmsPricingService $pricing,
        private readonly SmsWalletService $wallet,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'notify_expiring_customers',
            description: 'Propose queuing an expiry reminder SMS campaign to customers expiring within N days (requires confirmation; capped).',
            label: 'Preparing expiry SMS campaign...',
            parameters: [
                'properties' => [
                    'window_days' => ['type' => 'integer', 'min' => 1, 'max' => 30, 'default' => 3, 'description' => 'Days ahead (1-30).'],
                    'site_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Optional hotspot site ID.'],
                    'message' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 480, 'description' => 'SMS body.'],
                ],
                'required' => ['message'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R3',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $siteId = isset($args['site_id']) ? (int) $args['site_id'] : null;
        if ($siteId !== null && ! $this->audienceService->siteBelongsToTenant($ctx->tenant, $siteId)) {
            return ToolResult::notFound('Hotspot site not found in this workspace.');
        }

        $windowDays = (int) ($args['window_days'] ?? 3);
        $audience = $this->audienceService->expiring($ctx->tenant, $windowDays, $siteId);
        $customerIds = array_values(array_filter(array_column($audience['customers'], 'id')));

        if ($customerIds === []) {
            return ToolResult::empty("No expiring customers found in the next {$windowDays} day(s).", ['counts' => $audience['counts']], 'audience_db');
        }

        $cap = (int) config('ai.tools.max_sms_recipients', 100);
        if (count($customerIds) > $cap) {
            return ToolResult::failure(ToolResult::STATUS_INVALID_ARGS, "Recipient count (".count($customerIds).") exceeds per-run cap of {$cap}.", 'cap_exceeded');
        }

        $message = trim((string) $args['message']);
        $cost = $this->pricing->calculateSmsCost((int) $ctx->tenant->id, $message);
        $perRecipient = (int) ($cost['units_required'] ?? 1);
        $totalUnits = $perRecipient * count($customerIds);
        $available = (float) ($this->wallet->getBalance((int) $ctx->tenant->id)['available_units'] ?? 0);

        return new ToolProposal(
            summary: 'Queue expiry SMS to '.count($customerIds)." customer(s) ({$totalUnits} total units).",
            proposedPayload: [
                'customer_ids' => $customerIds,
                'window_days' => $windowDays,
                'site_id' => $siteId,
                'message' => $message,
            ],
            preview: [
                'recipient_count' => count($customerIds),
                'per_recipient_units' => $perRecipient,
                'total_units_required' => $totalUnits,
                'available_units' => $available,
                'can_afford' => $available >= $totalUnits,
            ],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $ids = array_map('intval', (array) ($proposedPayload['customer_ids'] ?? []));
        $message = (string) ($proposedPayload['message'] ?? '');

        $customers = Customer::where('tenant_id', $ctx->tenant->id)
            ->whereIn('id', $ids)
            ->whereNotNull('phone')
            ->get(['id', 'phone']);

        $queued = 0;
        foreach ($customers as $customer) {
            SendSmsJob::dispatch((int) $ctx->tenant->id, (string) $customer->phone, $message);
            $queued++;
        }

        return ToolResult::ok(
            "Queued {$queued} expiry SMS job(s).",
            ['status' => 'queued', 'queued_count' => $queued],
            'sms_queue',
            now()->toIso8601String(),
            $queued
        );
    }
}

