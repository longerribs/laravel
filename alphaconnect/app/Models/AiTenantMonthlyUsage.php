<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiTenantMonthlyUsage extends Model
{
    use HasFactory;

    protected $table = 'ai_tenant_monthly_usage';

    protected $fillable = [
        'tenant_id',
        'month_key',
        'free_credits_used',
        'metered_queries_count',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'total_cost_usd',
        'total_cost_kes',
        'is_invoiced',
        'platform_invoice_id',
        'invoiced_at',
    ];

    protected $casts = [
        'free_credits_used' => 'integer',
        'metered_queries_count' => 'integer',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'total_cost_usd' => 'float',
        'total_cost_kes' => 'float',
        'is_invoiced' => 'boolean',
        'invoiced_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function platformInvoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class);
    }
}
