<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotspot_accesses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            // optional link to customer (if the purchaser is an existing customer)
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();

            // the site/router where access will be used
            $table->foreignId('site_id')->nullable()->constrained('hotspot_sites')->nullOnDelete();
            $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();

            // purchased plan (commercial package)
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();

            // optional voucher code if used
            $table->foreignId('voucher_id')->nullable()->constrained('hotspot_vouchers')->nullOnDelete();

            // link to financial transaction
            $table->foreignId('transaction_id')->nullable()->constrained('trans_actions_ke')->nullOnDelete();

            $table->string('username', 150)->nullable(); // radius username created/updated for access
            $table->string('msisdn', 20)->nullable();

            $table->enum('access_type', ['voucher','mpesa','manual','promo','existing'])->default('mpesa');
            $table->enum('status', ['pending','active','expired','cancelled','failed'])->default('pending');

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('data_limit_mb')->nullable();

            $table->text('meta')->nullable();

            $table->timestamps();

            $table->index(['tenant_id','status']);
            $table->index(['customer_id']);
            $table->index(['transaction_id']);
            $table->index(['username']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_accesses');
    }
};
