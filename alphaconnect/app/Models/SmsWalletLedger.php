<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing audit entries for SMS wallet balance modifications.
 */
class SmsWalletLedger extends Model
{
    use HasFactory;

    protected $table = 'sms_wallet_ledger';

    protected $fillable = [
        'tenant_id',
        'entry_type',
        'units',
        'reference',
        'note',
    ];

    protected $casts = [
        'units' => 'float',
    ];

    /**
     * Get the tenant that owns this ledger record.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
