<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Expense Model
 * Centipid Billing: Operational expense records for ISP reporting.
 * @see https://docs.centipidbilling.com/billing/expenses.md
 */
class Expense extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id', 'title', 'description', 'amount',
        'category', 'expense_date', 'receipt_ref', 'recorded_by',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'expense_date' => 'date',
    ];

    public static array $categories = [
        'infrastructure' => ['label' => 'Infrastructure', 'icon' => 'tower'],
        'equipment'      => ['label' => 'Equipment',      'icon' => 'cpu'],
        'bandwidth'      => ['label' => 'Bandwidth',      'icon' => 'wifi'],
        'personnel'      => ['label' => 'Personnel',      'icon' => 'users'],
        'rent'           => ['label' => 'Rent',           'icon' => 'building'],
        'utilities'      => ['label' => 'Utilities',      'icon' => 'zap'],
        'transport'      => ['label' => 'Transport',      'icon' => 'truck'],
        'marketing'      => ['label' => 'Marketing',      'icon' => 'megaphone'],
        'software'       => ['label' => 'Software',       'icon' => 'code'],
        'other'          => ['label' => 'Other',          'icon' => 'package'],
    ];

    public function getCategoryLabelAttribute(): string
    {
        return self::$categories[$this->category]['label'] ?? ucfirst($this->category);
    }

    // Scopes
    public function scopeThisMonth($query) { return $query->whereMonth('expense_date', now()->month)->whereYear('expense_date', now()->year); }
    public function scopeByCategory($query, string $cat) { return $query->where('category', $cat); }

    public function tenant(): BelongsTo     { return $this->belongsTo(Tenant::class); }
    public function recordedBy(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
