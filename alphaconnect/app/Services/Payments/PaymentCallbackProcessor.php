<?php

namespace App\Services\Payments;

use App\Services\Hotspot\AccessActivationService;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\TransActionKe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentCallbackProcessor
{
    /**
     * Process Safaricom Daraja STK Push Callback payload.
     *
     * Fast path: validate payload structure → lock transaction → verify amounts → commit payment ledger.
     * Slow path (after commit): dispatch ActivateHotspotAccess job for RADIUS provisioning.
     *
     * @param array $payload Decoded callback JSON body
     * @return array ['accepted' => bool, 'message' => string]
     */
    public function process(array $payload, ?string $sourceIp = null): array
    {
        // --- Structural validation at the boundary ---
        if (! isset($payload['Body']['stkCallback'])) {
            return ['accepted' => false, 'message' => 'Invalid callback payload structure'];
        }

        $stkCallback = $payload['Body']['stkCallback'];
        $checkoutRequestId = $stkCallback['CheckoutRequestID'] ?? null;
        $merchantRequestId = $stkCallback['MerchantRequestID'] ?? null;
        $resultCode = isset($stkCallback['ResultCode']) ? (int) $stkCallback['ResultCode'] : -999;
        $resultDesc = $stkCallback['ResultDesc'] ?? 'Unknown';

        if (empty($checkoutRequestId)) {
            return ['accepted' => false, 'message' => 'Missing CheckoutRequestID'];
        }

        // Route SMS Outreach Top-Up callbacks before opening a TransActionKe transaction
        // so SmsTopupService can perform its authoritative STK Query outside DB locks.
        $hasHotspotTxn = TransActionKe::where('checkout_request_id', $checkoutRequestId)->exists();
        if (! $hasHotspotTxn && \App\Models\SmsTopupTransaction::where('checkout_request_id', $checkoutRequestId)->exists()) {
            app(\App\Modules\Outreach\Services\SmsTopupService::class)->handleMpesaCallback($payload, $sourceIp);
            return ['accepted' => true, 'message' => 'Delegated to SMS top-up processor'];
        }

        // Route Platform License Payments before opening a TransActionKe transaction.
        if (! $hasHotspotTxn && \App\Models\PlatformLicensePayment::where('checkout_request_id', $checkoutRequestId)->exists()) {
            app(\App\Services\Licensing\PlatformLicensingService::class)->handleMpesaCallback($stkCallback);
            return ['accepted' => true, 'message' => 'Delegated to platform licensing processor'];
        }

        // Authoritative STK Push Query for Hotspot transactions MUST run outside DB locks.
        $stkQueryRejected = false;
        $stkQueryInconclusive = false;
        $stkQueryReason = null;

        if ($hasHotspotTxn && $resultCode === 0) {
            $queryResult = app(DarajaClient::class)->queryStkPush($checkoutRequestId);
            $queryResultCode = isset($queryResult['ResultCode']) ? (string) $queryResult['ResultCode'] : null;

            $stkQueryInconclusive = $queryResultCode === null
                || $queryResultCode === ''
                || $queryResultCode === '-1'
                || isset($queryResult['errorCode']);

            if (! $stkQueryInconclusive && $queryResultCode !== '0') {
                $stkQueryRejected = true;
                $stkQueryReason = 'STK query returned ResultCode [' . $queryResultCode . ']';
            }
        }

        // --- Perform all DB writes inside a transaction ---
        $activateAccessId = null;

        // Also export $transaction so it's accessible in the fast-path block below (outside DB lock)
        $transaction = null;

        DB::transaction(function () use (
            $payload, $stkCallback,
            $checkoutRequestId, $merchantRequestId,
            $resultCode, $resultDesc,
            $stkQueryRejected, $stkQueryInconclusive, $stkQueryReason,
            &$activateAccessId,
            &$transaction
        ) {
            // Fetch and lock the transaction row for atomic update
            $transaction = TransActionKe::where('checkout_request_id', $checkoutRequestId)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                Log::warning("Callback: no transaction for CheckoutRequestID [{$checkoutRequestId}]");
                return;
            }


            // Idempotent: already finalised
            if (! in_array($transaction->status, ['pending', 'provisioning'])) {
                Log::info("Callback: transaction [{$transaction->id}] already in state [{$transaction->status}]");
                return;
            }

            // Always store provider result for audit (sanitized - no raw personal data in logs)
            $transaction->merchant_request_id = $merchantRequestId ?: $transaction->merchant_request_id;
            $transaction->provider_result_code = $resultCode;
            $transaction->provider_result_desc = $resultDesc;
            // Store callback for audit (DB only, not logs)
            $transaction->callback_payload = $payload;

            if ($stkQueryRejected) {
                $transaction->status = 'failed';
                $transaction->provider_result_desc = $stkQueryReason;
                $transaction->save();
                $this->markAccessFailed($transaction);
                Log::warning("Callback: payment [{$transaction->id}] rejected ({$stkQueryReason})");
                return;
            }

            if ($resultCode === 0 && $stkQueryInconclusive) {
                // Save callback_payload on pending row so status polling / reconciliation can settle it once STK Query catches up.
                $transaction->save();
                Log::warning("Callback: STK Query inconclusive for [{$checkoutRequestId}]; deferred hotspot settlement.");
                return;
            }

            if ($resultCode === 0) {
                // Extract metadata items
                $metadata = [];
                foreach ($stkCallback['CallbackMetadata']['Item'] ?? [] as $item) {
                    if (isset($item['Name'])) {
                        $metadata[$item['Name']] = $item['Value'] ?? null;
                    }
                }

                $receipt = trim((string) ($metadata['MpesaReceiptNumber'] ?? ''));
                $amountPaid = isset($metadata['Amount']) ? (float) $metadata['Amount'] : null;
                $rawPhone = isset($metadata['PhoneNumber']) ? (string) $metadata['PhoneNumber'] : null;
                $phone = $rawPhone ? DarajaClient::normalizePhone($rawPhone) : $transaction->msisdn;
                $transTime = isset($metadata['TransactionDate'])
                    ? Carbon::createFromFormat('YmdHis', (string) $metadata['TransactionDate'])
                    : Carbon::now();

                // Validation 1: Receipt must come from Safaricom
                if (empty($receipt)) {
                    $transaction->status = 'failed';
                    $transaction->provider_result_desc = 'Missing MpesaReceiptNumber';
                    $transaction->save();
                    $this->markAccessFailed($transaction);
                    return;
                }

                // Validation 2: Duplicate receipt detection
                $duplicateExists = Payment::where('mpesa_receipt_number', $receipt)->exists()
                    || TransActionKe::where('mpesa_receipt_number', $receipt)
                        ->where('id', '!=', $transaction->id)
                        ->exists();

                if ($duplicateExists) {
                    $transaction->status = 'failed';
                    $transaction->provider_result_desc = "Duplicate receipt [{$receipt}]";
                    $transaction->save();
                    $this->markAccessFailed($transaction);
                    return;
                }

                // Validation 3: Amount must be present from callback
                if ($amountPaid === null) {
                    $transaction->status = 'failed';
                    $transaction->provider_result_desc = 'Missing Amount in callback metadata';
                    $transaction->save();
                    $this->markAccessFailed($transaction);
                    return;
                }

                // Validation 4: Reload authoritative plan price and compare
                $expectedAmount = (float) $transaction->trans_amount;
                if ($transaction->plan_id) {
                    $plan = Plan::where('id', $transaction->plan_id)
                        ->where('tenant_id', $transaction->tenant_id)
                        ->where('status', 'active')
                        ->first();
                    if ($plan) {
                        $expectedAmount = (float) $plan->price;
                    }
                }

                // The callback must settle the package at its authoritative price.
                if ($amountPaid !== $expectedAmount) {
                    $transaction->status = 'failed';
                    $transaction->provider_result_desc = "Amount mismatch: expected {$expectedAmount}, received {$amountPaid}";
                    $transaction->save();
                    $this->markAccessFailed($transaction);
                    return;
                }

                // Resolve or create customer (must be tenant-scoped; no hardcoded fallback)
                $customerId = $transaction->customer_id;
                if (! $customerId && $phone) {
                    $customer = Customer::firstOrCreate(
                        ['tenant_id' => $transaction->tenant_id, 'phone' => $phone],
                        [
                            'account_number' => 'HST-' . strtoupper(substr(md5($phone), 0, 6)),
                            'name' => 'Hotspot User ' . substr($phone, -4),
                            'connection_type' => 'hotspot',
                            'status' => 'active',
                        ]
                    );
                    $customerId = $customer->id;
                    $transaction->customer_id = $customerId;
                }

                if (! $customerId) {
                    $transaction->status = 'failed';
                    $transaction->provider_result_desc = 'Could not resolve tenant customer';
                    $transaction->save();
                    $this->markAccessFailed($transaction);
                    return;
                }

                // Update transaction to completed — payment ledger is now settled
                $transaction->mpesa_receipt_number = $receipt;
                $transaction->trans_amount = $amountPaid;
                $transaction->trans_time = $transTime;
                $transaction->msisdn = $phone;
                $transaction->status = 'completed';
                $transaction->save();

                // Create payment audit record
                Payment::create([
                    'tenant_id' => $transaction->tenant_id,
                    'customer_id' => $customerId,
                    'amount' => $amountPaid,
                    'payment_method' => 'mpesa',
                    'mpesa_receipt_number' => $receipt,
                    'phone_number' => $phone,
                    'transaction_ref' => 'TXN-' . $transaction->id,
                    'status' => 'completed',
                    'paid_at' => $transTime,
                    'transaction_id' => $transaction->id,
                ]);

                // Ensure a HotspotAccess record exists in a retryable state
                $access = HotspotAccess::where('transaction_id', $transaction->id)
                    ->lockForUpdate()
                    ->first();

                if (! $access) {
                    $access = HotspotAccess::create([
                        'tenant_id' => $transaction->tenant_id,
                        'customer_id' => $customerId,
                        'site_id' => $transaction->site_id,
                        'router_id' => $transaction->router_id,
                        'plan_id' => $transaction->plan_id,
                        'transaction_id' => $transaction->id,
                        'msisdn' => $phone,
                        'access_type' => 'mpesa',
                        'status' => 'pending',
                    ]);
                    $transaction->hotspot_access_id = $access->id;
                    $transaction->save();
                }

                // Leave access in 'pending' — activation job will transition to provisioning→active
                // Do NOT call AccessActivationService here (RADIUS is outside this DB transaction)
                $activateAccessId = $access->id;

                Log::info("Callback: payment [{$transaction->id}] accepted. Receipt=[{$receipt}] AccessID=[{$access->id}]");
            } else {
                // Payment failed/cancelled by user or provider
                $cancelCodes = [1032, 1037]; // User cancelled, timeout
                $transaction->status = in_array($resultCode, $cancelCodes) ? 'cancelled' : 'failed';
                $transaction->save();
                $this->markAccessFailed($transaction);

                Log::info("Callback: payment [{$transaction->id}] provider result [{$resultCode}]: {$resultDesc}");
            }
        });

        // --- Fast-path inline activation AFTER the DB transaction has committed ---
        // Executes RADIUS sync synchronously (~10–30ms) instead of dispatching a background job.
        // This eliminates the need for a 24/7 Supervisor/queue:work process for 99% of transactions.
        // If RADIUS is unreachable, the access stays in 'provisioning'; the cron job or the
        // manual "Start Browsing Now" button will retry it automatically.
        if ($activateAccessId !== null) {
            try {
                $access = HotspotAccess::find($activateAccessId);

                if ($access) {
                    /** @var AccessActivationService $activationService */
                    $activationService = app(AccessActivationService::class);

                    // Transitions: pending → provisioning → active
                    $activationService->activate($access);

                    // Activate TV Device if associated with this transaction
                    $tvDevice = \App\Models\TvDevice::where('transaction_id', $transaction->id)->first();
                    if ($tvDevice) {
                        $tvDevice->status = 'active';
                        $tvDevice->starts_at = Carbon::now();
                        $durationHours = $transaction->plan?->duration_hours ?: 720;
                        $tvDevice->expires_at = Carbon::now()->addHours($durationHours);
                        $tvDevice->hotspot_access_id = $access->id;
                        $tvDevice->save();
                        Log::info("TV Device activated for MAC [{$tvDevice->mac_address}] Transaction [{$transaction->id}]");
                    }

                    // Send backup SMS with Wi-Fi credentials (no-op until TalkSasa SMS repo wired)
                    $this->sendBackupCredentialsSms($transaction, $access);
                }
            } catch (\Throwable $e) {
                // Fast-path deferred. Transaction stays 'completed'; access stays 'provisioning'.
                // The cron job (hotspot:reconcile) or manual "Start Browsing" button will retry.
                Log::warning("Fast-path RADIUS activation deferred for access [{$activateAccessId}]: " . $e->getMessage());
            }
        }

        return ['accepted' => true, 'message' => 'Processed'];
    }

    private function markAccessFailed(TransActionKe $transaction): void
    {
        $access = HotspotAccess::where('transaction_id', $transaction->id)->first();
        if ($access && in_array($access->status, ['pending', 'provisioning'])) {
            $access->status = 'failed';
            $access->save();
        }
    }

    /**
     * Send backup Wi-Fi credentials via SMS immediately after successful payment.
     *
     * This is best-effort / fire-and-forget — failures are logged but never rethrown.
     * The method is a no-op until App\Services\Sms\TalkSasaSmsService is registered;
     * the class_exists() guard prevents crashes when the SMS repo is not yet wired in.
     *
     * @param TransActionKe|null $transaction  The completed payment transaction
     * @param HotspotAccess      $access        The provisioned hotspot access record
     */
    private function sendBackupCredentialsSms(?TransActionKe $transaction, HotspotAccess $access): void
    {
        // Guard: skip if transaction is null (defensive)
        if (! $transaction) {
            return;
        }

        try {
            $phone    = $transaction->msisdn;
            $username = $access->username;

            // Decrypt RADIUS password from encrypted_radius_password; fall back to voucher code
            $password = null;
            if (! empty($access->encrypted_radius_password)) {
                try {
                    $password = \Illuminate\Support\Facades\Crypt::decryptString($access->encrypted_radius_password);
                } catch (\Throwable) {
                    // Decryption failed fallback
                }
            }
            if (! $password) {
                $password = $access->voucher?->code ?? 'N/A';
            }

            $expiresAt = $access->expires_at
                ? $access->expires_at->format('d-M H:i')
                : 'N/A';

            $message = "AlphaConnect: Payment received! Wi-Fi Username: {$username},"
                . " Password: {$password}. Valid until: {$expiresAt}.";

            // Guard: only dispatch if TalkSasa SMS service class is loaded
            if (class_exists(\App\Services\Sms\TalkSasaSmsService::class)) {
                app(\App\Services\Sms\TalkSasaSmsService::class)->sendSms($phone, $message);
            }
        } catch (\Throwable $e) {
            Log::error("Failed to send backup credentials SMS for access [{$access->id}]: " . $e->getMessage());
        }
    }
}
