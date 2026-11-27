<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leads Table
 * Centipid Billing: Track prospects through the sales pipeline
 * and convert verified leads into subscribers.
 * @see https://docs.centipidbilling.com/subscribers/leads.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            // Identity & Contact
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->string('id_number', 50)->nullable();

            // Sales Pipeline
            // Centipid pipeline stages: new → contacted → interested → quoted → converted → lost
            $table->enum('stage', ['new', 'contacted', 'interested', 'quoted', 'converted', 'lost'])->default('new');
            $table->enum('preferred_connection_type', ['pppoe', 'hotspot'])->nullable();
            $table->foreignId('interested_plan_id')->nullable()->constrained('plans')->onDelete('set null');

            // Conversion
            $table->foreignId('converted_customer_id')->nullable()->constrained('customers')->onDelete('set null');
            $table->timestamp('converted_at')->nullable();

            // Notes & Source
            $table->text('notes')->nullable();
            $table->string('source', 80)->nullable(); // e.g. referral, walk-in, online, call
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
