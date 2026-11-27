<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotService extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'network_service_id',
        'username',
        'password_encrypted',
        'mac_address',
        'hotspot_profile',
        'voucher_code',
        'radius_username',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function networkService(): BelongsTo
    {
        return $this->belongsTo(NetworkService::class);
    }
}
