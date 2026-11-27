<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (!Schema::hasColumn('plans', 'shared_users')) {
                $table->unsignedSmallInteger('shared_users')->default(1)->after('access_type');
            }
        });

        // Change access_type to VARCHAR(30) to support 'tv', 'hotspot', 'pppoe', 'both' cleanly
        try {
            DB::statement("ALTER TABLE `plans` MODIFY COLUMN `access_type` VARCHAR(30) NOT NULL DEFAULT 'hotspot'");
        } catch (\Throwable $e) {
            // Fallback for sqlite/testing
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (Schema::hasColumn('plans', 'shared_users')) {
                $table->dropColumn('shared_users');
            }
        });
    }
};
