<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Router (NAS) Model
 *
 * In AlphaConnect Billing, a Router is the Network Access Server (NAS) —
 * the MikroTik RouterOS device responsible for:
 *   - Subscriber authentication (RADIUS/PPPoE/Hotspot)
 *   - Active session management and accounting
 *   - Applying package speed policies and FUP rules
 *   - Hosting Hotspot captive portal and walled garden
 *   - SSTP secure management tunnel endpoint
 */
class Router extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'identity',
        'hostname',
        'management_ip',
        'tunnel_ip',
        'nas_ip',
        'nas_identifier',
        'vendor',
        'model',
        'routeros_version',
        'architecture',
        'license_level',
        'serial_number',
        'location',
        'platform',
        'api_port',
        'api_username',
        'api_ssl',
        'secret_key',
        'tunnel_username',
        'tunnel_password',
        'radius_secret',
        'is_simulated',
        'status',
        'sstp_status',
        'api_status',
        'radius_status',
        'provisioning_status',
        'health_score',
        'services_config',
        'interfaces_config',
        'telemetry_live',
        'provisioning_token_hash',
        'provisioning_token_expires_at',
        'last_provisioned_at',
        'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at'                  => 'datetime',
        'last_provisioned_at'           => 'datetime',
        'provisioning_token_expires_at' => 'datetime',
        'api_port'                      => 'integer',
        'api_ssl'                       => 'boolean',
        'is_simulated'                  => 'boolean',
        'health_score'                  => 'integer',
        'secret_key'                    => 'encrypted',
        'tunnel_password'               => 'encrypted',
        'radius_secret'                 => 'encrypted',
        'services_config'               => 'array',
        'interfaces_config'             => 'array',
        'telemetry_live'                => 'array',
    ];

    protected $hidden = [
        'secret_key',
        'tunnel_password',
        'radius_secret',
        'provisioning_token_hash',
    ];

    // ─────────────────────────────────────────────────────────────
    // Centipid & AlphaConnect Accessors
    // ─────────────────────────────────────────────────────────────

    public function getNasIdAttribute(): int
    {
        return $this->id;
    }

    public function getIsReachableAttribute(): bool
    {
        return $this->status === 'online';
    }

    public function getLastSeenLabelAttribute(): string
    {
        return $this->last_seen_at
            ? $this->last_seen_at->diffForHumans()
            : 'Never contacted';
    }

    // ─────────────────────────────────────────────────────────────
    // Query Scopes
    // ─────────────────────────────────────────────────────────────

    public function scopeOnline($query)
    {
        return $query->where('status', 'online');
    }

    public function scopeOffline($query)
    {
        return $query->where('status', 'offline');
    }

    public function scopePendingProvisioning($query)
    {
        return $query->where('provisioning_status', 'pending');
    }

    // ─────────────────────────────────────────────────────────────
    // Relationships
    // ─────────────────────────────────────────────────────────────

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function networkServices(): HasMany
    {
        return $this->hasMany(NetworkService::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(HotspotVoucher::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RouterEvent::class)->latest();
    }
}
