<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PPPoEService extends Model
{
    use HasFactory;

    protected $table = 'pppoe_services';

    protected $fillable = [
        'tenant_id',
        'network_service_id',
        'username',
        'password_encrypted',
        'service_name',
        'static_ip',
        'mac_address',
        'radius_username',
    ];

    // Hide encrypted password from serialization (API responses, logging)
    protected $hidden = ['password_encrypted'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function networkService(): BelongsTo
    {
        return $this->belongsTo(NetworkService::class);
    }

    /**
     * Boot the model - register observers
     */
    protected static function boot()
    {
        parent::boot();

        // Register the PPPoEServiceObserver to watch for model changes
        // The observer will queue sync jobs to keep RADIUS in sync
        static::observe(\App\Observers\PPPoEServiceObserver::class);
    }
}
