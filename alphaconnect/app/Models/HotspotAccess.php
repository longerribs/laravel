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
        'username', 'msisdn', 'access_type', 'time_policy', 'status', 'terminal_reason',
        'starts_at', 'expires_at', 'quota_seconds', 'used_seconds', 'validity_seconds', 'valid_until',
        'data_limit_mb', 'shared_users',
        'meta', 'encrypted_radius_password', 'sms_expiry_notified_at', 'sms_expiry_sms_request_id',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'valid_until' => 'datetime',
        'authorization_reserved_at' => 'datetime',
        'authorization_reservation_expires_at' => 'datetime',
        'quota_seconds' => 'integer',
        'used_seconds' => 'integer',
        'validity_seconds' => 'integer',
        'shared_users' => 'integer',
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

    public function accountingSessions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(HotspotAccountingSession::class, 'hotspot_access_id');
    }

    public function isCumulative(): bool
    {
        return ($this->time_policy ?? 'fixed') === 'cumulative';
    }

    public function remainingSeconds(): int
    {
        if (! $this->isCumulative()) {
            if (! $this->expires_at) {
                return 0;
            }

            return max(0, (int) now()->diffInSeconds($this->expires_at, false));
        }

        $quota = (int) ($this->quota_seconds ?? 0);
        $used = (int) ($this->used_seconds ?? 0);

        return max(0, $quota - $used);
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
