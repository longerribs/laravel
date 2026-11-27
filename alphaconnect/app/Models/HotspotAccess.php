<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotAccess extends Model
{
    use HasFactory;

    protected $table = 'hotspot_accesses';

    protected $fillable = [
        'tenant_id', 'customer_id', 'site_id', 'router_id', 'plan_id', 'voucher_id', 'transaction_id',
        'username', 'msisdn', 'access_type', 'status', 'starts_at', 'expires_at', 'data_limit_mb',
        'meta', 'encrypted_radius_password', 'sms_expiry_notified_at', 'sms_expiry_sms_request_id',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'sms_expiry_notified_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(HotspotSite::class, 'site_id');
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'router_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(HotspotVoucher::class, 'voucher_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(TransActionKe::class, 'transaction_id');
    }

    public function smsExpiryRequest(): BelongsTo
    {
        return $this->belongsTo(\App\Models\SmsRequest::class, 'sms_expiry_sms_request_id');
    }

    /**
     * Delegate AAA synchronization to the centralized HotspotRadiusSyncService.
     * Credentials are never returned from this method.
     */
    public function syncToFreeRadius(): void
    {
        app(\App\Services\Radius\HotspotRadiusSyncService::class)->sync($this);
    }
}
