<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsageReservation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'month_key',
        'tier',
        'status',
        'reserved_cost_kes',
        'expires_at',
    ];

    protected $casts = [
        'reserved_cost_kes' => 'float',
        'expires_at' => 'datetime',
    ];
}