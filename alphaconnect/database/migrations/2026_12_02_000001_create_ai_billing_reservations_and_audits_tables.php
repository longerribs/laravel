<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('month_key', 7);
            $table->string('tier', 16);
            $table->string('status', 16)->default('pending');
            $table->decimal('reserved_cost_kes', 12, 2)->default(0.00);
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['tenant_id', 'month_key', 'status', 'expires_at'], 'ai_reservations_active_index');
        });

        Schema::create('ai_billing_setting_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('before_values');
            $table->json('after_values');
            $table->timestamps();

            $table->index(['tenant_id', 'created_at'], 'ai_billing_audits_tenant_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_billing_setting_audits');
        Schema::dropIfExists('ai_usage_reservations');
    }
};