<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_vouchers', 'send_sms')) {
                $table->boolean('send_sms')->default(true)->after('prefix');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('hotspot_vouchers', 'send_sms')) {
                $table->dropColumn('send_sms');
            }
        });
    }
};
