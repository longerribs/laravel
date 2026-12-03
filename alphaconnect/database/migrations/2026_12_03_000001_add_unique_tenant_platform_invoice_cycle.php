<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateCycle = DB::table('platform_invoices')
            ->select('tenant_id', 'billing_cycle_start', 'billing_cycle_end')
            ->selectRaw('COUNT(*) AS invoice_count')
            ->groupBy('tenant_id', 'billing_cycle_start', 'billing_cycle_end')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateCycle) {
            throw new RuntimeException(sprintf(
                'Cannot add platform invoice cycle uniqueness: tenant %s has %s invoices for cycle %s through %s. Reconcile duplicates before migrating.',
                $duplicateCycle->tenant_id,
                $duplicateCycle->invoice_count,
                $duplicateCycle->billing_cycle_start,
                $duplicateCycle->billing_cycle_end,
            ));
        }

        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'billing_cycle_start', 'billing_cycle_end'],
                'platform_invoices_tenant_cycle_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->dropUnique('platform_invoices_tenant_cycle_unique');
        });
    }
};