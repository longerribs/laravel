<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add application-owned RouterOS connection and HotSpot profile metadata.
     *
     * These fields describe how AlphaConnect reaches a router and which
     * RouterOS HotSpot server belongs to a site. They do not alter FreeRADIUS.
     */
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table): void {
            $table->string('api_username', 100)->nullable()->after('api_port');
            $table->boolean('api_ssl')->default(false)->after('api_username');
        });

        Schema::table('hotspot_sites', function (Blueprint $table): void {
            $table->string('hotspot_server_name', 100)->nullable()->after('nas_identifier');
        });
    }

    /**
     * Remove only the application metadata introduced by this migration.
     */
    public function down(): void
    {
        Schema::table('hotspot_sites', function (Blueprint $table): void {
            $table->dropColumn('hotspot_server_name');
        });

        Schema::table('routers', function (Blueprint $table): void {
            $table->dropColumn(['api_username', 'api_ssl']);
        });
    }
};
