<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Modules\Billing\Services\InvoiceSmsNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendOverdueInvoiceSms extends Command
{
    protected $signature = 'billing:notify-overdue-invoices {--limit=500}';

    protected $description = 'Mark due subscriber invoices overdue and send opted-in tenant SMS reminders.';

    public function handle(InvoiceSmsNotificationService $notifications): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $invoiceIds = Invoice::query()
            ->whereIn('status', ['pending', 'overdue'])
            ->whereDate('due_date', '<', today())
            ->whereNull('overdue_sms_queued_at')
            ->orderBy('due_date')
            ->limit($limit)
            ->pluck('id');

        $notified = 0;
        foreach ($invoiceIds as $invoiceId) {
            DB::transaction(function () use ($invoiceId) {
                $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->first();
                if ($invoice && $invoice->status === 'pending' && $invoice->due_date?->lt(today())) {
                    $invoice->update(['status' => 'overdue']);
                }
            });

            $invoice = Invoice::with('customer')->find($invoiceId);
            if ($invoice && $invoice->status === 'overdue' && $notifications->invoiceOverdue($invoice)) {
                $notified++;
            }
        }

        $this->info("Processed {$invoiceIds->count()} overdue invoice(s); SMS queued: {$notified}.");
        return self::SUCCESS;
    }
}