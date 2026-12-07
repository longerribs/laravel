<?php

namespace App\Modules\Outreach\Services;

use App\Models\SmsTopupTransaction;
use App\Services\Payments\DarajaClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SmsTopupService
 *
 * Coordinates M-Pesa STK push for buying SMS tokens, processes
 * payment callbacks, calculates reseller profit margins, and credits tenant wallets.
 */
class SmsTopupService
{
    public function __construct(
        protected DarajaClient $darajaClient,
        protected SmsWalletService $walletService,
        protected SmsPricingService $pricingService
    ) {}

    /**
     * Initiate M-Pesa STK Push for topping up SMS units.
     *
     * @param int $tenantId
     * @param float $amount Amount in KES
     * @param string $phone Phone number (e.g. 07XXXXXXXX)
     * @return array
     */
    public function initiateStkPush(int $tenantId, float $amount, string $phone): array
    {
        $settings = $this->pricingService->getSettings($tenantId);
        $minTopup = (float) $settings->min_topup;

        if ($amount < $minTopup) {
            return [
                'success' => false,
                'message' => "Minimum top-up amount is KES {$minTopup}",
            ];
        }

        $formattedPhone = DarajaClient::normalizePhone($phone);
        if (strlen($formattedPhone) < 10) {
            return [
                'success' => false,
                'message' => 'Please provide a valid M-Pesa phone number.',
            ];
        }

        // Create pending topup transaction record
        $transaction = SmsTopupTransaction::create([
            'tenant_id'    => $tenantId,
            'phone'        => $formattedPhone,
            'amount'       => $amount,
            'status'       => 'pending',
            'markup_type'  => $settings->markup_type,
            'markup_value' => $settings->markup_value,
        ]);

        $accountRef = 'SMS-' . $tenantId;
        $desc = "SMS Units Topup #{$transaction->id}";

        // Use dedicated SMS topup callback URL so that M-Pesa responses are
        // handled directly by SmsApiController::topupCallback() and not routed
        // through the shared hotspot PaymentCallbackProcessor.
        $callbackUrl = (string) (config('services.mpesa.sms_topup_callback_url')
            ?: rtrim((string) config('app.url', url('/')), '/') . '/api/outreach/topup/callback');

        $callbackSecret = (string) config('services.mpesa.sms_topup_callback_secret', '');
        if ($callbackSecret !== '' && ! str_contains($callbackUrl, 'k=')) {
            $separator = str_contains($callbackUrl, '?') ? '&' : '?';
            $callbackUrl .= $separator . 'k=' . urlencode($callbackSecret);
        }

        // Trigger STK Push via DarajaClient
        $stkResult = $this->darajaClient->initiateStkPush($formattedPhone, $amount, $accountRef, $desc, $callbackUrl);

        if ($stkResult['success'] ?? false) {
            $checkoutId = $stkResult['checkout_request_id'] ?? null;
            $merchantId = $stkResult['merchant_request_id'] ?? null;

            $transaction->update([
                'checkout_request_id' => $checkoutId,
                'merchant_request_id' => $merchantId,
            ]);

            return [
                'success'             => true,
                'message'             => $stkResult['customer_message'] ?? 'Please check your phone and enter your M-Pesa PIN.',
                'transaction_id'      => $transaction->id,
                'checkout_request_id' => $checkoutId,
            ];
        }

        $transaction->update([
            'status' => 'failed',
        ]);

        return [
            'success' => false,
            'message' => $stkResult['message'] ?? 'Failed to initiate M-Pesa prompt. Please try again.',
        ];
    }

    /**
     * Process M-Pesa Daraja callback and credit tenant SMS wallet.
     *
     * @param array $payload
     * @param string|null $sourceIp
     * @return array
     */
    public function handleMpesaCallback(array $payload, ?string $sourceIp = null): array
    {
        $stkCallback = $payload['Body']['stkCallback'] ?? null;

        if (! $stkCallback) {
            return ['status' => 'error', 'message' => 'Invalid STK callback structure'];
        }

        $checkoutRequestId = $stkCallback['CheckoutRequestID'] ?? null;
        $resultCode = (int) ($stkCallback['ResultCode'] ?? -1);
        $resultDesc = $stkCallback['ResultDesc'] ?? '';

        if (empty($checkoutRequestId)) {
            return ['status' => 'error', 'message' => 'Missing CheckoutRequestID'];
        }

        $existing = SmsTopupTransaction::where('checkout_request_id', $checkoutRequestId)->first();
        if (! $existing) {
            Log::warning("SmsTopupService: No SMS topup matching CheckoutRequestID [{$checkoutRequestId}]");
            return ['status' => 'not_found'];
        }

        if ($existing->status !== 'pending') {
            Log::info("SmsTopupService: Transaction [{$existing->id}] already in status [{$existing->status}]");
            return ['status' => 'already_processed'];
        }

        // Authoritative STK Push Query MUST run outside DB locks.
        // Daraja STK Query returns ResultCode ("0" on success) without Amount/Receipt.
        $stkQueryRejected = false;
        $stkQueryInconclusive = false;
        $stkQueryReason = null;

        if ($resultCode === 0) {
            $queryResult = $this->darajaClient->queryStkPush($checkoutRequestId);
            $queryResultCode = isset($queryResult['ResultCode']) ? (string) $queryResult['ResultCode'] : null;

            // DarajaClient returns ResultCode = -1 on network exceptions; Safaricom may also return errorCode while processing.
            $stkQueryInconclusive = $queryResultCode === null
                || $queryResultCode === ''
                || $queryResultCode === '-1'
                || isset($queryResult['errorCode']);

            if (! $stkQueryInconclusive && $queryResultCode !== '0') {
                $stkQueryRejected = true;
                $stkQueryReason = 'STK query returned ResultCode [' . $queryResultCode . ']';
            }
        }

        return DB::transaction(function () use (
            $payload,
            $stkCallback,
            $checkoutRequestId,
            $resultCode,
            $resultDesc,
            $sourceIp,
            $stkQueryRejected,
            $stkQueryInconclusive,
            $stkQueryReason
        ) {
            $transaction = SmsTopupTransaction::where('checkout_request_id', $checkoutRequestId)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return ['status' => 'not_found'];
            }

            if ($transaction->status !== 'pending') {
                return ['status' => 'already_processed'];
            }

            if ($stkQueryRejected) {
                $transaction->update([
                    'status'             => 'failed',
                    'callback_payload'   => json_encode($payload),
                    'callback_source_ip' => $sourceIp,
                ]);

                Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} ({$stkQueryReason})");

                return ['status' => 'rejected', 'reason' => $stkQueryReason];
            }

            if ($resultCode === 0) {
                $validation = $this->validateCallbackMetadata($transaction, $stkCallback, $payload, $sourceIp);
                if (! $validation['valid']) {
                    return ['status' => 'rejected', 'reason' => $validation['reason']];
                }

                $mpesaReceipt = $validation['receipt'];
                $paidAmount = $validation['paid_amount'];

                if ($stkQueryInconclusive) {
                    $transaction->update([
                        'provider_amount'    => $paidAmount,
                        'callback_payload'   => json_encode($payload),
                        'callback_source_ip' => $sourceIp,
                    ]);

                    Log::warning("SmsTopupService: STK Query inconclusive for [{$checkoutRequestId}]; saved callback payload and deferred settlement.");

                    return ['status' => 'pending_verification', 'message' => 'Awaiting authoritative STK confirmation'];
                }

                return $this->finalizeCredit($transaction, $mpesaReceipt, $paidAmount, $payload, $sourceIp);
            }

            $transaction->update([
                'status'             => 'failed',
                'callback_payload'   => json_encode($payload),
                'callback_source_ip' => $sourceIp,
            ]);

            Log::warning("SmsTopupService: Topup failed for transaction #{$transaction->id}: {$resultDesc}");

            return ['status' => 'failed', 'reason' => $resultDesc];
        });
    }

    /**
     * Attempt to settle a pending transaction that already received a valid callback
     * but was deferred due to Daraja STK Query lag.
     */
    public function settleDeferredTransaction(SmsTopupTransaction $transaction): array
    {
        if ($transaction->status !== 'pending' || empty($transaction->callback_payload) || empty($transaction->checkout_request_id)) {
            return ['status' => $transaction->status];
        }

        $payload = json_decode((string) $transaction->callback_payload, true);
        $stkCallback = $payload['Body']['stkCallback'] ?? null;
        if (! is_array($stkCallback) || (int) ($stkCallback['ResultCode'] ?? -1) !== 0) {
            return ['status' => $transaction->status];
        }

        $queryResult = $this->darajaClient->queryStkPush($transaction->checkout_request_id);
        $queryResultCode = isset($queryResult['ResultCode']) ? (string) $queryResult['ResultCode'] : null;

        $isInconclusive = $queryResultCode === null
            || $queryResultCode === ''
            || $queryResultCode === '-1'
            || isset($queryResult['errorCode']);

        if ($isInconclusive) {
            return ['status' => 'pending_verification'];
        }

        return DB::transaction(function () use ($transaction, $stkCallback, $payload, $queryResultCode) {
            $locked = SmsTopupTransaction::where('id', $transaction->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'pending') {
                return ['status' => $locked->status ?? 'not_found'];
            }

            if ($queryResultCode !== '0') {
                $locked->update(['status' => 'failed']);
                Log::warning("SmsTopupService: Deferred Topup #{$locked->id} rejected by STK Query ({$queryResultCode})");
                return ['status' => 'rejected'];
            }

            $validation = $this->validateCallbackMetadata($locked, $stkCallback, $payload, $locked->callback_source_ip);
            if (! $validation['valid']) {
                return ['status' => 'rejected', 'reason' => $validation['reason']];
            }

            return $this->finalizeCredit($locked, $validation['receipt'], $validation['paid_amount'], $payload, $locked->callback_source_ip);
        });
    }

    /**
     * Poll topup status by checkout_request_id.
     *
     * @param string $checkoutRequestId
     * @param int|null $tenantId
     * @return array
     */
    public function checkStatus(string $checkoutRequestId, ?int $tenantId = null): array
    {
        $query = SmsTopupTransaction::where('checkout_request_id', $checkoutRequestId);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $transaction = $query->first();

        if (! $transaction) {
            return ['success' => false, 'status' => 'not_found'];
        }

        if ($transaction->status === 'pending' && ! empty($transaction->callback_payload)) {
            $this->settleDeferredTransaction($transaction);
            $transaction->refresh();
        }

        return [
            'success'              => true,
            'status'               => $transaction->status,
            'units_credited'       => (float) $transaction->units_credited,
            'amount'               => (float) $transaction->amount,
            'mpesa_receipt_number' => $transaction->mpesa_receipt_number,
        ];
    }

    private function validateCallbackMetadata(SmsTopupTransaction $transaction, array $stkCallback, array $payload, ?string $sourceIp): array
    {
        $metadata = [];
        foreach ($stkCallback['CallbackMetadata']['Item'] ?? [] as $item) {
            if (isset($item['Name'])) {
                $metadata[$item['Name']] = $item['Value'] ?? null;
            }
        }

        $mpesaReceipt = trim((string) ($metadata['MpesaReceiptNumber'] ?? ''));
        $hasNumericAmount = isset($metadata['Amount']) && is_numeric($metadata['Amount']);
        $paidAmount = $hasNumericAmount ? (float) $metadata['Amount'] : null;

        if ($mpesaReceipt === '' || ! preg_match('/^[A-Z0-9-]{6,32}$/i', $mpesaReceipt)) {
            $transaction->update([
                'status'             => 'failed',
                'provider_amount'    => $paidAmount,
                'callback_payload'   => json_encode($payload),
                'callback_source_ip' => $sourceIp,
            ]);
            Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} due to missing or invalid MpesaReceiptNumber");
            return ['valid' => false, 'reason' => 'Invalid or missing MpesaReceiptNumber'];
        }

        if ($paidAmount === null) {
            $transaction->update([
                'status'             => 'failed',
                'callback_payload'   => json_encode($payload),
                'callback_source_ip' => $sourceIp,
            ]);
            Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} due to missing Amount");
            return ['valid' => false, 'reason' => 'Missing Amount in callback metadata'];
        }

        $requestedInt = (int) round((float) $transaction->amount);
        $paidInt = (int) round($paidAmount);

        if ($paidInt !== $requestedInt) {
            $transaction->update([
                'status'             => 'failed',
                'provider_amount'    => $paidAmount,
                'callback_payload'   => json_encode($payload),
                'callback_source_ip' => $sourceIp,
            ]);
            Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} amount mismatch (requested={$requestedInt}, callback={$paidInt})");
            return ['valid' => false, 'reason' => 'Amount mismatch'];
        }

        if (isset($metadata['TransactionDate']) && $metadata['TransactionDate'] !== '') {
            try {
                $transTime = Carbon::createFromFormat('YmdHis', (string) $metadata['TransactionDate'], 'Africa/Nairobi');
                $earliest = $transaction->created_at ? $transaction->created_at->copy()->subMinutes(5) : now()->subHours(24);
                $latest = now()->addMinutes(5);

                if ($transTime->lt($earliest) || $transTime->gt($latest)) {
                    $transaction->update([
                        'status'             => 'failed',
                        'provider_amount'    => $paidAmount,
                        'callback_payload'   => json_encode($payload),
                        'callback_source_ip' => $sourceIp,
                    ]);
                    Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} stale/future TransactionDate");
                    return ['valid' => false, 'reason' => 'Invalid TransactionDate window'];
                }
            } catch (\Throwable) {
                $transaction->update([
                    'status'             => 'failed',
                    'provider_amount'    => $paidAmount,
                    'callback_payload'   => json_encode($payload),
                    'callback_source_ip' => $sourceIp,
                ]);
                Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} unparseable TransactionDate");
                return ['valid' => false, 'reason' => 'Invalid TransactionDate format'];
            }
        }

        $duplicateReceipt = SmsTopupTransaction::where('mpesa_receipt_number', $mpesaReceipt)
            ->where('id', '!=', $transaction->id)
            ->exists();

        if ($duplicateReceipt) {
            $transaction->update([
                'status'             => 'failed',
                'provider_amount'    => $paidAmount,
                'callback_payload'   => json_encode($payload),
                'callback_source_ip' => $sourceIp,
            ]);
            Log::warning("SmsTopupService: Rejected Topup #{$transaction->id} duplicate receipt [{$mpesaReceipt}]");
            return ['valid' => false, 'reason' => 'Duplicate MpesaReceiptNumber'];
        }

        return ['valid' => true, 'receipt' => $mpesaReceipt, 'paid_amount' => $paidAmount];
    }

    private function finalizeCredit(SmsTopupTransaction $transaction, string $mpesaReceipt, float $paidAmount, array $payload, ?string $sourceIp): array
    {
        // Always compute units from the stored requested amount, never callback Amount.
        $unitsToCredit = $this->pricingService->calculateTopupUnits($transaction->tenant_id, (float) $transaction->amount);

        $transaction->update([
            'status'               => 'completed',
            'provider_amount'      => $paidAmount,
            'units_credited'       => $unitsToCredit,
            'mpesa_receipt_number' => $mpesaReceipt,
            'callback_payload'     => json_encode($payload),
            'callback_source_ip'   => $sourceIp,
        ]);

        $ledgerReference = "sms_topup:{$transaction->id}:{$mpesaReceipt}";
        $this->walletService->creditUnits(
            $transaction->tenant_id,
            $unitsToCredit,
            $ledgerReference,
            "M-Pesa Topup ({$mpesaReceipt}) - KES {$transaction->amount} credited {$unitsToCredit} units"
        );

        Log::info("SmsTopupService: Successfully processed Topup #{$transaction->id} for tenant {$transaction->tenant_id} (+{$unitsToCredit} units)");

        return ['status' => 'success', 'units_credited' => $unitsToCredit];
    }
}
