<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('name', 100);
            $table->enum('access_type', ['pppoe', 'hotspot', 'both'])->default('pppoe');
            $table->integer('speed_download_mbps')->default(5);
            $table->integer('speed_upload_mbps')->default(5);
            $table->string('mikrotik_rate_limit', 50)->nullable();
            $table->unsignedBigInteger('data_limit_mb')->nullable();
            $table->decimal('price', 12, 2);
            $table->enum('billing_cycle', ['hourly', 'daily', 'weekly', 'monthly', 'custom'])->default('monthly');
            $table->integer('duration_hours')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
