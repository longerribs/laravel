<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_license_payments', function (Blueprint $table) {
            // STK Push correlation IDs (for Daraja callback matching)
            $table->string('checkout_request_id', 100)->nullable()->unique()->after('phone_number');
            $table->string('merchant_request_id', 100)->nullable()->after('checkout_request_id');
            $table->json('callback_payload')->nullable()->after('merchant_request_id');
            $table->string('provider_result_code', 10)->nullable()->after('callback_payload');
            $table->text('provider_result_desc')->nullable()->after('provider_result_code');

            $table->index('checkout_request_id');
        });

        // Change status default to 'pending' for STK push flow (was 'completed')
        Schema::table('platform_license_payments', function (Blueprint $table) {
            $table->enum('status', ['pending', 'completed', 'failed', 'refunded', 'cancelled'])->default('pending')->change();
        });
    }

    public function down(): void
    {
        Schema::table('platform_license_payments', function (Blueprint $table) {
            $table->dropColumn([
                'checkout_request_id',
                'merchant_request_id',
                'callback_payload',
                'provider_result_code',
                'provider_result_desc',
            ]);
        });
    }
};
