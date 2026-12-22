<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_accesses', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_accesses', 'validity_seconds')) {
                $table->unsignedInteger('validity_seconds')->nullable()->after('used_seconds');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('hotspot_accesses', 'time_policy')
            && DB::table('hotspot_accesses')->where('time_policy', 'cumulative')->exists()) {
            throw new RuntimeException('Cannot remove cumulative validity snapshots while cumulative accesses exist.');
        }

        Schema::table('hotspot_accesses', function (Blueprint $table) {
            if (Schema::hasColumn('hotspot_accesses', 'validity_seconds')) {
                $table->dropColumn('validity_seconds');
            }
        });
    }
};
