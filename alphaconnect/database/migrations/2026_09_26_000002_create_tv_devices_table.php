<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('tv_devices')) {
            Schema::create('tv_devices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->onDelete('cascade');
                $table->foreignId('site_id')->nullable()->constrained('hotspot_sites')->onDelete('set null');
                $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('set null');
                $table->foreignId('plan_id')->nullable()->constrained('plans')->onDelete('set null');
                $table->foreignId('hotspot_access_id')->nullable()->constrained('hotspot_accesses')->onDelete('set null');
                $table->foreignId('transaction_id')->nullable()->constrained('trans_actions_ke')->onDelete('set null');
                $table->string('mac_address', 32)->index();
                $table->string('device_name', 100)->nullable();
                $table->string('phone_number', 30)->nullable();
                $table->enum('status', ['pending', 'active', 'expired', 'revoked'])->default('pending');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tv_devices');
    }
};
