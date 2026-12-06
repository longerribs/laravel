<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformInvoice extends Model
{
    use HasFactory;

    public const KIND_LICENSE_RENEWAL = 'license_renewal';
    public const KIND_AI_FINAL_SETTLEMENT = 'ai_final_settlement';

    protected $fillable = [
        'tenant_id',
        'invoice_number',
        'invoice_kind',
        'billing_cycle_start',
        'billing_cycle_end',
        'invoice_date',
        'due_date',
        'base_amount_usd',
        'exchange_rate',
        'fx_provider',
        'fx_timestamp',
        'total_amount_kes',
        'ai_metered_amount_kes',
        'ai_cutoff_at',
        'ai_reconciled_at',
        'ai_settlement_version',
        'status',
        'sms_notified_at',
        'paid_at',
        'notes',
    ];

    protected $casts = [
        'billing_cycle_start' => 'date',
        'billing_cycle_end' => 'date',
        'invoice_date' => 'date',
        'due_date' => 'date',
        'base_amount_usd' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'fx_timestamp' => 'datetime',
        'total_amount_kes' => 'decimal:2',
        'ai_metered_amount_kes' => 'decimal:2',
        'ai_cutoff_at' => 'datetime',
        'ai_reconciled_at' => 'datetime',
        'ai_settlement_version' => 'integer',
        'sms_notified_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlatformInvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PlatformLicensePayment::class);
    }

    public function aiTenantMonthlyUsage(): HasMany
    {
        return $this->hasMany(AiTenantMonthlyUsage::class);
    }
}
