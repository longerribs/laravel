<?php

namespace App\Modules\Outreach\Services;

use App\Models\SmsTopupTransaction;
use App\Services\Payments\DarajaClient;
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
        $callbackUrl = env('SMS_TOPUP_CALLBACK_URL')
            ?: rtrim(env('APP_URL', url('/')), '/') . '/api/outreach/topup/callback';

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
     * @return array
     */
    public function handleMpesaCallback(array $payload): array
    {
        $stkCallback = $payload['Body']['stkCallback'] ?? null;

        if (!$stkCallback) {
            return ['status' => 'error', 'message' => 'Invalid STK callback structure'];
        }

        $checkoutRequestId = $stkCallback['CheckoutRequestID'] ?? null;
        $resultCode = (int) ($stkCallback['ResultCode'] ?? -1);
        $resultDesc = $stkCallback['ResultDesc'] ?? '';

        if (empty($checkoutRequestId)) {
            return ['status' => 'error', 'message' => 'Missing CheckoutRequestID'];
        }

        return DB::transaction(function () use ($payload, $stkCallback, $checkoutRequestId, $resultCode, $resultDesc) {
            $transaction = SmsTopupTransaction::where('checkout_request_id', $checkoutRequestId)
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                Log::warning("SmsTopupService: No SMS topup matching CheckoutRequestID [{$checkoutRequestId}]");
                return ['status' => 'not_found'];
            }

            if ($transaction->status !== 'pending') {
                Log::info("SmsTopupService: Transaction [{$transaction->id}] already in status [{$transaction->status}]");
                return ['status' => 'already_processed'];
            }

            if ($resultCode === 0) {
                // Parse metadata
                $metadata = [];
                foreach ($stkCallback['CallbackMetadata']['Item'] ?? [] as $item) {
                    if (isset($item['Name'])) {
                        $metadata[$item['Name']] = $item['Value'] ?? null;
                    }
                }

                $mpesaReceipt = $metadata['MpesaReceiptNumber'] ?? ('MP_' . uniqid());
                $paidAmount = (float) ($metadata['Amount'] ?? $transaction->amount);

                // Calculate units based on tenant's configured rate
                $unitsToCredit = $this->pricingService->calculateTopupUnits($transaction->tenant_id, $paidAmount);

                $transaction->update([
                    'status'               => 'completed',
                    'amount'               => $paidAmount,
                    'units_credited'       => $unitsToCredit,
                    'mpesa_receipt_number' => $mpesaReceipt,
                    'callback_payload'     => json_encode($payload),
                ]);

                // Credit wallet
                $this->walletService->creditUnits(
                    $transaction->tenant_id,
                    $unitsToCredit,
                    $mpesaReceipt,
                    "M-Pesa Topup ({$mpesaReceipt}) - KES {$paidAmount} credited {$unitsToCredit} units"
                );

                Log::info("SmsTopupService: Successfully processed Topup #{$transaction->id} for tenant {$transaction->tenant_id} (+{$unitsToCredit} units)");

                return ['status' => 'success', 'units_credited' => $unitsToCredit];
            } else {
                $transaction->update([
                    'status'           => 'failed',
                    'callback_payload' => json_encode($payload),
                ]);

                Log::warning("SmsTopupService: Topup failed for transaction #{$transaction->id}: {$resultDesc}");

                return ['status' => 'failed', 'reason' => $resultDesc];
            }
        });
    }

    /**
     * Poll topup status by checkout_request_id.
     *
     * @param string $checkoutRequestId
     * @return array
     */
    public function checkStatus(string $checkoutRequestId): array
    {
        $transaction = SmsTopupTransaction::where('checkout_request_id', $checkoutRequestId)->first();

        if (!$transaction) {
            return ['success' => false, 'status' => 'not_found'];
        }

        return [
            'success'              => true,
            'status'               => $transaction->status,
            'units_credited'       => (float) $transaction->units_credited,
            'amount'               => (float) $transaction->amount,
            'mpesa_receipt_number' => $transaction->mpesa_receipt_number,
        ];
    }
}
