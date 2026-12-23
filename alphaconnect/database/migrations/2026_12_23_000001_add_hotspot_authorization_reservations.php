<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_accesses', 'authorization_reservation_id')) {
                $table->string('authorization_reservation_id', 36)->nullable()->unique();
            }
            if (! Schema::hasColumn('hotspot_accesses', 'authorization_reserved_at')) {
                $table->timestamp('authorization_reserved_at', 6)->nullable();
            }
            if (! Schema::hasColumn('hotspot_accesses', 'authorization_reservation_expires_at')) {
                $table->timestamp('authorization_reservation_expires_at', 6)->nullable();
            }
            if (! Schema::hasColumn('hotspot_accesses', 'authorization_reservation_nas_ip')) {
                $table->string('authorization_reservation_nas_ip', 45)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            if (Schema::hasColumn('hotspot_accesses', 'authorization_reservation_id')) {
                $table->dropUnique(['authorization_reservation_id']);
                $table->dropColumn('authorization_reservation_id');
            }
            foreach ([
                'authorization_reserved_at',
                'authorization_reservation_expires_at',
                'authorization_reservation_nas_ip',
            ] as $column) {
                if (Schema::hasColumn('hotspot_accesses', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
