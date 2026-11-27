<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_frequent_questions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_scope', 64);
            $table->char('question_hash', 64);
            $table->string('question', 240);
            $table->unsignedBigInteger('ask_count')->default(1);
            $table->timestamp('last_asked_at');
            $table->timestamps();
            $table->unique(['tenant_scope', 'question_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_frequent_questions');
    }
};