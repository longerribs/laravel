<?php

namespace App\Console\Commands;

use App\Models\PlatformInvoice;
use App\Models\PlatformLicensePayment;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Services\Licensing\PlatformLicensingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FinalizeExpiredAiUsage extends Command
{
    protected $signature = 'ai:finalize-expired-usage {--apply : Apply AI usage finalization for expired tenants}';

    protected $description = 'Report or finalize unbilled ELARA AI usage for already-expired tenants.';

    public function handle(PlatformLicensingService $licensingService): int
    {
        $apply = (bool) $this->option('apply');
        $counts = [
            'finalized' => 0,
            'ambiguous' => 0,
            'pending_payment' => 0,
            'duplicate_cycles' => 0,
            'no_delta' => 0,
        ];

        $log = Log::channel('platform_licensing_ai_billing');

        $duplicateTenantIds = [];
        DB::table('platform_invoices')
            ->select('tenant_id', 'billing_cycle_start', 'billing_cycle_end')
            ->selectRaw('COUNT(*) AS invoice_count')
            ->groupBy('tenant_id', 'billing_cycle_start', 'billing_cycle_end')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('tenant_id')
            ->get()
            ->each(function ($cycle) use (&$counts, &$duplicateTenantIds, $log): void {
                $counts['duplicate_cycles']++;
                $duplicateTenantIds[(int) $cycle->tenant_id] = true;
                $line = "DUPLICATE_CYCLE tenant={$cycle->tenant_id} start={$cycle->billing_cycle_start} end={$cycle->billing_cycle_end} count={$cycle->invoice_count}";
                $this->error($line);
                $log->error('[ai:finalize-expired-usage] '.$line);
            });

        TenantLicense::query()
            ->with('tenant')
            ->where('status', 'expired')
            ->orderBy('id')
            ->chunkById(100, function ($licenses) use ($apply, $licensingService, &$counts, $duplicateTenantIds, $log): void {
                foreach ($licenses as $license) {
                    $tenant = $license->tenant;
                    if (! $tenant instanceof Tenant) {
                        continue;
                    }

                    if (isset($duplicateTenantIds[$tenant->id])) {
                        $line = "SKIP_DUPLICATE_CYCLE tenant={$tenant->id}";
                        $this->error($line);
                        $log->error('[ai:finalize-expired-usage] '.$line);

                        continue;
                    }

                    $hasPendingStk = PlatformLicensePayment::query()
                        ->where('tenant_id', $tenant->id)
                        ->where('status', 'pending')
                        ->whereHas('invoice', fn ($q) => $q->where('status', 'pending'))
                        ->exists();

                    if ($hasPendingStk) {
                        $counts['pending_payment']++;
                        $line = "PENDING_PAYMENT tenant={$tenant->id}";
                        $this->line($line);
                        $log->info('[ai:finalize-expired-usage] '.$line);

                        continue;
                    }

                    $computation = $licensingService->computeUnbilledAiAllocations($tenant, false);
                    if ($computation['has_ambiguous_legacy_items']) {
                        $counts['ambiguous']++;
                        $line = "AMBIGUOUS_LEGACY tenant={$tenant->id}";
                        $this->error($line);
                        $log->error('[ai:finalize-expired-usage] '.$line);

                        continue;
                    }

                    $deltaKes = round((float) $computation['total_delta_kes'], 2);
                    if ($deltaKes <= 0) {
                        $counts['no_delta']++;

                        continue;
                    }

                    $cutoff = $license->current_period_ends_at ?? $license->trial_ends_at ?? $license->updated_at ?? now();
                    $counts['finalized']++;
                    $line = sprintf(
                        '%s tenant=%d delta_kes=%.2f cutoff=%s',
                        $apply ? 'FINALIZED' : 'CANDIDATE',
                        $tenant->id,
                        $deltaKes,
                        $cutoff->toIso8601String()
                    );
                    $this->line($line);
                    $log->info('[ai:finalize-expired-usage] '.$line);

                    if ($apply) {
                        $licensingService->finalizeExpiredTenantAiUsage($tenant, $license, $cutoff);
                    }
                }
            });

        $mode = $apply ? 'Applied expired AI finalization' : 'Dry run';
        $summary = sprintf(
            '%s: %d %s, %d no-delta, %d pending-payment, %d ambiguous, %d duplicate cycle(s).',
            $mode,
            $counts['finalized'],
            $apply ? 'finalized' : 'candidate(s)',
            $counts['no_delta'],
            $counts['pending_payment'],
            $counts['ambiguous'],
            $counts['duplicate_cycles'],
        );
        $hasBlockingAnomalies = $counts['ambiguous'] > 0 || $counts['duplicate_cycles'] > 0;
        if ($hasBlockingAnomalies) {
            $this->error($summary);
            $log->error('[ai:finalize-expired-usage] '.$summary, [
                'apply' => $apply,
                'counts' => $counts,
            ]);
        } else {
            $this->info($summary);
            $log->info('[ai:finalize-expired-usage] '.$summary, [
                'apply' => $apply,
                'counts' => $counts,
            ]);
        }

        return $hasBlockingAnomalies ? self::FAILURE : self::SUCCESS;
    }
}

