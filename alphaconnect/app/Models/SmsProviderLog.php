<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing raw upstream provider SMS transaction logs.
 */
class SmsProviderLog extends Model
{
    use HasFactory;

    protected $table = 'sms_provider_logs';

    protected $fillable = [
        'provider_message_id',
        'sms_request_id',
        'sender_name',
        'recipient',
        'sms_count',
        'raw_payload',
    ];

    protected $casts = [
        'sms_count' => 'integer',
    ];

    /**
     * Parent SMS request (if linked).
     */
    public function smsRequest(): BelongsTo
    {
        return $this->belongsTo(SmsRequest::class, 'sms_request_id');
    }
}
