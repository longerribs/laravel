<?php

namespace App\Modules\Billing\Services;

use App\Models\Invoice;
use App\Modules\Outreach\Services\SmsSendService;
use App\Modules\Outreach\Services\SmsPricingService;
use Illuminate\Support\Facades\DB;

class InvoiceSmsNotificationService
{
    public function __construct(
        protected SmsSendService $smsSendService,
        protected SmsPricingService $pricingService
    ) {}

    public function invoiceIssued(Invoice $invoice): bool
    {
        return $this->sendOnce($invoice, 'invoice_sms_queued_at', function (Invoice $lockedInvoice): array {
            $customer = $lockedInvoice->customer;
            if (!$customer?->phone) {
                return ['success' => false];
            }

            $amount = number_format((float) ($lockedInvoice->total_amount ?? $lockedInvoice->amount), 2);
            $dueDate = $lockedInvoice->due_date?->format('M d, Y') ?? 'on demand';
            $message = "Hi {$customer->name}, invoice {$lockedInvoice->invoice_number} for KES {$amount} is due {$dueDate}. Please pay to keep your service active.";

            return $this->smsSendService->sendSingle(
                $lockedInvoice->tenant_id,
                $customer->phone,
                $message,
                null,
                $customer->id
            );
        }, 'auto_notify_invoice');
    }

    public function invoiceOverdue(Invoice $invoice): bool
    {
        return $this->sendOnce($invoice, 'overdue_sms_queued_at', function (Invoice $lockedInvoice): array {
            $customer = $lockedInvoice->customer;
            if (!$customer?->phone) {
                return ['success' => false];
            }

            $amount = number_format((float) ($lockedInvoice->total_amount ?? $lockedInvoice->amount), 2);
            $message = "Hi {$customer->name}, invoice {$lockedInvoice->invoice_number} for KES {$amount} is overdue. Please pay to restore or maintain your service.";

            return $this->smsSendService->sendSingle(
                $lockedInvoice->tenant_id,
                $customer->phone,
                $message,
                null,
                $customer->id
            );
        }, 'auto_notify_invoice');
    }

    public function invoicePaid(Invoice $invoice, ?string $phone = null): bool
    {
        return $this->sendOnce($invoice, 'payment_sms_queued_at', function (Invoice $lockedInvoice) use ($phone): array {
            $customer = $lockedInvoice->customer;
            $recipient = $phone ?: $customer?->phone;
            if (!$recipient || !$customer) {
                return ['success' => false];
            }

            $amount = number_format((float) ($lockedInvoice->total_amount ?? $lockedInvoice->amount), 2);
            $message = "Hi {$customer->name}, payment of KES {$amount} for invoice {$lockedInvoice->invoice_number} has been received. Thank you.";

            return $this->smsSendService->sendSingle(
                $lockedInvoice->tenant_id,
                $recipient,
                $message,
                null,
                $customer->id
            );
        }, 'auto_notify_payment_received');
    }

    private function sendOnce(Invoice $invoice, string $marker, callable $send, string $preference): bool
    {
        $settings = $this->pricingService->getSettings((int) $invoice->tenant_id);
        if (!$settings->{$preference} || $invoice->{$marker} !== null) {
            return false;
        }

        $claimTime = now();
        $claimedInvoice = DB::transaction(function () use ($invoice, $marker, $claimTime) {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            if (!$lockedInvoice || $lockedInvoice->{$marker} !== null) {
                return false;
            }

            $lockedInvoice->update([$marker => $claimTime]);
            return $lockedInvoice->fresh(['customer']);
        });

        if (!$claimedInvoice) {
            return false;
        }

        try {
            $result = $send($claimedInvoice);
            $smsRequest = $result['sms_request'] ?? null;
            $attemptsExceeded = $smsRequest && $smsRequest->status === 'failed';

            if (empty($result['success'])) {
                Invoice::whereKey($invoice->id)
                    ->where($marker, $claimTime)
                    ->update([$marker => null]);

                if ($attemptsExceeded) {
                    \Log::channel('sms')->warning(
                        "[Invoice SMS] Retry limit reached for invoice [{$invoice->invoice_number}] without provider acceptance. Marker reset and request left in failed state."
                    );
                }

                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            Invoice::whereKey($invoice->id)->where($marker, $claimTime)->update([$marker => null]);
            report($exception);
            return false;
        }
    }
}