<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('invoice_number', 50)->unique();
            $table->date('billing_cycle_start');
            $table->date('billing_cycle_end');
            $table->date('invoice_date');
            $table->date('due_date');
            $table->decimal('base_amount_usd', 10, 2);
            $table->decimal('exchange_rate', 10, 4);
            $table->string('fx_provider', 50)->default('ExchangeRateAPI');
            $table->timestamp('fx_timestamp')->nullable();
            $table->decimal('total_amount_kes', 12, 2);
            $table->enum('status', ['pending', 'complete', 'cancelled'])->default('pending');
            $table->timestamp('sms_notified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('platform_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_invoice_id')->constrained('platform_invoices')->onDelete('cascade');
            $table->enum('service_type', [
                'license',
                'carrier_transport',
                'service_fee',
                'customer_support',
                'software_update',
                'custom'
            ])->default('license');
            $table->string('description', 255);
            $table->enum('currency', ['USD', 'KES'])->default('USD');
            $table->decimal('base_amount', 10, 2)->default(0.00);
            $table->decimal('exchange_rate', 10, 4)->default(1.0000);
            $table->decimal('amount_kes', 12, 2)->default(0.00);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_invoice_items');
        Schema::dropIfExists('platform_invoices');
    }
};
