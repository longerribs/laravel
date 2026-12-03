<?php

namespace App\Console\Commands;

use App\Models\AiTenantMonthlyUsage;
use App\Models\PlatformInvoiceItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileAiInvoiceAllocations extends Command
{
    protected $signature = 'ai:reconcile-invoice-allocations {--apply : Link unambiguous legacy AI invoice items to their usage rows}';

    protected $description = 'Report or safely link legacy ELARA AI invoice items to monthly usage rows.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $counts = ['linked' => 0, 'ambiguous' => 0, 'unmatched' => 0, 'already_linked' => 0, 'duplicate_cycles' => 0];

        // Flag duplicate billing cycles before attempting any legacy item links.
        DB::table('platform_invoices')
            ->select('tenant_id', 'billing_cycle_start', 'billing_cycle_end')
            ->selectRaw('COUNT(*) AS invoice_count')
            ->groupBy('tenant_id', 'billing_cycle_start', 'billing_cycle_end')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('tenant_id')
            ->get()
            ->each(function ($cycle) use (&$counts): void {
                $counts['duplicate_cycles']++;
                $this->line("DUPLICATE_CYCLE tenant={$cycle->tenant_id} start={$cycle->billing_cycle_start} end={$cycle->billing_cycle_end} count={$cycle->invoice_count}");
            });

        PlatformInvoiceItem::query()
            ->with('platformInvoice')
            ->where('service_type', 'elara_ai')
            ->whereNull('ai_tenant_monthly_usage_id')
            ->orderBy('id')
            ->chunkById(100, function ($items) use ($apply, &$counts): void {
                foreach ($items as $item) {
                    $invoice = $item->platformInvoice;
                    $monthKey = $item->metadata['month_key'] ?? null;

                    // Legacy links are safe only when invoice ownership and usage month are known.
                    if (! $invoice || ! is_string($monthKey) || ! preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
                        $counts['ambiguous']++;
                        $this->line("AMBIGUOUS item={$item->id} invoice=".($invoice?->id ?? 'missing')." month=".($monthKey ?: 'missing'));

                        continue;
                    }

                    $usage = AiTenantMonthlyUsage::query()
                        ->where('tenant_id', $invoice->tenant_id)
                        ->where('month_key', $monthKey)
                        ->first();

                    if (! $usage) {
                        $counts['unmatched']++;
                        $this->line("UNMATCHED item={$item->id} tenant={$invoice->tenant_id} month={$monthKey}");

                        continue;
                    }

                    $duplicateLink = PlatformInvoiceItem::query()
                        ->where('platform_invoice_id', $invoice->id)
                        ->where('service_type', 'elara_ai')
                        ->where('ai_tenant_monthly_usage_id', $usage->id)
                        ->exists();

                    if ($duplicateLink) {
                        $counts['already_linked']++;
                        $this->line("DUPLICATE item={$item->id} invoice={$invoice->id} usage={$usage->id}");

                        continue;
                    }

                    $counts['linked']++;
                    $this->line("SAFE item={$item->id} invoice={$invoice->id} tenant={$invoice->tenant_id} month={$monthKey} usage={$usage->id} amount_kes={$item->amount_kes}");

                    // Report candidates by default; persist only when explicitly requested.
                    if ($apply) {
                        $item->update(['ai_tenant_monthly_usage_id' => $usage->id]);
                    }
                }
            });

        $mode = $apply ? 'Applied safe links' : 'Dry run';
        $this->info(sprintf(
            '%s: %d safe, %d ambiguous, %d unmatched, %d duplicate/already-linked item(s), %d duplicate cycle(s).',
            $mode,
            $counts['linked'],
            $counts['ambiguous'],
            $counts['unmatched'],
            $counts['already_linked'],
            $counts['duplicate_cycles'],
        ));

        return $counts['ambiguous'] > 0 || $counts['unmatched'] > 0 || $counts['duplicate_cycles'] > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}