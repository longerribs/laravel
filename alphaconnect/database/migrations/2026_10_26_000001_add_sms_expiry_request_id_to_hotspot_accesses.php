<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            $table->foreignId('sms_expiry_sms_request_id')
                ->nullable()
                ->after('sms_expiry_notified_at')
                ->constrained('sms_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_expiry_sms_request_id');
        });
    }
};
