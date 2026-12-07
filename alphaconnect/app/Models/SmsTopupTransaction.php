<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing M-Pesa STK Push transactions for purchasing SMS units.
 */
class SmsTopupTransaction extends Model
{
    use HasFactory;

    protected $table = 'sms_topup_transactions';

    protected $fillable = [
        'tenant_id',
        'merchant_request_id',
        'checkout_request_id',
        'phone',
        'amount',
        'provider_amount',
        'units_credited',
        'mpesa_receipt_number',
        'status',
        'markup_type',
        'markup_value',
        'callback_payload',
        'callback_source_ip',
    ];

    protected $casts = [
        'amount' => 'float',
        'provider_amount' => 'float',
        'units_credited' => 'float',
        'markup_value' => 'float',
    ];

    /**
     * Tenant who initiated the topup.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
