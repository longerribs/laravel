<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotVoucher extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'plan_id',
        'router_id',
        'agent_id',
        'code',
        'prefix',
        'send_sms',
        'price',
        'duration_minutes',
        'time_policy',
        'cumulative_quota_seconds',
        'validity_seconds',
        'data_limit_mb',
        'shared_users',
        'status',
        'provisioning_status',
        'provisioning_error',
        'used_by_customer_id',
        'used_by_phone',
        'used_at',
        'issued_at',
        'expires_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'send_sms' => 'boolean',
        'cumulative_quota_seconds' => 'integer',
        'validity_seconds' => 'integer',
        'shared_users' => 'integer',
        'issued_at' => 'datetime',
        'used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }
}
