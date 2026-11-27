<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class NetworkService extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'subscription_id',
        'router_id',
        'access_type',
        'status',
        'provision_status',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function pppoeService(): HasOne
    {
        return $this->hasOne(PPPoEService::class);
    }

    public function hotspotService(): HasOne
    {
        return $this->hasOne(HotspotService::class);
    }

    public function radiusIdentity(): HasOne
    {
        return $this->hasOne(RadiusIdentity::class);
    }

    /**
     * Boot the model - register observers
     */
    protected static function boot()
    {
        parent::boot();

        // Register observer to handle PPPoE-specific status changes
        static::observe(\App\Observers\NetworkServiceObserver::class);
    }
}
