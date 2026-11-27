<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'username')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('username', 50)->nullable()->after('account_number');
                $table->unique(['tenant_id', 'username']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'username')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropUnique(['tenant_id', 'username']);
                $table->dropColumn('username');
            });
        }
    }
};
