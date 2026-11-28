<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformInvoiceItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'platform_invoice_id',
        'service_type',
        'description',
        'currency',
        'base_amount',
        'exchange_rate',
        'amount_kes',
        'metadata',
        'ai_tenant_monthly_usage_id',
    ];

    protected $casts = [
        'base_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'amount_kes' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function platformInvoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class);
    }

    public function aiTenantMonthlyUsage(): BelongsTo
    {
        return $this->belongsTo(AiTenantMonthlyUsage::class, 'ai_tenant_monthly_usage_id');
    }
}
