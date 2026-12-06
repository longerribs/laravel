<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->string('invoice_kind', 32)->default('license_renewal')->after('invoice_number');
            $table->timestamp('ai_cutoff_at')->nullable()->after('ai_metered_amount_kes');
            $table->timestamp('ai_reconciled_at')->nullable()->after('ai_cutoff_at');
            $table->unsignedInteger('ai_settlement_version')->default(0)->after('ai_reconciled_at');

            $table->index(['tenant_id', 'invoice_kind', 'status'], 'platform_invoices_tenant_kind_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', function (Blueprint $table): void {
            $table->dropIndex('platform_invoices_tenant_kind_status_idx');
            $table->dropColumn([
                'invoice_kind',
                'ai_cutoff_at',
                'ai_reconciled_at',
                'ai_settlement_version',
            ]);
        });
    }
};

