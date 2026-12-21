<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Model representing internal application API keys.
 * Used by tenant clients / external integrators to authenticate against
 * AlphaConnect internal API endpoints (e.g. POST /api/outreach/send, GET /api/outreach/balance).
 *
 * NOTE: This is strictly separate from third-party SMS provider credentials (SmsApiKey).
 */
class TenantApiKey extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'tenant_api_keys';

    protected $fillable = [
        'tenant_id',
        'key_name',
        'api_key',
        'status',
        'last_used_at',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    protected $hidden = [
        'api_key',
    ];

    /**
     * Scope to active keys only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope to a specific tenant.
     */
    public function scopeForTenant(Builder $query, int $tenantId): Builder
    {
        return $query->where('tenant_id', $tenantId);
    }

    /**
     * Generate a new unique internal API token string.
     */
    public static function generateUniqueKey(): string
    {
        return 'apk_live_'.Str::random(32);
    }

    /**
     * Create or rotate the active internal key for a tenant, ensuring only one active key.
     */
    public static function createOrRotateActive(int $tenantId, string $keyName = 'AlphaConnect Tenant Key'): self
    {
        // Deactivate previous active keys for this tenant to enforce single-active-key policy
        static::where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->update(['status' => 'revoked']);

        return static::create([
            'tenant_id' => $tenantId,
            'key_name' => $keyName,
            'api_key' => static::generateUniqueKey(),
            'status' => 'active',
        ]);
    }

    /**
     * Get the tenant that owns this internal API key.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
