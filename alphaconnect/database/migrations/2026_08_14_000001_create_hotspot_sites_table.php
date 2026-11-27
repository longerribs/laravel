<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotspot_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('portal_id')->nullable()->constrained('hotspot_portals')->onDelete('set null');
            $table->foreignId('router_id')->nullable()->constrained('routers')->onDelete('set null');
            $table->string('site_code', 60)->unique();
            $table->string('name', 150);
            $table->string('nas_identifier', 150)->nullable(); // application-level NAS identifier (e.g. nas.nasname)
            $table->string('public_portal_url')->nullable();
            $table->foreignId('active_theme_id')->nullable()->constrained('hotspot_themes')->onDelete('set null');
            $table->enum('status', ['active','inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotspot_sites');
    }
};
