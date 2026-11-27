<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Separates internal application API tokens (tenant_api_keys)
     * from external third-party SMS provider credentials (sms_api_keys).
     */
    public function up(): void
    {
        if (!Schema::hasTable('tenant_api_keys')) {
            Schema::create('tenant_api_keys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
                $table->string('key_name', 100)->default('AlphaConnect Tenant Key');
                $table->string('api_key', 128)->unique();
                $table->enum('status', ['active', 'revoked'])->default('active');
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status']);
            });
        }

        // Backfill internal API keys for existing tenants
        $tenants = DB::table('tenants')->get();
        foreach ($tenants as $tenant) {
            $hasInternalKey = DB::table('tenant_api_keys')
                ->where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->exists();

            if (!$hasInternalKey) {
                // Check if an internal token was previously stored in sms_api_keys
                $legacyInternalKey = DB::table('sms_api_keys')
                    ->where('tenant_id', $tenant->id)
                    ->where('api_key', 'LIKE', 'apk_%')
                    ->latest('id')
                    ->first();

                if ($legacyInternalKey) {
                    DB::table('tenant_api_keys')->insert([
                        'tenant_id'    => $tenant->id,
                        'key_name'     => $legacyInternalKey->key_name ?: 'AlphaConnect Tenant Key',
                        'api_key'      => $legacyInternalKey->api_key,
                        'status'       => 'active',
                        'created_at'   => $legacyInternalKey->created_at ?: now(),
                        'updated_at'   => now(),
                    ]);

                    // Revoke the internal key row in sms_api_keys so it doesn't pollute provider resolution
                    DB::table('sms_api_keys')
                        ->where('id', $legacyInternalKey->id)
                        ->update(['status' => 'revoked', 'updated_at' => now()]);
                } else {
                    // Generate new internal key for this tenant
                    DB::table('tenant_api_keys')->insert([
                        'tenant_id'    => $tenant->id,
                        'key_name'     => 'AlphaConnect Tenant Key',
                        'api_key'      => 'apk_live_' . Str::random(32),
                        'status'       => 'active',
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_api_keys');
    }
};

