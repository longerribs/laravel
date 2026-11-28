<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->decimal('ai_monthly_budget_ceiling_kes', 10, 2)->default(2000.00)->after('currency');
            $table->decimal('ai_pricing_multiplier', 5, 4)->default(1.0000)->after('ai_monthly_budget_ceiling_kes');
            $table->unsignedSmallInteger('ai_free_tier_credits')->default(20)->after('ai_pricing_multiplier');
            $table->boolean('ai_metered_billing_enabled')->default(true)->after('ai_free_tier_credits');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'ai_monthly_budget_ceiling_kes',
                'ai_pricing_multiplier',
                'ai_free_tier_credits',
                'ai_metered_billing_enabled',
            ]);
        });
    }
};

