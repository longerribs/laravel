<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_tenant_monthly_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('month_key', 7);
            $table->unsignedSmallInteger('free_credits_used')->default(0);
            $table->unsignedInteger('metered_queries_count')->default(0);
            $table->unsignedBigInteger('prompt_tokens')->default(0);
            $table->unsignedBigInteger('completion_tokens')->default(0);
            $table->unsignedBigInteger('total_tokens')->default(0);
            $table->decimal('total_cost_usd', 10, 6)->default(0.000000);
            $table->decimal('total_cost_kes', 12, 2)->default(0.00);
            $table->boolean('is_invoiced')->default(false);
            $table->foreignId('platform_invoice_id')->nullable()->constrained('platform_invoices')->nullOnDelete();
            $table->timestamp('invoiced_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'month_key']);
            $table->index(['tenant_id', 'is_invoiced']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tenant_monthly_usage');
    }
};

