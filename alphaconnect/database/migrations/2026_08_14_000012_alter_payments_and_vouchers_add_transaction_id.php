<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'transaction_id')) {
                $table->foreignId('transaction_id')->nullable()->constrained('trans_actions_ke')->nullOnDelete()->after('transaction_ref');
            }
        });

        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_vouchers', 'transaction_id')) {
                $table->foreignId('transaction_id')->nullable()->constrained('trans_actions_ke')->nullOnDelete()->after('used_by_phone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'transaction_id')) {
                $table->dropConstrainedForeignId('transaction_id');
            }
        });

        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('hotspot_vouchers', 'transaction_id')) {
                $table->dropConstrainedForeignId('transaction_id');
            }
        });
    }
};
