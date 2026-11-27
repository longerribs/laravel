<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add 'provisioning' to hotspot_accesses.status enum and
     * a unique partial index on trans_actions_ke.checkout_request_id.
     */
    public function up(): void
    {
        // 1. Extend hotspot_accesses.status enum to include 'provisioning'
        //    MariaDB/MySQL ALTER TABLE MODIFY is required to change an enum.
        DB::statement("ALTER TABLE `hotspot_accesses`
            MODIFY COLUMN `status` ENUM('pending','provisioning','active','expired','cancelled','failed')
            NOT NULL DEFAULT 'pending'");

        // 2. Add encrypted_radius_password column to carry the one-time random
        //    RADIUS credential without exposing it through service return values.
        if (! Schema::hasColumn('hotspot_accesses', 'encrypted_radius_password')) {
            Schema::table('hotspot_accesses', function (Blueprint $table) {
                $table->text('encrypted_radius_password')->nullable()->after('meta');
            });
        }

        // 3. Add a unique index on checkout_request_id for non-null rows
        //    so duplicate callbacks cannot create two completed transactions.
        //    MariaDB supports partial indexes only through a normal unique index
        //    on a nullable column (NULL values are not compared as equal).
        Schema::table('trans_actions_ke', function (Blueprint $table) {
            if (! Schema::hasIndex('trans_actions_ke', 'uniq_checkout_request_id')) {
                try {
                    // Unique on nullable column: duplicate NULLs are allowed by MySQL/MariaDB
                    $table->unique('checkout_request_id', 'uniq_checkout_request_id');
                } catch (\Throwable) {
                    // If a non-unique index already exists, skip silently (handled by idx_checkout_request_id)
                }
            }
        });
    }

    public function down(): void
    {
        // Revert enum
        DB::statement("ALTER TABLE `hotspot_accesses`
            MODIFY COLUMN `status` ENUM('pending','active','expired','cancelled','failed')
            NOT NULL DEFAULT 'pending'");

        if (Schema::hasColumn('hotspot_accesses', 'encrypted_radius_password')) {
            Schema::table('hotspot_accesses', function (Blueprint $table) {
                $table->dropColumn('encrypted_radius_password');
            });
        }

        Schema::table('trans_actions_ke', function (Blueprint $table) {
            try {
                $table->dropUnique('uniq_checkout_request_id');
            } catch (\Throwable) {
                //
            }
        });
    }
};
