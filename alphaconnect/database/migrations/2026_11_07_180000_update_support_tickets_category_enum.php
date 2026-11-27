<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('support_tickets')) {
            DB::statement("ALTER TABLE `support_tickets` MODIFY `category` ENUM('connectivity','billing','equipment','installation','hotspot','pppoe','voucher','other') NOT NULL DEFAULT 'other'");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('support_tickets')) {
            DB::statement("ALTER TABLE `support_tickets` MODIFY `category` ENUM('connectivity','billing','equipment','hotspot','pppoe','voucher','other') NOT NULL DEFAULT 'other'");
        }
    }
};
