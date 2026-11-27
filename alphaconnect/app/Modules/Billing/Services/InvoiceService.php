<?php

namespace App\Modules\Billing\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Modules\Notifications\Events\CustomerStatusUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoiceService
{
    public function __construct(
        protected InvoiceSmsNotificationService $invoiceSmsNotifications
    ) {}

    public function processDemoPayment(Invoice $invoice, string $method, ?string $phoneNumber = null): Payment
    {
        $wasPaid = $invoice->status === 'paid';
        $payment = DB::transaction(function () use ($invoice, $method, $phoneNumber) {
            $mpesaReceipt = 'R' . strtoupper(Str::random(9));
            $transRef = ($method === 'demo_mpesa' || $method === 'mpesa' ? 'MPS-' : 'CRD-') . strtoupper(Str::random(8));

            // Create payment record
            $payment = Payment::create([
                'tenant_id' => $invoice->tenant_id,
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'amount' => $invoice->total_amount ?? $invoice->amount,
                'payment_method' => $method === 'demo_mpesa' ? 'mpesa' : ($method === 'demo_card' ? 'cash' : $method),
                'mpesa_receipt_number' => $mpesaReceipt,
                'phone_number' => $phoneNumber ?? $invoice->customer->phone,
                'transaction_ref' => $transRef,
                'status' => 'completed',
                'paid_at' => now(),
            ]);

            // Update invoice status
            $invoice->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            // Reactivate subscriber if suspended
            $customer = $invoice->customer;
            if ($customer && $customer->status === 'suspended') {
                $oldStatus = $customer->status;
                $customer->update(['status' => 'active']);

                foreach ($customer->subscriptions as $sub) {
                    $sub->update(['status' => 'active']);
                }

                foreach ($customer->networkServices as $net) {
                    $net->update(['status' => 'active']);
                }

                event(new CustomerStatusUpdated($customer, $oldStatus));
            }

            return $payment;
        });

        if (!$wasPaid) {
            $this->invoiceSmsNotifications->invoicePaid($invoice->fresh(), $phoneNumber);
        }

        return $payment;
    }
}
