<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_settings') && !Schema::hasColumn('sms_settings', 'auto_notify_invoice')) {
            Schema::table('sms_settings', function (Blueprint $table) {
                $table->boolean('auto_notify_invoice')->default(false)->after('auto_notify_payment_received');
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'invoice_sms_queued_at')) {
                    $table->timestamp('invoice_sms_queued_at')->nullable();
                }
                if (!Schema::hasColumn('invoices', 'overdue_sms_queued_at')) {
                    $table->timestamp('overdue_sms_queued_at')->nullable();
                }
                if (!Schema::hasColumn('invoices', 'payment_sms_queued_at')) {
                    $table->timestamp('payment_sms_queued_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                foreach (['invoice_sms_queued_at', 'overdue_sms_queued_at', 'payment_sms_queued_at'] as $column) {
                    if (Schema::hasColumn('invoices', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('sms_settings') && Schema::hasColumn('sms_settings', 'auto_notify_invoice')) {
            Schema::table('sms_settings', function (Blueprint $table) {
                $table->dropColumn('auto_notify_invoice');
            });
        }
    }
};