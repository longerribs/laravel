<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('radius_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('cascade');
            $table->foreignId('network_service_id')->constrained('network_services')->onDelete('cascade');
            $table->string('username', 150);
            $table->string('radius_group', 100)->nullable();
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'username']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radius_identities');
    }
};
