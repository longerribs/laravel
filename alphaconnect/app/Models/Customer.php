<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Customer (Subscriber) Model
 *
 * In Centipid Billing, a "Customer" is the ISP's internal record for an
 * ISP Subscriber. The user-facing Centipid UI calls these "Subscribers".
 *
 * Subscriber types (connection_type field):
 *   - 'pppoe'   → Fixed-line broadband using PPPoE credentials
 *   - 'hotspot' → Captive-portal WiFi / prepaid voucher subscriber
 *   - 'binding' → Router-scoped MAC-bypass device with reserved IP
 *                  (Binding uses Hotspot packages, belongs to Hotspot access path)
 *
 * Account status:
 *   - 'pending'    → Created but not yet verified/provisioned
 *   - 'active'     → Service running, RADIUS sessions allowed
 *   - 'suspended'  → Access suspended (overdue payment, admin action)
 *   - 'terminated' → Account permanently closed
 *
 * Important: A subscriber's account_number is their stable operator reference
 * (e.g. ALP-90412 for PPPoE, HST-88219 for Hotspot). It is used in
 * payments, imports, search, and RADIUS identity context.
 *
 * @see https://docs.centipidbilling.com/subscribers/overview.md
 * @see https://docs.centipidbilling.com/subscribers/create-and-manage.md
 * @see https://docs.centipidbilling.com/subscribers/profile.md
 */
class Customer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'account_number',
        'username',
        'name',
        'email',
        'phone',
        'id_number',
        'address',
        'connection_type',
        'status',
        'dormant_since',
    ];

    /**
     * Generate a short, human-memorable, collision-free username for a HotSpot customer.
     * Example: "alice_4512" or "user_8921"
     */
    public static function generateSimpleUsername(?string $name, string $phone, int $tenantId): string
    {
        $cleanDigits = preg_replace('/\D/', '', $phone);
        $last4 = substr($cleanDigits, -4) ?: '0000';

        $prefix = 'user';
        if (! empty($name) && ! str_starts_with(strtolower(trim($name)), 'hotspot user')) {
            $firstName = strtolower(explode(' ', trim($name))[0] ?? '');
            $cleanFirst = preg_replace('/[^a-z0-9]/', '', $firstName);
            if (! empty($cleanFirst) && strlen($cleanFirst) <= 15) {
                $prefix = $cleanFirst;
            }
        }

        $base = "{$prefix}_{$last4}";
        $candidate = $base;
        $counter = 1;

        while (static::where('tenant_id', $tenantId)->where('username', $candidate)->exists()) {
            $candidate = "{$base}_{$counter}";
            $counter++;
        }

        return $candidate;
    }

    protected $casts = [
        'dormant_since' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->where('status', 'active')->latestOfMany();
    }

    public function latestSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function networkServices(): HasMany
    {
        return $this->hasMany(NetworkService::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->latest();
    }

    public function smsRequests(): HasMany
    {
        return $this->hasMany(SmsRequest::class)->latest();
    }

    // ─────────────────────────────────────────────────────────────
    // Centipid Subscriber Scopes
    // ─────────────────────────────────────────────────────────────

    /** Centipid: Subscribers with active account status */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Centipid: PPPoE fixed-line subscribers */
    public function scopePppoe($query)
    {
        return $query->where('connection_type', 'pppoe');
    }

    /** Centipid: Hotspot captive-portal subscribers (excludes Binding) */
    public function scopeHotspot($query)
    {
        return $query->where('connection_type', 'hotspot');
    }

    /**
     * Centipid: Binding subscribers — MAC-bypass devices on the Hotspot path.
     * Note: Bindings use Hotspot-compatible packages.
     */
    public function scopeBinding($query)
    {
        return $query->where('connection_type', 'binding');
    }

    /** Centipid: Suspended subscribers */
    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended');
    }

    /** Centipid: Dormant subscribers (lapsed > 30 days) */
    public function scopeDormant($query)
    {
        return $query->whereNotNull('dormant_since');
    }

    // ─────────────────────────────────────────────────────────────
    // Centipid Subscriber Accessors
    // ─────────────────────────────────────────────────────────────

    /**
     * Centipid: Human-readable subscriber access type label
     * e.g. 'PPPoE', 'Hotspot', 'Binding'
     */
    public function getAccessTypeLabelAttribute(): string
    {
        return match ($this->connection_type) {
            'pppoe' => 'PPPoE',
            'hotspot' => 'Hotspot',
            'binding' => 'Binding',
            default => ucfirst($this->connection_type),
        };
    }

    /**
     * Centipid: Is this subscriber currently active and service-eligible?
     */
    public function getIsActiveAttribute(): bool
    {
        return $this->status === 'active';
    }

    // Helper accessor for plan backward compatibility in Inertia props
    public function getPlanAttribute()
    {
        $sub = $this->activeSubscription ?? $this->latestSubscription;

        return $sub ? $sub->plan : null;
    }
}
