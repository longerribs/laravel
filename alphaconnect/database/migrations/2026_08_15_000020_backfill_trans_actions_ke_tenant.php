<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Set tenant_id on trans_actions_ke from customers.tenant_id where possible,
        // otherwise default to tenant id 1.
        DB::statement(<<<'SQL'
            UPDATE trans_actions_ke t
            LEFT JOIN customers c ON c.id = t.customer_id
            SET t.tenant_id = COALESCE(c.tenant_id, 1)
            WHERE t.tenant_id IS NULL;
        SQL
        );
    }

    public function down(): void
    {
        // no-op: do not remove tenant_id values
    }
};
