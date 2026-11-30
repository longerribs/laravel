<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lead Model
 * Centipid Billing: Prospects tracked through the sales pipeline before conversion to Subscribers.
 * @see https://docs.centipidbilling.com/subscribers/leads.md
 */
class Lead extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id', 'name', 'phone', 'email', 'address', 'id_number',
        'stage', 'preferred_connection_type', 'interested_plan_id',
        'converted_customer_id', 'converted_at', 'notes', 'source', 'assigned_to',
    ];

    protected $casts = ['converted_at' => 'datetime'];

    // Centipid pipeline stage labels
    public static array $stages = [
        'new'         => ['label' => 'New',         'color' => 'slate'],
        'contacted'   => ['label' => 'Contacted',   'color' => 'blue'],
        'interested'  => ['label' => 'Interested',  'color' => 'amber'],
        'quoted'      => ['label' => 'Quoted',       'color' => 'purple'],
        'converted'   => ['label' => 'Converted',   'color' => 'emerald'],
        'lost'        => ['label' => 'Lost',         'color' => 'rose'],
    ];

    public function getStageLabelAttribute(): string
    {
        return self::$stages[$this->stage]['label'] ?? ucfirst($this->stage);
    }

    public function getIsConvertedAttribute(): bool
    {
        return $this->stage === 'converted' && $this->converted_customer_id !== null;
    }

    // Scopes
    public function scopeActive($query)     { return $query->whereNotIn('stage', ['converted', 'lost']); }
    public function scopeConverted($query)  { return $query->where('stage', 'converted'); }
    public function scopeLost($query)       { return $query->where('stage', 'lost'); }

    // Relationships
    public function tenant(): BelongsTo         { return $this->belongsTo(Tenant::class); }
    public function interestedPlan(): BelongsTo { return $this->belongsTo(Plan::class, 'interested_plan_id'); }
    public function convertedCustomer(): BelongsTo { return $this->belongsTo(Customer::class, 'converted_customer_id'); }
    public function assignedTo(): BelongsTo     { return $this->belongsTo(User::class, 'assigned_to'); }
}
