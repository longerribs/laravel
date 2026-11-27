<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Support Tickets & Ticket Replies
 * Centipid Billing: Open, triage, communicate, resolve, and report on subscriber support work.
 * @see https://docs.centipidbilling.com/subscribers/tickets.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('set null');

            // Ticket identity
            $table->string('ticket_number', 30)->unique(); // e.g. TKT-2026-001
            $table->string('subject', 200);
            $table->text('description');

            // Centipid ticket states: open → in_progress → waiting → resolved → closed
            $table->enum('status', ['open', 'in_progress', 'waiting', 'resolved', 'closed'])->default('open');
            $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
            $table->enum('category', ['connectivity', 'billing', 'equipment', 'installation', 'hotspot', 'pppoe', 'voucher', 'other'])->default('other');

            // Assignment & resolution
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['customer_id', 'status']);
        });

        Schema::create('ticket_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->text('body');
            $table->boolean('is_internal')->default(false); // internal note vs subscriber-visible reply
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_replies');
        Schema::dropIfExists('support_tickets');
    }
};
