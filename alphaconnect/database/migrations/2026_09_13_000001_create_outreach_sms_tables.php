<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for the Outreach SMS module.
     * Merges Clayon SMS tables into the multi-tenant AlphaConnect schema.
     */
    public function up(): void
    {
        // 1. Tenant SMS Wallets (Unit balances)
        if (!Schema::hasTable('sms_wallets')) {
            Schema::create('sms_wallets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade')->unique();
                $table->decimal('balance_units', 14, 4)->default(0.0000);
                $table->decimal('reserved_units', 14, 4)->default(0.0000);
                $table->timestamps();
            });
        }

        // 2. Tenant SMS Wallet Ledger (Audit trail for credits, debits, reserves, refunds)
        if (!Schema::hasTable('sms_wallet_ledger')) {
            Schema::create('sms_wallet_ledger', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->enum('entry_type', ['credit', 'debit', 'reserved', 'refund']);
                $table->decimal('units', 14, 4);
                $table->string('reference', 128)->nullable()->index();
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }

        // 3. Tenant API Keys (TalkSasa credentials per tenant)
        if (!Schema::hasTable('sms_api_keys')) {
            Schema::create('sms_api_keys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->string('key_name', 100)->default('Default TalkSasa Key');
                $table->text('api_key');
                $table->string('provider', 50)->default('talksasa');
                $table->enum('status', ['active', 'revoked'])->default('active');
                $table->timestamps();
            });
        }

        // 4. SMS Requests (Outbox & individual SMS dispatch records)
        if (!Schema::hasTable('sms_requests')) {
            Schema::create('sms_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('request_reference', 64)->unique();
                $table->string('recipient', 32)->index();
                $table->text('message');
                $table->string('sender_id', 32)->default('TALKSASA');
                $table->unsignedInteger('estimated_segments')->default(1);
                $table->decimal('estimated_cost', 10, 4)->default(1.0000);
                $table->decimal('final_cost', 10, 4)->nullable();
                $table->string('provider_message_id', 128)->nullable()->index();
                $table->enum('status', ['pending', 'accepted', 'completed', 'failed'])->default('pending')->index();
                $table->string('delivery_status', 32)->default('pending')->index();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();
            });
        }

        // 5. SMS Send Attempts (Provider retry log)
        if (!Schema::hasTable('sms_attempts')) {
            Schema::create('sms_attempts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sms_request_id')->constrained('sms_requests')->onDelete('cascade');
                $table->unsignedInteger('attempt_no')->default(1);
                $table->longText('provider_request_payload')->nullable();
                $table->longText('provider_response_payload')->nullable();
                $table->integer('http_code')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('sent_at')->useCurrent();
                $table->timestamps();
            });
        }

        // 6. SMS Delivery Reports (TalkSasa DLR webhooks)
        if (!Schema::hasTable('sms_delivery_reports')) {
            Schema::create('sms_delivery_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sms_request_id')->constrained('sms_requests')->onDelete('cascade');
                $table->string('provider_message_id', 128)->nullable()->index();
                $table->string('status', 64)->index();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->text('failure_reason')->nullable();
                $table->longText('raw_payload')->nullable();
                $table->timestamps();
            });
        }

        // 7. SMS Provider Raw Logs
        if (!Schema::hasTable('sms_provider_logs')) {
            Schema::create('sms_provider_logs', function (Blueprint $table) {
                $table->id();
                $table->string('provider_message_id', 128)->nullable()->index();
                $table->foreignId('sms_request_id')->nullable()->constrained('sms_requests')->nullOnDelete();
                $table->string('sender_name', 64)->nullable();
                $table->string('recipient', 32)->nullable();
                $table->unsignedInteger('sms_count')->default(1);
                $table->longText('raw_payload')->nullable();
                $table->timestamps();
            });
        }

        // 8. SMS Topup Transactions (M-Pesa STK push for unit purchases)
        if (!Schema::hasTable('sms_topup_transactions')) {
            Schema::create('sms_topup_transactions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->string('merchant_request_id', 64)->nullable()->index();
                $table->string('checkout_request_id', 64)->nullable()->index();
                $table->string('phone', 32);
                $table->decimal('amount', 10, 2);
                $table->decimal('units_credited', 14, 4)->default(0.0000);
                $table->string('mpesa_receipt_number', 64)->nullable()->index();
                $table->enum('status', ['pending', 'completed', 'failed'])->default('pending')->index();
                $table->string('markup_type', 32)->nullable()->default('percentage');
                $table->decimal('markup_value', 8, 2)->default(25.00);
                $table->longText('callback_payload')->nullable();
                $table->timestamps();
            });
        }

        // 9. SMS Tenant Settings & Pricing Defaults
        if (!Schema::hasTable('sms_settings')) {
            Schema::create('sms_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade')->unique();
                $table->string('default_sender_id', 32)->default('TALKSASA');
                $table->decimal('units_per_kes', 8, 4)->default(2.0000);
                $table->enum('markup_type', ['percentage', 'fixed'])->default('percentage');
                $table->decimal('markup_value', 8, 2)->default(25.00);
                $table->decimal('min_topup', 10, 2)->default(100.00);
                $table->boolean('auto_notify_subscription_expiry')->default(false);
                $table->boolean('auto_notify_payment_received')->default(false);
                $table->json('settings')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sms_settings');
        Schema::dropIfExists('sms_topup_transactions');
        Schema::dropIfExists('sms_provider_logs');
        Schema::dropIfExists('sms_delivery_reports');
        Schema::dropIfExists('sms_attempts');
        Schema::dropIfExists('sms_requests');
        Schema::dropIfExists('sms_api_keys');
        Schema::dropIfExists('sms_wallet_ledger');
        Schema::dropIfExists('sms_wallets');
    }
};
