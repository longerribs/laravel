<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing provider HTTP attempt logs for an SMS request.
 */
class SmsAttempt extends Model
{
    use HasFactory;

    protected $table = 'sms_attempts';

    protected $fillable = [
        'sms_request_id',
        'attempt_no',
        'provider_request_payload',
        'provider_response_payload',
        'http_code',
        'error_message',
        'sent_at',
    ];

    protected $casts = [
        'attempt_no' => 'integer',
        'http_code' => 'integer',
        'sent_at' => 'datetime',
    ];

    /**
     * Parent SMS request.
     */
    public function smsRequest(): BelongsTo
    {
        return $this->belongsTo(SmsRequest::class, 'sms_request_id');
    }
}
