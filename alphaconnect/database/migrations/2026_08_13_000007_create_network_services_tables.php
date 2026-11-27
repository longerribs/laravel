<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Generic network_services abstraction
        Schema::create('network_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            $table->foreignId('subscription_id')->constrained('subscriptions')->onDelete('cascade');
            $table->foreignId('router_id')->nullable()->constrained('routers')->onDelete('set null');
            $table->enum('access_type', ['pppoe', 'hotspot'])->default('pppoe');
            $table->enum('status', ['pending', 'active', 'suspended', 'disabled', 'terminated'])->default('pending');
            $table->enum('provision_status', ['pending', 'provisioning', 'provisioned', 'failed', 'deprovisioning'])->default('pending');
            $table->timestamps();
        });

        // 2. PPPoE specific configuration
        Schema::create('pppoe_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('network_service_id')->unique()->constrained('network_services')->onDelete('cascade');
            $table->string('username', 150);
            $table->text('password_encrypted');
            $table->string('service_name', 100)->nullable();
            $table->string('static_ip', 45)->nullable();
            $table->string('mac_address', 17)->nullable();
            $table->string('radius_username', 150)->nullable();
            $table->timestamps();
        });

        // 3. Hotspot specific configuration
        Schema::create('hotspot_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('network_service_id')->unique()->constrained('network_services')->onDelete('cascade');
            $table->string('username', 150)->nullable();
            $table->text('password_encrypted')->nullable();
            $table->string('mac_address', 17)->nullable();
            $table->string('hotspot_profile', 100)->nullable();
            $table->string('voucher_code', 100)->nullable();
            $table->string('radius_username', 150)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // 4. Hotspot voucher pool lifecycle
        Schema::create('hotspot_vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('plan_id')->nullable()->constrained('plans')->onDelete('set null');
            $table->foreignId('router_id')->nullable()->constrained('routers')->onDelete('set null');
            $table->string('code', 100);
            $table->decimal('price', 10, 2)->default(0.00);
            $table->integer('duration_minutes')->default(60);
            $table->unsignedBigInteger('data_limit_mb')->nullable();
            $table->enum('status', ['available', 'used', 'expired', 'disabled'])->default('available');
            $table->string('used_by_phone', 30)->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_vouchers');
        Schema::dropIfExists('hotspot_services');
        Schema::dropIfExists('pppoe_services');
        Schema::dropIfExists('network_services');
    }
};
