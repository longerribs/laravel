<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trans_actions_ke', function (Blueprint $table) {
            if (! Schema::hasColumn('trans_actions_ke', 'tenant_id')) {
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete()->after('id');
                $table->index('tenant_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trans_actions_ke', function (Blueprint $table) {
            if (Schema::hasColumn('trans_actions_ke', 'tenant_id')) {
                $table->dropConstrainedForeignId('tenant_id');
            }
        });
    }
};
