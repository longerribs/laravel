<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Subscription (Subscription & Renewal) Model
 *
 * In Centipid Billing, a Subscription records the assignment of a Package
 * to a Subscriber, including the active service period and renewal state.
 *
 * Subscription statuses:
 *   - 'pending'   → Assigned but service period has not started
 *   - 'active'    → Within the service period, network access allowed
 *   - 'suspended' → Service interrupted (overdue, admin pause)
 *   - 'expired'   → Service period has ended; renewal required
 *   - 'cancelled' → Subscriber or operator terminated the subscription
 *
 * Key Centipid concepts:
 *   - expires_at → Centipid: "subscription expiry" — determines cutoff time
 *   - auto_renew → Whether to attempt renewal when expires_at is reached
 *   - starts_at  → Centipid: service period start timestamp
 *
 * Compensation adds service time based on selected duration rather than
 * silently rewriting historical payment records.
 *
 * @see https://docs.centipidbilling.com/billing/subscription-renewal.md
 * @see https://docs.centipidbilling.com/subscribers/profile.md
 */
class Subscription extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'plan_id',
        'status',
        'auto_renew',
        'starts_at',
        'expires_at',
        'grace_ends_at',
        'suspended_at',
        'churn_eligible_at',
        'lifecycle_sms_sent',
    ];

    protected $casts = [
        'auto_renew' => 'boolean',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'grace_ends_at' => 'datetime',
        'suspended_at' => 'datetime',
        'churn_eligible_at' => 'datetime',
        'lifecycle_sms_sent' => 'array',
    ];

    // ─────────────────────────────────────────────────────────────
    // Centipid Subscription Scopes
    // ─────────────────────────────────────────────────────────────

    /** Centipid: Active subscriptions within their service period */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Centipid: Subscriptions expiring within $days days (for reminders) */
    public function scopeExpiringSoon($query, int $days = 3)
    {
        return $query
            ->where('status', 'active')
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays($days)]);
    }

    /** Centipid: Already-expired subscriptions */
    public function scopeExpired($query)
    {
        return $query->where('status', 'expired')
            ->orWhere(function ($q) {
                $q->whereNotNull('expires_at')
                  ->where('expires_at', '<', now());
            });
    }

    /** Centipid: Subscriptions currently in grace period */
    public function scopeInGracePeriod($query)
    {
        return $query->where('status', 'expired')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->where(function ($q) {
                $q->whereNotNull('grace_ends_at')
                  ->where('grace_ends_at', '>=', now())
                  ->orWhere(function ($subQ) {
                      $subQ->whereNull('grace_ends_at')
                           ->where('expires_at', '>=', now()->subDays(7));
                  });
            });
    }

    /** Centipid: Subscriptions eligible for suspension (grace ended, not already stamped as suspended) */
    public function scopeSuspendable($query)
    {
        return $query->where('status', 'expired')
            ->whereNotNull('expires_at')
            ->where(function ($q) {
                $q->whereNotNull('grace_ends_at')
                  ->where('grace_ends_at', '<', now())
                  ->orWhere(function ($subQ) {
                      $subQ->whereNull('grace_ends_at')
                           ->where('expires_at', '<', now()->subDays(7));
                  });
            })
            ->whereNull('suspended_at');
    }

    /** Centipid: Subscriptions eligible for confirmed churn (90+ days without renewal) */
    public function scopeChurnEligible($query)
    {
        return $query->where(function ($q) {
            $q->whereNotNull('churn_eligible_at')
              ->where('churn_eligible_at', '<=', now())
              ->orWhere(function ($subQ) {
                  $subQ->whereNull('churn_eligible_at')
                       ->whereNotNull('expires_at')
                       ->where('expires_at', '<=', now()->subDays(90));
              });
        });
    }

    // ─────────────────────────────────────────────────────────────
    // Centipid Subscription Accessors
    // ─────────────────────────────────────────────────────────────

    /**
     * Centipid: Has this subscription's service period ended?
     */
    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Centipid: Human-readable expiry countdown
     */
    public function getExpiresInLabelAttribute(): string
    {
        if (!$this->expires_at) {
            return 'No expiry set';
        }
        return $this->expires_at->isPast()
            ? 'Expired ' . $this->expires_at->diffForHumans()
            : 'Expires ' . $this->expires_at->diffForHumans();
    }

    // ─────────────────────────────────────────────────────────────
    // Relationships
    // ─────────────────────────────────────────────────────────────

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Centipid: The Subscriber assigned to this subscription */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** Centipid: The Package powering this subscription */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function networkService(): HasOne
    {
        return $this->hasOne(NetworkService::class);
    }

    /** Centipid: Invoices generated for this subscription's billing cycle */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
