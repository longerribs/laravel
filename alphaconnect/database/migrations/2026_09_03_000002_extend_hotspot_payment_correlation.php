<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trans_actions_ke', function (Blueprint $table) {
            if (! Schema::hasColumn('trans_actions_ke', 'checkout_request_id')) {
                $table->string('checkout_request_id', 100)->nullable()->after('trans_id');
            }
            if (! Schema::hasColumn('trans_actions_ke', 'merchant_request_id')) {
                $table->string('merchant_request_id', 100)->nullable()->after('checkout_request_id');
            }
            if (! Schema::hasColumn('trans_actions_ke', 'provider_result_code')) {
                $table->integer('provider_result_code')->nullable()->after('status');
            }
            if (! Schema::hasColumn('trans_actions_ke', 'provider_result_desc')) {
                $table->string('provider_result_desc', 255)->nullable()->after('provider_result_code');
            }
            if (! Schema::hasColumn('trans_actions_ke', 'callback_payload')) {
                $table->longText('callback_payload')->nullable()->after('provider_result_desc');
            }
            if (! Schema::hasColumn('trans_actions_ke', 'plan_id')) {
                $table->foreignId('plan_id')->nullable()->after('customer_id')->constrained('plans')->nullOnDelete();
            }
            if (! Schema::hasColumn('trans_actions_ke', 'site_id')) {
                $table->foreignId('site_id')->nullable()->after('plan_id')->constrained('hotspot_sites')->nullOnDelete();
            }
            if (! Schema::hasColumn('trans_actions_ke', 'router_id')) {
                $table->foreignId('router_id')->nullable()->after('site_id')->constrained('routers')->nullOnDelete();
            }
            if (! Schema::hasColumn('trans_actions_ke', 'hotspot_access_id')) {
                $table->foreignId('hotspot_access_id')->nullable()->after('router_id')->constrained('hotspot_accesses')->nullOnDelete();
            }
        });

        // Add index on checkout_request_id if column exists
        if (Schema::hasColumn('trans_actions_ke', 'checkout_request_id')) {
            Schema::table('trans_actions_ke', function (Blueprint $table) {
                $table->index('checkout_request_id', 'idx_checkout_request_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('trans_actions_ke', function (Blueprint $table) {
            if (Schema::hasColumn('trans_actions_ke', 'checkout_request_id')) {
                $table->dropIndex('idx_checkout_request_id');
                $table->dropColumn('checkout_request_id');
            }
            if (Schema::hasColumn('trans_actions_ke', 'merchant_request_id')) {
                $table->dropColumn('merchant_request_id');
            }
            if (Schema::hasColumn('trans_actions_ke', 'provider_result_code')) {
                $table->dropColumn('provider_result_code');
            }
            if (Schema::hasColumn('trans_actions_ke', 'provider_result_desc')) {
                $table->dropColumn('provider_result_desc');
            }
            if (Schema::hasColumn('trans_actions_ke', 'callback_payload')) {
                $table->dropColumn('callback_payload');
            }
            if (Schema::hasColumn('trans_actions_ke', 'plan_id')) {
                $table->dropConstrainedForeignId('plan_id');
            }
            if (Schema::hasColumn('trans_actions_ke', 'site_id')) {
                $table->dropConstrainedForeignId('site_id');
            }
            if (Schema::hasColumn('trans_actions_ke', 'router_id')) {
                $table->dropConstrainedForeignId('router_id');
            }
            if (Schema::hasColumn('trans_actions_ke', 'hotspot_access_id')) {
                $table->dropConstrainedForeignId('hotspot_access_id');
            }
        });
    }
};
