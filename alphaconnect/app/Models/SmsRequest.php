<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model representing individual SMS dispatch transactions and their status.
 */
class SmsRequest extends Model
{
    use HasFactory;

    protected $table = 'sms_requests';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'request_reference',
        'recipient',
        'message',
        'sender_id',
        'estimated_segments',
        'estimated_cost',
        'final_cost',
        'provider_message_id',
        'status',
        'delivery_status',
        'delivered_at',
    ];

    protected $casts = [
        'estimated_segments' => 'integer',
        'estimated_cost' => 'float',
        'final_cost' => 'float',
        'delivered_at' => 'datetime',
    ];

    /**
     * Tenant scoping.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Associated customer / subscriber (if linked).
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Dispatch attempts / retries for this request.
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(SmsAttempt::class, 'sms_request_id');
    }

    /**
     * Delivery reports received from provider.
     */
    public function deliveryReports(): HasMany
    {
        return $this->hasMany(SmsDeliveryReport::class, 'sms_request_id');
    }
}
