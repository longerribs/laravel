<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expenses Table
 * Centipid Billing: Record and maintain operational expenses for reporting.
 * @see https://docs.centipidbilling.com/billing/expenses.md
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('amount', 12, 2);

            // Centipid expense categories (operational ISP expenses)
            $table->enum('category', [
                'infrastructure',   // Fiber cables, towers, poles
                'equipment',        // Routers, modems, ONTs, CPEs
                'bandwidth',        // Upstream bandwidth costs
                'personnel',        // Staff salaries, allowances
                'rent',             // Office/PoP rent
                'utilities',        // Power, electricity
                'transport',        // Field technician transport
                'marketing',        // Advertising, promotions
                'software',         // Subscriptions, licenses
                'other',
            ])->default('other');

            $table->date('expense_date');
            $table->string('receipt_ref', 100)->nullable();  // Receipt/invoice reference
            $table->foreignId('recorded_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();

            $table->index(['tenant_id', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
