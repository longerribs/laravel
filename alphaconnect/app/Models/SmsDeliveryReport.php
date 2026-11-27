<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing SMS delivery status reports (DLR) from provider webhooks.
 */
class SmsDeliveryReport extends Model
{
    use HasFactory;

    protected $table = 'sms_delivery_reports';

    protected $fillable = [
        'sms_request_id',
        'provider_message_id',
        'status',
        'delivered_at',
        'failed_at',
        'failure_reason',
        'raw_payload',
    ];

    protected $casts = [
        'delivered_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    /**
     * Parent SMS request.
     */
    public function smsRequest(): BelongsTo
    {
        return $this->belongsTo(SmsRequest::class, 'sms_request_id');
    }
}
