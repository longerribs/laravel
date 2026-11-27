<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_license_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('platform_invoice_id')->constrained('platform_invoices')->onDelete('cascade');
            $table->decimal('amount_kes', 12, 2);
            $table->enum('payment_method', ['mpesa', 'cash', 'card', 'bank_transfer', 'demo'])->default('mpesa');
            $table->string('transaction_ref', 100)->unique();
            $table->string('mpesa_receipt_number', 100)->nullable();
            $table->string('phone_number', 30)->nullable();
            $table->enum('status', ['pending', 'completed', 'failed', 'refunded'])->default('completed');
            $table->timestamp('paid_at')->useCurrent();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_license_payments');
    }
};
