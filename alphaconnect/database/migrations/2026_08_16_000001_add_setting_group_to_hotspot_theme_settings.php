<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hotspot_theme_settings')) {
            return;
        }

        if (!Schema::hasColumn('hotspot_theme_settings', 'setting_group')) {
            Schema::table('hotspot_theme_settings', function (Blueprint $table) {
                $table->string('setting_group', 50)->default('general')->after('setting_value');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotspot_theme_settings') && Schema::hasColumn('hotspot_theme_settings', 'setting_group')) {
            Schema::table('hotspot_theme_settings', function (Blueprint $table) {
                $table->dropColumn('setting_group');
            });
        }
    }
};
