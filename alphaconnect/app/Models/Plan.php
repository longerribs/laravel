<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plan (Package) Model
 *
 * In Centipid Billing terminology, a Plan is called a "Package".
 * Packages connect commercial terms (price + duration) with network
 * policy (speed, data, device limits, NAS availability).
 *
 * Subscriber types supported per access_type:
 *   - 'pppoe'   → PPPoE fixed-line subscribers only
 *   - 'hotspot' → Hotspot captive-portal & Binding subscribers only
 *   - 'both'    → Compatible with both access methods
 *
 * @see https://docs.centipidbilling.com/network/packages.md
 */
class Plan extends Model
{
    use BelongsToTenant, HasFactory;

    /**
     * Centipid Billing terminology: Plan = Package
     * Fields match Centipid package structure:
     *   name              → Customer-facing package name
     *   access_type       → Centipid: subscriber/access type (pppoe|hotspot|both)
     *   speed_download_mbps → Download speed policy (Mbps)
     *   speed_upload_mbps   → Upload speed policy (Mbps)
     *   mikrotik_rate_limit → MikroTik RouterOS rate-limit string (e.g. "10M/10M")
     *   data_limit_mb     → Data cap / FUP threshold in MB (null = unlimited)
     *   price             → Package price in account currency
     *   billing_cycle     → Duration type: hourly|daily|weekly|monthly|custom
     *   duration_hours    → Explicit duration in hours when billing_cycle='custom'
     *   status            → active|inactive (inactive = retired/hidden from buy pages)
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'access_type',
        'shared_users',
        'speed_download_mbps',
        'speed_upload_mbps',
        'mikrotik_rate_limit',
        'pppoe_password_encrypted',
        'data_limit_mb',
        'price',
        'billing_cycle',
        'time_policy',
        'duration_hours',
        'cumulative_quota_seconds',
        'validity_seconds',
        'status',
        'is_public',
        'is_featured',
        'is_hotspot_visible',
    ];

    protected $casts = [
        'price'               => 'decimal:2',
        'shared_users'        => 'integer',
        'speed_download_mbps' => 'integer',
        'speed_upload_mbps'   => 'integer',
        'data_limit_mb'       => 'integer',
        'duration_hours'      => 'integer',
        'cumulative_quota_seconds' => 'integer',
        'validity_seconds'         => 'integer',
        'is_public'           => 'boolean',
        'is_featured'         => 'boolean',
        'is_hotspot_visible'  => 'boolean',
    ];

    // ─────────────────────────────────────────────────────────────
    // Centipid Billing Terminology Accessors
    // ─────────────────────────────────────────────────────────────

    public function isCumulative(): bool
    {
        return ($this->time_policy ?? 'fixed') === 'cumulative';
    }

    /**
     * Centipid: "package_type" alias for access_type
     * Usage: $plan->package_type
     */
    public function getPackageTypeAttribute(): string
    {
        return $this->access_type;
    }

    /**
     * Centipid: Whether a FUP (Fair Usage Policy) data cap is applied
     * Usage: $plan->has_fup
     */
    public function getHasFupAttribute(): bool
    {
        return $this->data_limit_mb !== null;
    }

    /**
     * Legacy & convenience accessor for speed_mbps
     */
    public function getSpeedMbpsAttribute(): int
    {
        return $this->speed_download_mbps ?? 5;
    }

    /**
     * Centipid: Human-readable speed summary
     * e.g. "10↓ / 5↑ Mbps"
     */
    public function getSpeedSummaryAttribute(): string
    {
        return "{$this->speed_download_mbps}↓ / {$this->speed_upload_mbps}↑ Mbps";
    }

    /**
     * Centipid: Duration label for display
     */
    public function getDurationLabelAttribute(): string
    {
        return match($this->billing_cycle) {
            'hourly'  => $this->duration_hours ? "{$this->duration_hours}hr" : '1hr',
            'daily'   => '1 Day',
            'weekly'  => '7 Days',
            'monthly' => '30 Days',
            'custom'  => $this->duration_hours ? "{$this->duration_hours}hr" : 'Custom',
            default   => ucfirst($this->billing_cycle),
        };
    }

    /**
     * Authoritative duration in minutes calculated from billing_cycle and duration_hours.
     */
    public function getDurationMinutesAttribute(): int
    {
        if (! empty($this->duration_hours) && $this->duration_hours > 0) {
            return (int) ($this->duration_hours * 60);
        }

        return match ($this->billing_cycle) {
            'hourly'  => 60,                // 1 hour = 60 min
            'daily'   => 24 * 60,           // 1 day = 1,440 min
            'weekly'  => 7 * 24 * 60,       // 7 days = 10,080 min
            'monthly' => 30 * 24 * 60,      // 30 days = 43,200 min
            default   => 24 * 60,           // 24 hours fallback
        };
    }

    // ─────────────────────────────────────────────────────────────
    // Centipid Billing Query Scopes
    // ─────────────────────────────────────────────────────────────

    /**
     * Centipid: Active packages (not retired/inactive)
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Centipid: Packages compatible with a given subscriber access type
     * e.g. scopeCompatibleWith('hotspot') returns hotspot + both packages
     */
    public function scopeCompatibleWith($query, string $accessType)
    {
        return $query->where(function ($q) use ($accessType) {
            $q->where('access_type', $accessType)
              ->orWhere('access_type', 'both');
        });
    }

    /**
     * TV packages
     */
    public function scopeTv($query)
    {
        return $query->where('access_type', 'tv');
    }

    /**
     * Shared users formatted display label (e.g. "1 Device", "4 Devices")
     */
    public function getSharedUsersLabelAttribute(): string
    {
        $users = (int) ($this->shared_users ?: 1);
        return $users === 1 ? '1 Device' : "{$users} Devices";
    }

    /**
     * Centipid: PPPoE-only packages
     */
    public function scopePppoe($query)
    {
        return $query->compatibleWith('pppoe');
    }

    /**
     * Centipid: Hotspot-compatible packages (used for Hotspot + Binding subscribers)
     */
    public function scopeHotspot($query)
    {
        return $query->compatibleWith('hotspot');
    }

    public function scopeHotspotVisible($query)
    {
        return $query->where('is_hotspot_visible', true);
    }

    // ─────────────────────────────────────────────────────────────
    // Relationships
    // ─────────────────────────────────────────────────────────────

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Smart TV devices bound to this package
     */
    public function tvDevices(): HasMany
    {
        return $this->hasMany(TvDevice::class, 'plan_id');
    }

    /**
     * Centipid: Subscription renewal records tied to this package
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Centipid: Voucher codes generated for this Hotspot package
     */
    public function vouchers(): HasMany
    {
        return $this->hasMany(HotspotVoucher::class);
    }

    /**
     * Hotspot theme associations
     */
    public function hotspotThemes()
    {
        return $this->belongsToMany(HotspotTheme::class, 'hotspot_theme_plan', 'plan_id', 'hotspot_theme_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function (Plan $plan) {
            if (empty($plan->mikrotik_rate_limit) && $plan->speed_upload_mbps && $plan->speed_download_mbps) {
                $plan->mikrotik_rate_limit = "{$plan->speed_upload_mbps}M/{$plan->speed_download_mbps}M";
            }
        });
    }
}
