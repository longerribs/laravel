<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotspot_themes', function (Blueprint $table) {
            $table->string('layout', 50)->default('classic')->after('template');
            $table->enum('status', ['active', 'inactive'])->default('active')->after('layout');
            $table->boolean('is_default')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('hotspot_themes', function (Blueprint $table) {
            $table->dropColumn(['layout', 'status', 'is_default']);
        });
    }
};
