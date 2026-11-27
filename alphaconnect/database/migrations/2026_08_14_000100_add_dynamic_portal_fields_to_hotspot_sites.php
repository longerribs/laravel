<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_sites', function (Blueprint $table) {
            $table->string('brand_name', 150)->nullable()->after('name');
            $table->string('contact_phone', 50)->nullable()->after('brand_name');
            $table->text('custom_css')->nullable()->after('contact_phone');
            $table->enum('portal_mode', ['live', 'static', 'preview'])->default('live')->after('custom_css');
            $table->json('config_overrides')->nullable()->after('portal_mode');
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_sites', function (Blueprint $table) {
            $table->dropColumn(['brand_name', 'contact_phone', 'custom_css', 'portal_mode', 'config_overrides']);
        });
    }
};
