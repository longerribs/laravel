<?php

namespace App\Console\Commands;

use App\Models\SmsTopupTransaction;
use App\Modules\Outreach\Services\SmsTopupService;
use App\Services\Payments\DarajaClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileSmsTopups extends Command
{
    protected $signature = 'sms:reconcile-topups {--limit=50 : Maximum pending transactions to check} {--expire-hours=24 : Hours after which unresolved pending top-ups expire}';

    protected $description = 'Query Daraja STK status for stale pending SMS top-up transactions and settle/fail/expire them.';

    public function handle(DarajaClient $darajaClient, SmsTopupService $topupService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $expireHours = max(1, (int) $this->option('expire-hours'));

        $pending = SmsTopupTransaction::where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $failedCount = 0;
        $verifiedAlertCount = 0;
        $expiredCount = 0;

        foreach ($pending as $transaction) {
            if (empty($transaction->checkout_request_id)) {
                if ($transaction->created_at->lte(now()->subHours($expireHours))) {
                    $transaction->update(['status' => 'failed']);
                    $expiredCount++;
                }
                continue;
            }

            $queryResult = $darajaClient->queryStkPush($transaction->checkout_request_id);
            $resultCode = isset($queryResult['ResultCode']) ? (string) $queryResult['ResultCode'] : null;

            if ($resultCode === '0') {
                if (! empty($transaction->callback_payload)) {
                    $topupService->settleDeferredTransaction($transaction);
                } else {
                    // Daraja STK Query confirms success, but does not return MpesaReceiptNumber or Amount.
                    // Never fabricate a receipt; log for operator/callback settlement.
                    Log::warning("sms:reconcile-topups: Topup #{$transaction->id} confirmed by STK Query (CheckoutID={$transaction->checkout_request_id}) but awaiting callback receipt.");
                }
                $verifiedAlertCount++;
                continue;
            }

            $isInconclusive = $resultCode === null
                || $resultCode === ''
                || $resultCode === '-1'
                || isset($queryResult['errorCode']);

            if (! $isInconclusive) {
                $transaction->update([
                    'status' => 'failed',
                    'callback_payload' => json_encode(['stk_query' => $queryResult]),
                ]);
                $failedCount++;
                continue;
            }

            if ($transaction->created_at->lte(now()->subHours($expireHours))) {
                $transaction->update(['status' => 'failed']);
                $expiredCount++;
            }
        }

        $this->info("Checked {$pending->count()} pending top-ups: failed={$failedCount}, expired={$expiredCount}, awaiting_receipt={$verifiedAlertCount}.");

        return self::SUCCESS;
    }
}

