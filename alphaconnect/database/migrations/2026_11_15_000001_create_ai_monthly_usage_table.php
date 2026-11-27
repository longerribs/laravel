<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_monthly_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('month_key', 7);
            $table->unsignedSmallInteger('message_count')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'month_key']);
        });

        Schema::table('ai_messages', function (Blueprint $table) {
            $table->index('created_at', 'ai_messages_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table) {
            $table->dropIndex('ai_messages_created_at_index');
        });

        Schema::dropIfExists('ai_monthly_usage');
    }
};