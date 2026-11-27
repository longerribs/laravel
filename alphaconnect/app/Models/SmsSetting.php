<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model representing tenant-specific SMS outreach configuration and pricing parameters.
 */
class SmsSetting extends Model
{
    use HasFactory;

    protected $table = 'sms_settings';

    protected $fillable = [
        'tenant_id',
        'default_sender_id',
        'units_per_kes',
        'markup_type',
        'markup_value',
        'min_topup',
        'auto_notify_subscription_expiry',
        'auto_notify_payment_received',
        'auto_notify_invoice',
        'settings',
    ];

    protected $casts = [
        'units_per_kes' => 'float',
        'markup_value' => 'float',
        'min_topup' => 'float',
        'auto_notify_subscription_expiry' => 'boolean',
        'auto_notify_payment_received' => 'boolean',
        'auto_notify_invoice' => 'boolean',
        'settings' => 'array',
    ];

    /**
     * Tenant relationship.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
