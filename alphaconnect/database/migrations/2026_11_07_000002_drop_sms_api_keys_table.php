<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Drops the legacy sms_api_keys table as TalkSasa credentials are
     * universally managed via environment/config for all SaaS tenants.
     */
    public function up(): void
    {
        Schema::dropIfExists('sms_api_keys');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('sms_api_keys')) {
            Schema::create('sms_api_keys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->string('key_name', 100)->default('Default TalkSasa Key');
                $table->text('api_key');
                $table->string('provider', 50)->default('talksasa');
                $table->enum('status', ['active', 'revoked'])->default('active');
                $table->timestamps();
            });
        }
    }
};

