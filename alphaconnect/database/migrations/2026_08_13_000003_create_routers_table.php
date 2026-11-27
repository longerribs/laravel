<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('name', 100);
            $table->string('hostname')->nullable();
            $table->string('management_ip', 45)->nullable();
            $table->string('vendor', 50)->default('mikrotik');
            $table->string('platform', 50)->default('routeros');
            $table->integer('api_port')->default(8728);
            $table->text('secret_key')->nullable();
            $table->enum('status', ['pending', 'online', 'offline', 'disabled'])->default('pending');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routers');
    }
};
