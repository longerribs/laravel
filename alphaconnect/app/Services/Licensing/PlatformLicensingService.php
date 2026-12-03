<?php

namespace App\Services\Licensing;

use App\Models\AiTenantMonthlyUsage;
use App\Models\PlatformInvoice;
use App\Models\PlatformInvoiceItem;
use App\Models\PlatformLicensePayment;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Services\Payments\DarajaClient;
use App\Services\Sms\TalkSasaSmsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PlatformLicensingService
{
    public function __construct(
        protected FxRateService $fxRateService,
        protected TalkSasaSmsService $smsService,
        protected DarajaClient $darajaClient
    ) {}

    /**
     * Retrieve or initialize the tenant's license record with a 14-day trial.
     */
    public function getOrInitLicense(Tenant $tenant): TenantLicense
    {
        $license = $tenant->license;

        if (! $license) {
            $trialDays = config('licensing.trial_days', 14);
            $now = now();
            $trialEnd = (clone $now)->addDays($trialDays);

            $license = TenantLicense::create([
                'tenant_id' => $tenant->id,
                'status' => 'trial',
                'trial_starts_at' => $now,
                'trial_ends_at' => $trialEnd,
                'current_period_starts_at' => $now,
                'current_period_ends_at' => $trialEnd,
                'auto_renew' => true,
            ]);
        }

        // Check if trial or active period has passed and mark as expired if no pending renewal
        $this->evaluateLicenseState($license);

        return $license;
    }

    /**
     * Synchronize license state based on timestamps and invoices.
     */
    public function evaluateLicenseState(TenantLicense $license): void
    {
        if ($license->status === 'cancelled') {
            return;
        }

        $now = now();

        if ($license->status === 'trial') {
            if ($license->trial_ends_at && $license->trial_ends_at->isPast()) {
                // Check if any complete invoice exists
                $hasPaidInvoice = PlatformInvoice::where('tenant_id', $license->tenant_id)
                    ->where('status', 'complete')
                    ->where('billing_cycle_end', '>', $now)
                    ->exists();

                if ($hasPaidInvoice) {
                    $license->update(['status' => 'active']);
                } else {
                    $license->update(['status' => 'expired']);
                }
            }
        } elseif ($license->status === 'active') {
            if ($license->current_period_ends_at && $license->current_period_ends_at->isPast()) {
                $license->update(['status' => 'expired']);
            }
        }
    }

    /**
     * Generate a platform license invoice for a tenant 5 days before expiry:
     * - For Free Trial: Generated 5 days before trial_ends_at. Cycle starts on trial_ends_at. Due date = trial_ends_at.
     * - For Active Commercial Cycle: Generated 5 days before current_period_ends_at. Cycle starts on current_period_ends_at. Due date = current_period_ends_at.
     */
    public function generateUpcomingInvoice(Tenant $tenant): ?PlatformInvoice
    {
        $baseUsd = (float) config('licensing.base_price_usd', 4.00);
        $fxData = $this->fxRateService->getUsdToKesRate();
        $exchangeRate = (float) $fxData['rate'];
        $licenseAmountKes = round($baseUsd * $exchangeRate, 2);

        $invoice = DB::transaction(function () use ($tenant, $baseUsd, $exchangeRate, $fxData, $licenseAmountKes) {
            $lockedTenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $license = $this->getOrInitLicense($lockedTenant);

            $isTrial = $license->status === 'trial' || ($license->trial_ends_at && $license->trial_ends_at->isFuture());
            $expiryAnchor = $isTrial
                ? ($license->trial_ends_at ?? now()->addDays(config('licensing.trial_days', 14)))
                : ($license->current_period_ends_at ?? now());

            $existingInvoice = PlatformInvoice::query()
                ->where('tenant_id', $lockedTenant->id)
                ->where('status', 'pending')
                ->where('billing_cycle_end', '>=', (clone $expiryAnchor)->addDays(15)->toDateString())
                ->first();

            if ($existingInvoice) {
                return $existingInvoice;
            }

            $cycleStart = (clone $expiryAnchor)->toDateString();
            $cycleDays = config('licensing.billing_cycle_days', 30);
            $cycleEnd = (clone $expiryAnchor)->addDays($cycleDays)->toDateString();
            $dueDate = (clone $expiryAnchor)->toDateString();
            $invoiceNumber = 'ALN-INV-'.date('Ym').'-'.str_pad($lockedTenant->id, 3, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(4));
            $description = $isTrial
                ? "AlphaConnect Platform License (First 30 Days post-trial: {$cycleStart} to {$cycleEnd})"
                : "AlphaConnect Platform License (30 Days: {$cycleStart} to {$cycleEnd})";

            $invoice = PlatformInvoice::create([
                'tenant_id' => $lockedTenant->id,
                'invoice_number' => $invoiceNumber,
                'billing_cycle_start' => $cycleStart,
                'billing_cycle_end' => $cycleEnd,
                'invoice_date' => now()->toDateString(),
                'due_date' => $dueDate,
                'base_amount_usd' => $baseUsd,
                'exchange_rate' => $exchangeRate,
                'fx_provider' => $fxData['provider'] ?? 'ExchangeRate-API',
                'fx_timestamp' => $fxData['timestamp'] ?? now(),
                'total_amount_kes' => $licenseAmountKes,
                'status' => 'pending',
                'notes' => 'AlphaConnect SaaS Platform 30-Day License Renewal',
            ]);

            // Item 1: Base License Fee
            PlatformInvoiceItem::create([
                'platform_invoice_id' => $invoice->id,
                'service_type' => 'license',
                'description' => $description,
                'currency' => 'USD',
                'base_amount' => $baseUsd,
                'exchange_rate' => $exchangeRate,
                'amount_kes' => $licenseAmountKes,
            ]);

            // Configured Additional Services (Default KES 0.00)
            $additionalServices = config('licensing.services', []);
            foreach ($additionalServices as $type => $srv) {
                if ($type === 'elara_ai') {
                    continue; // Handled dynamically below to reflect live usage or free tier
                }

                PlatformInvoiceItem::create([
                    'platform_invoice_id' => $invoice->id,
                    'service_type' => $type,
                    'description' => $srv['name'] ?? ucfirst($type),
                    'currency' => 'KES',
                    'base_amount' => (float) ($srv['amount_kes'] ?? 0.00),
                    'exchange_rate' => 1.0000,
                    'amount_kes' => (float) ($srv['amount_kes'] ?? 0.00),
                ]);
            }

            // Append Unbilled ELARA AI Metered Usage or Free Tier Line Item
            $this->attachAiLineItem($invoice, $lockedTenant, $exchangeRate);

            return $invoice;
        }, attempts: 3);

        if ($invoice->wasRecentlyCreated) {
            $this->sendInvoiceSms($tenant, $invoice);
        }

        return $invoice;
    }

    /**
     * Attach ELARA AI line item to an invoice (either metered overage or free tier KES 0.00).
     */
    public function attachAiLineItem(PlatformInvoice $invoice, Tenant $tenant, ?float $exchangeRate = null): void
    {
        DB::transaction(function () use ($invoice, $tenant, $exchangeRate): void {
            $lockedTenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if ($invoice->items()->where('service_type', 'elara_ai')->exists()) {
                return;
            }

            $resolvedExchangeRate = $exchangeRate ?: (float) ($invoice->exchange_rate ?: 1.0000);
            $meteredUsages = AiTenantMonthlyUsage::query()
                ->where('tenant_id', $lockedTenant->id)
                ->where('total_cost_kes', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $totalAiKes = 0.00;
            $totalAiUsd = 0.00;

            foreach ($meteredUsages as $meteredUsage) {
                $hasAmbiguousLegacyItems = PlatformInvoiceItem::query()
                    ->where('service_type', 'elara_ai')
                    ->whereNull('ai_tenant_monthly_usage_id')
                    ->where('platform_invoice_id', '!=', $invoice->id)
                    ->whereNull('metadata->month_key')
                    ->whereHas('platformInvoice', function ($query) use ($lockedTenant): void {
                        $query->where('tenant_id', $lockedTenant->id);
                    })
                    ->exists();

                if ($hasAmbiguousLegacyItems) {
                    Log::warning('Skipped ELARA AI allocation due to legacy invoice items without month metadata', [
                        'tenant_id' => $lockedTenant->id,
                        'usage_id' => $meteredUsage->id,
                        'month_key' => $meteredUsage->month_key,
                        'invoice_id' => $invoice->id,
                    ]);

                    continue;
                }

                $priorItems = PlatformInvoiceItem::query()
                    ->where('service_type', 'elara_ai')
                    ->where('platform_invoice_id', '!=', $invoice->id)
                    ->where(function ($query) use ($meteredUsage, $lockedTenant): void {
                        $query->where('ai_tenant_monthly_usage_id', $meteredUsage->id);

                        $query->orWhere(function ($legacyQuery) use ($meteredUsage, $lockedTenant): void {
                            $legacyQuery->whereNull('ai_tenant_monthly_usage_id')
                                ->where('metadata->month_key', $meteredUsage->month_key)
                                ->whereHas('platformInvoice', function ($invoiceQuery) use ($lockedTenant): void {
                                    $invoiceQuery->where('tenant_id', $lockedTenant->id);
                                });
                        });
                    })
                    ->orderBy('id')
                    ->get();
                $previousItem = $priorItems->last();
                $previousMetadata = $previousItem?->metadata ?? [];
                $priorKes = round((float) $priorItems->sum('amount_kes'), 2);
                $allocatedKes = max(0, round((float) $meteredUsage->total_cost_kes - $priorKes, 2));

                if ($allocatedKes <= 0) {
                    $meteredUsage->update(['is_invoiced' => true]);

                    continue;
                }

                $previousCostUsd = array_key_exists('cumulative_cost_usd', $previousMetadata)
                    ? (float) $previousMetadata['cumulative_cost_usd']
                    : (float) ($previousItem?->base_amount ?? 0);
                $allocatedUsd = max(0, round((float) $meteredUsage->total_cost_usd - $previousCostUsd, 6));
                $allocatedPromptTokens = max(0, (int) $meteredUsage->prompt_tokens - (int) ($previousMetadata['prompt_tokens'] ?? 0));
                $allocatedCompletionTokens = max(0, (int) $meteredUsage->completion_tokens - (int) ($previousMetadata['completion_tokens'] ?? 0));
                $allocatedTotalTokens = max(0, (int) $meteredUsage->total_tokens - (int) ($previousMetadata['total_tokens'] ?? 0));
                $allocatedQueries = max(0, (int) $meteredUsage->metered_queries_count - (int) ($previousMetadata['queries_count'] ?? 0));
                $multiplier = (float) ($lockedTenant->ai_pricing_multiplier ?? 1.0000);

                PlatformInvoiceItem::create([
                    'platform_invoice_id' => $invoice->id,
                    'service_type' => 'elara_ai',
                    'description' => "ELARA AI Metered Usage (+{$allocatedTotalTokens} tokens across {$allocatedQueries} new queries; {$meteredUsage->total_tokens} cumulative tokens for {$meteredUsage->month_key})",
                    'currency' => 'KES',
                    'base_amount' => $allocatedUsd,
                    'exchange_rate' => $resolvedExchangeRate,
                    'amount_kes' => $allocatedKes,
                    'metadata' => [
                        'prompt_tokens' => (int) $meteredUsage->prompt_tokens,
                        'completion_tokens' => (int) $meteredUsage->completion_tokens,
                        'total_tokens' => (int) $meteredUsage->total_tokens,
                        'queries_count' => (int) $meteredUsage->metered_queries_count,
                        'month_key' => $meteredUsage->month_key,
                        'multiplier' => $multiplier,
                        'allocated_prompt_tokens' => $allocatedPromptTokens,
                        'allocated_completion_tokens' => $allocatedCompletionTokens,
                        'allocated_total_tokens' => $allocatedTotalTokens,
                        'allocated_queries_count' => $allocatedQueries,
                        'cumulative_prompt_tokens' => (int) $meteredUsage->prompt_tokens,
                        'cumulative_completion_tokens' => (int) $meteredUsage->completion_tokens,
                        'cumulative_total_tokens' => (int) $meteredUsage->total_tokens,
                        'cumulative_queries_count' => (int) $meteredUsage->metered_queries_count,
                        'cumulative_cost_usd' => (float) $meteredUsage->total_cost_usd,
                        'allocated_cost_usd' => $allocatedUsd,
                        'allocated_cost_kes' => $allocatedKes,
                    ],
                    'ai_tenant_monthly_usage_id' => $meteredUsage->id,
                ]);

                $totalAiKes += $allocatedKes;
                $totalAiUsd += $allocatedUsd;
                $usageUpdates = [
                    'is_invoiced' => true,
                ];
                if ($meteredUsage->platform_invoice_id === null) {
                    // This singular field remains a first-allocation compatibility pointer; invoice items are authoritative.
                    $usageUpdates['platform_invoice_id'] = $invoice->id;
                    $usageUpdates['invoiced_at'] = now();
                }
                $meteredUsage->update($usageUpdates);
            }

            if ($totalAiKes > 0) {
                $invoice->ai_metered_amount_kes = round((float) $invoice->ai_metered_amount_kes + $totalAiKes, 2);
                $invoice->total_amount_kes = round((float) $invoice->total_amount_kes + $totalAiKes, 2);
                $invoice->base_amount_usd = round((float) $invoice->base_amount_usd + $totalAiUsd, 2);
                $invoice->save();

                return;
            }

            if ($meteredUsages->isNotEmpty()) {
                $freeCredits = (int) ($lockedTenant->ai_free_tier_credits ?? config('ai.pricing.default_free_tier_credits', 20));
                $usage = AiTenantMonthlyUsage::query()
                    ->where('tenant_id', $lockedTenant->id)
                    ->where('month_key', now()->format('Y-m'))
                    ->first();
                $usedCredits = (int) ($usage?->free_credits_used ?? 0);
                $monthKey = $meteredUsages->last()->month_key;

                PlatformInvoiceItem::create([
                    'platform_invoice_id' => $invoice->id,
                    'service_type' => 'elara_ai',
                    'description' => "ELARA AI Metered Usage (No new metered usage for {$monthKey})",
                    'currency' => 'KES',
                    'base_amount' => 0.00,
                    'exchange_rate' => 1.0000,
                    'amount_kes' => 0.00,
                    'metadata' => [
                        'is_free_tier' => false,
                        'no_new_metered_usage' => true,
                        'free_credits_total' => $freeCredits,
                        'free_credits_used' => $usedCredits,
                        'month_key' => $monthKey,
                        'multiplier' => (float) ($lockedTenant->ai_pricing_multiplier ?? 1.0000),
                    ],
                ]);

                return;
            }

            $freeCredits = (int) ($lockedTenant->ai_free_tier_credits ?? config('ai.pricing.default_free_tier_credits', 20));
            $usage = AiTenantMonthlyUsage::query()
                ->where('tenant_id', $lockedTenant->id)
                ->where('month_key', now()->format('Y-m'))
                ->first();
            $usedCredits = (int) ($usage?->free_credits_used ?? 0);

            PlatformInvoiceItem::create([
                'platform_invoice_id' => $invoice->id,
                'service_type' => 'elara_ai',
                'description' => "ELARA AI Copilot (Free Tier: {$usedCredits}/{$freeCredits} Credits Used)",
                'currency' => 'KES',
                'base_amount' => 0.00,
                'exchange_rate' => 1.0000,
                'amount_kes' => 0.00,
                'metadata' => [
                    'is_free_tier' => true,
                    'free_credits_total' => $freeCredits,
                    'free_credits_used' => $usedCredits,
                    'month_key' => now()->format('Y-m'),
                    'multiplier' => (float) ($lockedTenant->ai_pricing_multiplier ?? 1.0000),
                ],
            ]);
        }, attempts: 3);
    }

    /**
     * Dispatch automated SMS for platform invoice.
     */
    public function sendInvoiceSms(Tenant $tenant, PlatformInvoice $invoice): bool
    {
        $phone = $tenant->phone ?? config('licensing.company.phone');
        if (empty($phone) || $invoice->sms_notified_at !== null) {
            return false;
        }

        $formattedDueDate = Carbon::parse($invoice->due_date)->format('M d, Y');
        $formattedAmount = number_format((float) $invoice->total_amount_kes, 2);

        $message = "Hello {$tenant->name}, your AlphaConnect Platform License expires on {$formattedDueDate}. Invoice #{$invoice->invoice_number} of KES {$formattedAmount} is due. Please pay via your billing portal or M-Pesa to avoid service interruption.";
        $senderId = $tenant->smsSetting?->default_sender_id
            ?: config('services.talksasa.sender_id', 'TALKSASA');

        try {
            $result = $this->smsService->sendSms($phone, $message, $senderId);
            if (empty($result['success'])) {
                Log::channel('sms')->warning(
                    "[Platform Licensing] Invoice SMS provider rejected invoice [{$invoice->invoice_number}]: ".($result['message'] ?? 'unknown provider failure')
                );

                return false;
            }

            $invoice->update(['sms_notified_at' => now()]);
            Log::channel('sms')->info("[Platform Licensing] Invoice SMS sent to tenant [{$tenant->name}] at [{$phone}].");

            return true;
        } catch (\Throwable $e) {
            Log::channel('sms')->error("[Platform Licensing] Failed to send Invoice SMS to [{$phone}]: ".$e->getMessage());

            return false;
        }
    }

    /**
     * Initiate M-Pesa STK Push for a platform license invoice.
     * Returns the created pending PlatformLicensePayment record + STK result.
     */
    public function initiateMpesaPayment(PlatformInvoice $invoice, string $phone): array
    {
        $tenant = $invoice->tenant;
        $normalizedPhone = DarajaClient::normalizePhone($phone);
        $amount = (float) $invoice->total_amount_kes;
        $accountRef = substr('LIC-'.$invoice->invoice_number, 0, 12);
        $description = substr('AlphaConnect License '.$invoice->invoice_number, 0, 32);

        // Create pending payment record before STK push
        $transRef = 'LIC-STK-'.strtoupper(Str::random(8));
        $payment = PlatformLicensePayment::create([
            'tenant_id' => $tenant->id,
            'platform_invoice_id' => $invoice->id,
            'amount_kes' => $amount,
            'payment_method' => 'mpesa',
            'transaction_ref' => $transRef,
            'phone_number' => $normalizedPhone,
            'status' => 'pending',
        ]);

        // Use the explicitly configured callback URL (from MPESA_CALLBACK_URL env) so it always
        // matches the registered ngrok/public tunnel — never use url() which follows APP_URL.
        $callbackUrl = config('services.mpesa.callback_url') ?: url('/payment/callback/mpesa');
        $stkResult = $this->darajaClient->initiateStkPush(
            $normalizedPhone,
            $amount,
            $accountRef,
            $description,
            $callbackUrl
        );

        if ($stkResult['success']) {
            $payment->update([
                'checkout_request_id' => $stkResult['checkout_request_id'],
                'merchant_request_id' => $stkResult['merchant_request_id'],
            ]);

            Log::info("[Platform Licensing] STK Push initiated for invoice [{$invoice->invoice_number}]. CheckoutID=[{$stkResult['checkout_request_id']}]");

            return [
                'success' => true,
                'payment_id' => $payment->id,
                'checkout_request_id' => $stkResult['checkout_request_id'],
                'message' => $stkResult['customer_message'] ?? 'Please check your phone and enter your M-Pesa PIN.',
            ];
        }

        // Mark payment as failed if STK push was rejected
        $payment->update([
            'status' => 'failed',
            'provider_result_desc' => $stkResult['message'] ?? 'STK Push initiation failed',
        ]);

        Log::error("[Platform Licensing] STK Push failed for invoice [{$invoice->invoice_number}]: ".json_encode($stkResult));

        return [
            'success' => false,
            'message' => $stkResult['message'] ?? 'Failed to initiate M-Pesa payment. Please try again.',
        ];
    }

    /**
     * Process M-Pesa callback for a platform license payment.
     * Called by CallbackController when checkout_request_id matches a PlatformLicensePayment.
     */
    public function handleMpesaCallback(array $stkCallback): bool
    {
        $checkoutRequestId = $stkCallback['CheckoutRequestID'] ?? null;
        $merchantRequestId = $stkCallback['MerchantRequestID'] ?? null;
        $resultCode = isset($stkCallback['ResultCode']) ? (int) $stkCallback['ResultCode'] : -999;
        $resultDesc = $stkCallback['ResultDesc'] ?? 'Unknown';

        if (empty($checkoutRequestId)) {
            return false;
        }

        // Capture SMS data before entering the transaction
        $smsData = null;

        $committed = DB::transaction(function () use ($stkCallback, $checkoutRequestId, $merchantRequestId, $resultCode, $resultDesc, &$smsData) {
            $payment = PlatformLicensePayment::where('checkout_request_id', $checkoutRequestId)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                return false;
            }

            // Idempotent — already finalised
            if (! in_array($payment->status, ['pending'])) {
                Log::info("[Platform Licensing] Callback: payment [{$payment->id}] already in state [{$payment->status}]");

                return true;
            }

            $payment->merchant_request_id = $merchantRequestId ?: $payment->merchant_request_id;
            $payment->provider_result_code = $resultCode;
            $payment->provider_result_desc = $resultDesc;
            $payment->callback_payload = $stkCallback;

            if ($resultCode === 0) {
                // Extract metadata
                $metadata = [];
                foreach ($stkCallback['CallbackMetadata']['Item'] ?? [] as $item) {
                    if (isset($item['Name'])) {
                        $metadata[$item['Name']] = $item['Value'] ?? null;
                    }
                }

                $receipt = trim((string) ($metadata['MpesaReceiptNumber'] ?? ''));
                $amountPaid = isset($metadata['Amount']) ? (float) $metadata['Amount'] : null;
                $transTime = isset($metadata['TransactionDate'])
                    ? Carbon::createFromFormat('YmdHis', (string) $metadata['TransactionDate'])
                    : Carbon::now();

                if (empty($receipt) || $amountPaid === null) {
                    $payment->status = 'failed';
                    $payment->provider_result_desc = 'Missing receipt or amount in callback';
                    $payment->save();

                    return true;
                }

                $invoice = $payment->invoice;
                $requestedAmount = (int) round((float) $payment->amount_kes);
                $invoiceAmount = $invoice ? (int) round((float) $invoice->total_amount_kes) : null;
                $callbackAmount = (int) round($amountPaid);
                if (! $invoice
                    || $invoice->status !== 'pending'
                    || $requestedAmount !== $invoiceAmount
                    || $callbackAmount !== $requestedAmount) {
                    $payment->status = 'failed';
                    $payment->provider_result_desc = sprintf(
                        'M-Pesa amount mismatch or invoice unavailable (callback=%d, requested=%d, invoice=%s)',
                        $callbackAmount,
                        $requestedAmount,
                        $invoiceAmount === null ? 'missing' : (string) $invoiceAmount,
                    );
                    $payment->save();
                    Log::warning('Platform invoice payment rejected after amount reconciliation', [
                        'tenant_id' => $payment->tenant_id,
                        'invoice_id' => $invoice?->id,
                        'payment_id' => $payment->id,
                        'callback_amount_kes' => $callbackAmount,
                        'requested_amount_kes' => $requestedAmount,
                        'invoice_amount_kes' => $invoiceAmount,
                    ]);

                    return true;
                }

                $payment->mpesa_receipt_number = $receipt;
                $payment->status = 'completed';
                $payment->paid_at = $transTime;
                $payment->save();

                // Mark invoice as complete and activate license
                $invoice->update([
                    'status' => 'complete',
                    'paid_at' => $transTime,
                ]);

                // Apply Strict Expiry Anchor Rule
                $tenant = $invoice->tenant;
                $license = $this->getOrInitLicense($tenant);
                $this->applyLicenseRenewal($license, $invoice);

                // Collect SMS data to send AFTER the transaction commits
                $smsData = [
                    'tenant' => $tenant,
                    'invoice' => $invoice,
                    'phone' => $payment->phone_number,
                    'receipt' => $receipt,
                ];

                Log::info("[Platform Licensing] License renewed via M-Pesa callback. Invoice=[{$invoice->invoice_number}] Receipt=[{$receipt}]");
            } else {
                $cancelCodes = [1032, 1037];
                $payment->status = in_array($resultCode, $cancelCodes) ? 'cancelled' : 'failed';
                $payment->save();

                Log::info("[Platform Licensing] Callback: license payment [{$payment->id}] provider result [{$resultCode}]: {$resultDesc}");
            }

            return true;
        });

        // Send confirmation SMS outside the transaction so DB locks are already released
        if ($smsData) {
            $this->sendPaymentConfirmationSms(
                $smsData['tenant'],
                $smsData['invoice'],
                $smsData['phone'],
                $smsData['receipt']
            );
        }

        return $committed;
    }

    /**
     * Poll payment status for a given invoice — used by the frontend polling loop.
     */
    public function pollPaymentStatus(PlatformInvoice $invoice): array
    {
        $latestPayment = PlatformLicensePayment::where('platform_invoice_id', $invoice->id)
            ->latest()
            ->first();

        if (! $latestPayment) {
            return ['status' => 'no_payment', 'invoice_status' => $invoice->status];
        }

        return [
            'status' => $latestPayment->status,
            'invoice_status' => $invoice->fresh()->status,
            'mpesa_receipt_number' => $latestPayment->mpesa_receipt_number,
            'checkout_request_id' => $latestPayment->checkout_request_id,
            'provider_result_code' => $latestPayment->provider_result_code,
            'provider_result_desc' => $latestPayment->provider_result_desc,
            'paid_at' => $latestPayment->paid_at?->toISOString(),
        ];
    }

    /**
     * Process license payment and apply the strict expiry anchor renewal rule.
     * Used for demo/cash/direct payments (not STK push callback path).
     */
    public function processLicensePayment(PlatformInvoice $invoice, string $method, array $data = []): PlatformLicensePayment
    {
        $tenant = $invoice->tenant;
        $license = $this->getOrInitLicense($tenant);

        $mpesaReceipt = $data['mpesa_receipt_number'] ?? ('L'.strtoupper(Str::random(9)));
        $transRef = $data['transaction_ref'] ?? ('LIC-'.strtoupper(Str::random(8)));
        $phone = $data['phone_number'] ?? $tenant->phone ?? '254700000000';

        // Atomic DB commit — no HTTP calls inside
        $payment = DB::transaction(function () use ($invoice, $method, $tenant, $license, $mpesaReceipt, $transRef, $phone) {
            // 1. Create Payment record
            $payment = PlatformLicensePayment::create([
                'tenant_id' => $tenant->id,
                'platform_invoice_id' => $invoice->id,
                'amount_kes' => $invoice->total_amount_kes,
                'payment_method' => $method,
                'transaction_ref' => $transRef,
                'mpesa_receipt_number' => $mpesaReceipt,
                'phone_number' => $phone,
                'status' => 'completed',
                'paid_at' => now(),
            ]);

            // 2. Mark Invoice as complete
            $invoice->update([
                'status' => 'complete',
                'paid_at' => now(),
            ]);

            // 3. Apply license renewal
            $this->applyLicenseRenewal($license, $invoice);

            Log::channel('single')->info("[Platform Licensing] Direct payment for tenant [{$tenant->name}] invoice [{$invoice->invoice_number}].");

            return $payment;
        });

        // Send confirmation SMS outside the transaction — DB locks already released
        $this->sendPaymentConfirmationSms(
            $tenant,
            $invoice,
            $phone,
            $payment->mpesa_receipt_number
        );

        return $payment;
    }

    /**
     * Apply the Strict Expiry Anchor Rule: Next Expiry = Previous Expiry + 30 Days.
     */
    protected function applyLicenseRenewal(TenantLicense $license, PlatformInvoice $invoice): void
    {
        $cycleDays = config('licensing.billing_cycle_days', 30);
        $currentAnchor = $license->current_period_ends_at ?? $license->trial_ends_at ?? now();

        // Next Expiry = Current Expiry Anchor + 30 Days (NOT payment date + 30 days)
        $nextExpiry = (clone $currentAnchor)->addDays($cycleDays);

        // If anchor was far in the past, push forward by enough cycles to be in the future
        if ($nextExpiry->isPast()) {
            $diffDays = (int) ceil(abs(now()->diffInDays($currentAnchor, false)));
            $cyclesToAdd = (int) ceil($diffDays / $cycleDays);
            $nextExpiry = (clone $currentAnchor)->addDays($cyclesToAdd * $cycleDays);
        }

        $license->update([
            'status' => 'active',
            'current_period_starts_at' => $currentAnchor,
            'current_period_ends_at' => $nextExpiry,
        ]);

        Log::channel('single')->info("[Platform Licensing] Tenant [{$license->tenant->name}] license renewed until [{$nextExpiry->toDateTimeString()}].");
    }

    /**
     * Send a license payment confirmation SMS to the paying phone number
     * using the TENANT'S OWN TalkSasa API key from sms_api_keys table.
     *
     * This ensures separation of concerns — each ISP's SMS costs run under
     * their own TalkSasa account, not the platform owner's .env credentials.
     */
    public function sendPaymentConfirmationSms(
        Tenant $tenant,
        PlatformInvoice $invoice,
        ?string $payingPhone = null,
        ?string $receiptNumber = null
    ): bool {
        // Resolve the phone: prefer the phone used to pay, fallback to tenant phone
        $phone = $payingPhone ?? $tenant->phone;
        if (empty($phone)) {
            Log::channel('sms')->warning("[Platform Licensing] No phone available for payment confirmation SMS. Tenant=[{$tenant->name}]");

            return false;
        }

        // Universal TalkSasa platform API key from config/env
        $resolvedApiKey = config('services.talksasa.api_key', env('TALKSASA_API_KEY'));

        if (empty($resolvedApiKey)) {
            Log::channel('sms')->warning(
                '[Platform Licensing] No TalkSasa API key found in config/env (TALKSASA_API_KEY). '.
                "Payment confirmation SMS skipped for tenant [{$tenant->name}]."
            );

            return false;
        }

        // Resolve sender ID: tenant setting → platform config → hardcoded safe default
        $senderId = optional($tenant->smsSetting)->default_sender_id
            ?: config('services.talksasa.sender_id')
            ?: 'TALKSASA';

        $normalizedPhone = DarajaClient::normalizePhone($phone);
        $formattedAmount = number_format((float) $invoice->total_amount_kes, 2);
        $newExpiry = $tenant->fresh()->license?->current_period_ends_at
            ? Carbon::parse($tenant->fresh()->license->current_period_ends_at)->format('M d, Y')
            : 'N/A';

        $receiptLine = $receiptNumber ? " M-Pesa Ref: {$receiptNumber}." : '';
        $message = "Dear {$tenant->name}, payment of KES {$formattedAmount} received for AlphaConnect License (Invoice #{$invoice->invoice_number}).{$receiptLine} Your service is now active until {$newExpiry}. Thank you!";

        $talkSasaUrl = config('services.talksasa.url', 'https://bulksms.talksasa.com/api/v3/sms/send');

        try {
            $http = Http::withHeaders([
                'Authorization' => 'Bearer '.trim($resolvedApiKey),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->timeout(10);

            if (app()->environment('local')) {
                $http = $http->withoutVerifying();
            }

            $response = $http->post($talkSasaUrl, [
                'recipient' => $normalizedPhone,
                'sender_id' => $senderId,
                'message' => $message,
                'type' => 'plain',
            ]);

            $body = $response->json() ?? [];
            $isSuccess = $response->successful() && (
                (isset($body['status']) && in_array($body['status'], ['success', true], true)) ||
                (isset($body['success']) && $body['success'] === true)
            );

            if ($isSuccess) {
                Log::channel('sms')->info(
                    "[Platform Licensing] Payment confirmation SMS sent to [{$normalizedPhone}] via platform TalkSasa key. ".
                    "Invoice=[{$invoice->invoice_number}]"
                );

                return true;
            }

            Log::channel('sms')->warning(
                "[Platform Licensing] Payment confirmation SMS provider rejected for [{$normalizedPhone}]: ".json_encode($body)
            );

            return false;

        } catch (\Throwable $e) {
            Log::channel('sms')->error(
                "[Platform Licensing] Payment confirmation SMS exception for [{$normalizedPhone}]: ".$e->getMessage()
            );

            return false;
        }
    }

    /**
     * Daily check for all tenants:
     * - Generates invoices 5 days before expiry
     * - Dispatches SMS alerts
     * - Marks expired licenses
     */
    public function processDailyBillingCycles(): array
    {
        $tenants = Tenant::all();
        $invoicesGenerated = 0;
        $licensesExpired = 0;
        $leadDays = config('licensing.invoice_lead_days', 5);

        foreach ($tenants as $tenant) {
            $license = $this->getOrInitLicense($tenant);
            $expiry = $license->current_period_ends_at ?? $license->trial_ends_at;

            if ($expiry) {
                $daysToExpiry = now()->diffInDays($expiry, false);

                // If within 5 days to expiry and not yet generated
                if ($daysToExpiry <= $leadDays && $license->status !== 'cancelled') {
                    $invoice = $this->generateUpcomingInvoice($tenant);
                    if ($invoice && $invoice->wasRecentlyCreated) {
                        $invoicesGenerated++;
                    }
                }

                // If past expiry and invoice not paid
                if ($expiry->isPast() && $license->status !== 'expired' && $license->status !== 'cancelled') {
                    $license->update(['status' => 'expired']);
                    $licensesExpired++;
                }
            }
        }

        return [
            'invoices_generated' => $invoicesGenerated,
            'licenses_expired' => $licensesExpired,
        ];
    }
}
