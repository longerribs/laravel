<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hotspot_vouchers')) {
            Schema::create('hotspot_vouchers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->foreignId('plan_id')->constrained('plans')->onDelete('cascade');
                $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('router_id')->nullable()->constrained('routers')->nullOnDelete();
                $table->string('code', 32)->unique();
                $table->string('prefix', 6)->nullable();
                $table->decimal('price', 12, 2);
                $table->enum('status', ['unused', 'used', 'expired', 'errored'])->default('unused');
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->unsignedBigInteger('data_limit_mb')->nullable();
                $table->unsignedBigInteger('used_by_customer_id')->nullable();
                $table->string('used_by_phone', 30)->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status']);
                $table->index(['plan_id', 'status']);
            });

            return;
        }

        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_vouchers', 'agent_id')) {
                $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete()->after('plan_id');
            }

            if (! Schema::hasColumn('hotspot_vouchers', 'prefix')) {
                $table->string('prefix', 6)->nullable()->after('code');
            }

            if (! Schema::hasColumn('hotspot_vouchers', 'used_by_customer_id')) {
                $table->unsignedBigInteger('used_by_customer_id')->nullable()->after('data_limit_mb');
            }

            if (! Schema::hasColumn('hotspot_vouchers', 'issued_at')) {
                $table->timestamp('issued_at')->nullable()->after('used_by_phone');
            }

            if (! Schema::hasIndex('hotspot_vouchers', ['tenant_id', 'status'])) {
                $table->index(['tenant_id', 'status']);
            }

            if (! Schema::hasIndex('hotspot_vouchers', ['plan_id', 'status'])) {
                $table->index(['plan_id', 'status']);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_vouchers');
    }
};
