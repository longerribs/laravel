<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipment Inventory Table
 * Centipid Billing: Track routers, modems, ONTs, CPEs, cables, switches,
 * and other subscriber hardware.
 * @see https://docs.centipidbilling.com/network/equipment.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            // Equipment identity
            $table->string('name', 150);
            $table->string('serial_number', 100)->nullable()->unique();
            $table->string('mac_address', 17)->nullable(); // MAC for ONTs, CPEs

            // Centipid equipment types from docs
            $table->enum('type', [
                'router',       // MikroTik NAS / gateway
                'modem',        // DSL / cable modem
                'ont',          // Optical Network Terminal (fiber)
                'cpe',          // Customer Premises Equipment
                'switch',       // Network switch
                'cable',        // Fiber/coax cable run
                'access_point', // Wi-Fi AP
                'other',
            ])->default('other');

            $table->string('brand', 80)->nullable();   // e.g. MikroTik, Huawei, ZTE
            $table->string('model', 100)->nullable();  // e.g. hAP ax3, HG8310M

            // Assignment
            $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('set null');
            $table->foreignId('router_id')->nullable()->constrained('routers')->onDelete('set null'); // NAS it belongs to

            // Status & location
            $table->enum('status', ['available', 'deployed', 'faulty', 'retired'])->default('available');
            $table->string('location', 200)->nullable(); // Physical location / PoP

            // Financial
            $table->decimal('purchase_price', 10, 2)->nullable();
            $table->date('purchased_at')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_inventory');
    }
};
