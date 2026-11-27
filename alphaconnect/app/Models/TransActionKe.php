<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransActionKe extends Model
{
    use HasFactory;

    protected $table = 'trans_actions_ke';

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'plan_id',
        'site_id',
        'router_id',
        'hotspot_access_id',
        'transaction_type',
        'trans_id',
        'checkout_request_id',
        'merchant_request_id',
        'mpesa_receipt_number',
        'trans_time',
        'trans_amount',
        'business_short_code',
        'bill_ref_number',
        'invoice_number',
        'org_account_balance',
        'third_party_trans_id',
        'msisdn',
        'first_name',
        'middle_name',
        'last_name',
        'status',
        'provider_result_code',
        'provider_result_desc',
        'callback_payload',
    ];

    protected $casts = [
        'trans_time' => 'datetime',
        'trans_amount' => 'decimal:2',
        'callback_payload' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(HotspotSite::class, 'site_id');
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class, 'router_id');
    }

    public function hotspotAccess(): BelongsTo
    {
        return $this->belongsTo(HotspotAccess::class, 'hotspot_access_id');
    }

    public function payment(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Payment::class, 'transaction_id');
    }
}
