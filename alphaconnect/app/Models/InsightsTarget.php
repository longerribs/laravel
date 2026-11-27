<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsightsTarget extends Model
{
    use HasFactory;

    protected $table = 'tenant_insights_targets';

    protected $fillable = [
        'tenant_id',
        'year',
        'month',
        'target_revenue',
        'target_subscribers',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'target_revenue' => 'decimal:2',
        'target_subscribers' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
