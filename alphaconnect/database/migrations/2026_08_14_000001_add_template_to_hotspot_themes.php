<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_themes', function (Blueprint $table) {
            $table->string('template', 50)->default('aurora')->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_themes', function (Blueprint $table) {
            $table->dropColumn('template');
        });
    }
};
