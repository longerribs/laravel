<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            $table->timestamp('sms_expiry_notified_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            $table->dropColumn('sms_expiry_notified_at');
        });
    }
};
