<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformLicensePayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'platform_invoice_id',
        'amount_kes',
        'payment_method',
        'transaction_ref',
        'mpesa_receipt_number',
        'phone_number',
        'checkout_request_id',
        'merchant_request_id',
        'callback_payload',
        'provider_result_code',
        'provider_result_desc',
        'status',
        'paid_at',
    ];

    protected $casts = [
        'amount_kes'       => 'decimal:2',
        'paid_at'          => 'datetime',
        'callback_payload' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'platform_invoice_id');
    }
}
