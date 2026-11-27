<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotspot_theme_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('theme_id')->constrained('hotspot_themes')->onDelete('cascade');
            $table->string('setting_key', 100);
            $table->text('setting_value')->nullable();
            $table->string('setting_group', 50)->default('general');
            $table->timestamps();

            $table->unique(['theme_id', 'setting_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_theme_settings');
    }
};
