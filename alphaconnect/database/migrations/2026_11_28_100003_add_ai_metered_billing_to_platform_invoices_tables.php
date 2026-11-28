<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE platform_invoice_items MODIFY COLUMN service_type ENUM('license', 'carrier_transport', 'service_fee', 'customer_support', 'software_update', 'custom', 'elara_ai') DEFAULT 'license'");
        }

        Schema::table('platform_invoice_items', function (Blueprint $table) {
            $table->json('metadata')->nullable()->after('amount_kes');
            $table->foreignId('ai_tenant_monthly_usage_id')->nullable()->constrained('ai_tenant_monthly_usage')->nullOnDelete()->after('metadata');
        });

        Schema::table('platform_invoices', function (Blueprint $table) {
            $table->decimal('ai_metered_amount_kes', 12, 2)->default(0.00)->after('total_amount_kes');
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', function (Blueprint $table) {
            $table->dropColumn('ai_metered_amount_kes');
        });

        Schema::table('platform_invoice_items', function (Blueprint $table) {
            $table->dropForeign(['ai_tenant_monthly_usage_id']);
            $table->dropColumn(['ai_tenant_monthly_usage_id', 'metadata']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE platform_invoice_items MODIFY COLUMN service_type ENUM('license', 'carrier_transport', 'service_fee', 'customer_support', 'software_update', 'custom') DEFAULT 'license'");
        }
    }
};

