<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (! Schema::hasColumn('plans', 'time_policy')) {
                $table->string('time_policy', 20)->default('fixed')->after('billing_cycle');
            }
            if (! Schema::hasColumn('plans', 'cumulative_quota_seconds')) {
                $table->unsignedInteger('cumulative_quota_seconds')->nullable()->after('duration_hours');
            }
            if (! Schema::hasColumn('plans', 'validity_seconds')) {
                $table->unsignedInteger('validity_seconds')->nullable()->after('cumulative_quota_seconds');
            }
        });

        Schema::table('hotspot_accesses', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_accesses', 'time_policy')) {
                $table->string('time_policy', 20)->default('fixed')->after('access_type');
            }
            if (! Schema::hasColumn('hotspot_accesses', 'quota_seconds')) {
                $table->unsignedInteger('quota_seconds')->nullable()->after('expires_at');
            }
            if (! Schema::hasColumn('hotspot_accesses', 'used_seconds')) {
                $table->unsignedInteger('used_seconds')->default(0)->after('quota_seconds');
            }
            if (! Schema::hasColumn('hotspot_accesses', 'valid_until')) {
                $table->timestamp('valid_until')->nullable()->after('used_seconds');
            }
            if (! Schema::hasColumn('hotspot_accesses', 'shared_users')) {
                $table->unsignedSmallInteger('shared_users')->default(1)->after('data_limit_mb');
            }
            if (! Schema::hasColumn('hotspot_accesses', 'terminal_reason')) {
                $table->string('terminal_reason', 50)->nullable()->after('status');
            }

            if (! Schema::hasIndex('hotspot_accesses', 'hotspot_accesses_tenant_status_valid_until_idx')) {
                $table->index(['tenant_id', 'status', 'valid_until'], 'hotspot_accesses_tenant_status_valid_until_idx');
            }
        });

        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('hotspot_vouchers', 'time_policy')) {
                $table->string('time_policy', 20)->default('fixed')->after('duration_minutes');
            }
            if (! Schema::hasColumn('hotspot_vouchers', 'cumulative_quota_seconds')) {
                $table->unsignedInteger('cumulative_quota_seconds')->nullable()->after('time_policy');
            }
            if (! Schema::hasColumn('hotspot_vouchers', 'validity_seconds')) {
                $table->unsignedInteger('validity_seconds')->nullable()->after('cumulative_quota_seconds');
            }
            if (! Schema::hasColumn('hotspot_vouchers', 'shared_users')) {
                $table->unsignedSmallInteger('shared_users')->default(1)->after('data_limit_mb');
            }
        });

        if (! Schema::hasTable('hotspot_accounting_sessions')) {
            Schema::create('hotspot_accounting_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('hotspot_access_id')->constrained('hotspot_accesses')->cascadeOnDelete();
                $table->string('nas_identity', 128);
                $table->string('acctuniqueid', 128);
                $table->string('username', 150);
                $table->unsignedInteger('observed_session_seconds')->default(0);
                $table->unsignedBigInteger('observed_input_octets')->default(0);
                $table->unsignedBigInteger('observed_output_octets')->default(0);
                $table->timestamp('last_acct_at')->nullable();
                $table->timestamp('stopped_at')->nullable();
                $table->boolean('is_stopped')->default(false);
                $table->timestamps();

                $table->unique(['nas_identity', 'acctuniqueid'], 'has_nas_acctuniqueid_unique');
                $table->index(['hotspot_access_id', 'is_stopped'], 'has_access_stopped_idx');
                $table->index(['tenant_id', 'username'], 'has_tenant_username_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotspot_accesses')
            && Schema::hasColumn('hotspot_accesses', 'time_policy')
            && DB::table('hotspot_accesses')->where('time_policy', 'cumulative')->exists()) {
            throw new RuntimeException('Cannot roll back cumulative Hotspot support while sold cumulative accesses exist.');
        }

        if (Schema::hasTable('hotspot_vouchers')
            && Schema::hasColumn('hotspot_vouchers', 'time_policy')
            && DB::table('hotspot_vouchers')->where('time_policy', 'cumulative')->exists()) {
            throw new RuntimeException('Cannot roll back cumulative Hotspot support while cumulative vouchers exist.');
        }

        if (Schema::hasTable('plans')
            && Schema::hasColumn('plans', 'time_policy')
            && DB::table('plans')->where('time_policy', 'cumulative')->exists()) {
            throw new RuntimeException('Cannot roll back cumulative Hotspot support while cumulative packages exist.');
        }

        Schema::dropIfExists('hotspot_accounting_sessions');

        Schema::table('hotspot_vouchers', function (Blueprint $table) {
            foreach (['time_policy', 'cumulative_quota_seconds', 'validity_seconds', 'shared_users'] as $col) {
                if (Schema::hasColumn('hotspot_vouchers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('hotspot_accesses', function (Blueprint $table) {
            if (Schema::hasIndex('hotspot_accesses', 'hotspot_accesses_tenant_status_valid_until_idx')) {
                $table->dropIndex('hotspot_accesses_tenant_status_valid_until_idx');
            }
            foreach (['time_policy', 'quota_seconds', 'used_seconds', 'valid_until', 'shared_users', 'terminal_reason'] as $col) {
                if (Schema::hasColumn('hotspot_accesses', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('plans', function (Blueprint $table) {
            foreach (['time_policy', 'cumulative_quota_seconds', 'validity_seconds'] as $col) {
                if (Schema::hasColumn('plans', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
