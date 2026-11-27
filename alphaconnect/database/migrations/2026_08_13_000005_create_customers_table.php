<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('account_number', 50);
            $table->string('name', 150);
            $table->string('email', 150)->nullable();
            $table->string('phone', 30);
            $table->string('id_number', 50)->nullable();
            $table->text('address')->nullable();
            $table->enum('connection_type', ['pppoe', 'hotspot', 'both'])->default('pppoe');
            $table->enum('status', ['pending', 'active', 'suspended', 'terminated'])->default('pending');
            $table->timestamps();

            $table->unique(['tenant_id', 'account_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
