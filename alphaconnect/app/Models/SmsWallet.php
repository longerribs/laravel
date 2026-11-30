<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing a tenant's SMS credit balance and reservation bucket.
 */
class SmsWallet extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'sms_wallets';

    protected $fillable = [
        'tenant_id',
        'balance_units',
        'reserved_units',
    ];

    protected $casts = [
        'balance_units' => 'float',
        'reserved_units' => 'float',
    ];

    /**
     * Get the tenant that owns the wallet.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Helper accessor for total available units (balance minus reserved).
     */
    public function getAvailableUnitsAttribute(): float
    {
        return max(0.0, (float) $this->balance_units - (float) $this->reserved_units);
    }
}
