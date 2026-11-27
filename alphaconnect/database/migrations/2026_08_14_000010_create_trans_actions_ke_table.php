<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trans_actions_ke', function (Blueprint $table) {
            $table->bigIncrements('id');

            // link to application-level customer where applicable (use `customer_id` to match other tables)
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();

            $table->string('transaction_type', 50)->nullable();

            $table->string('trans_id', 100)->nullable();
            $table->string('mpesa_receipt_number', 100)->nullable();

            $table->dateTime('trans_time')->nullable();
            $table->decimal('trans_amount', 12, 2)->default(0.00);

            $table->string('business_short_code', 30)->nullable();
            $table->string('bill_ref_number', 100)->nullable();
            $table->string('invoice_number', 100)->nullable();

            $table->decimal('org_account_balance', 12, 2)->nullable();
            $table->string('third_party_trans_id', 100)->nullable();

            $table->string('msisdn', 20)->nullable();
            $table->string('first_name', 100)->nullable();
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();

            $table->enum('status', ['pending','completed','failed','reversed','cancelled'])->default('pending');

            $table->timestamps();

            $table->unique('mpesa_receipt_number', 'uk_mpesa_receipt');
            $table->unique('trans_id', 'uk_trans_id');

            $table->index('customer_id', 'idx_customer_id');
            $table->index('msisdn', 'idx_msisdn');
            $table->index('status', 'idx_status');
            $table->index('transaction_type', 'idx_transaction_type');
            $table->index('created_at', 'idx_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trans_actions_ke');
    }
};
