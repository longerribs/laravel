<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('grace_ends_at')->nullable()->after('expires_at');
            $table->timestamp('suspended_at')->nullable()->after('grace_ends_at');
            $table->timestamp('churn_eligible_at')->nullable()->after('suspended_at');
            $table->json('lifecycle_sms_sent')->nullable()->after('churn_eligible_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'grace_ends_at',
                'suspended_at',
                'churn_eligible_at',
                'lifecycle_sms_sent',
            ]);
        });
    }
};
