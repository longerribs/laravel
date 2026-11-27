<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TvDevice extends Model
{
    use HasFactory;

    protected $table = 'tv_devices';

    protected $fillable = [
        'tenant_id',
        'site_id',
        'customer_id',
        'plan_id',
        'hotspot_access_id',
        'transaction_id',
        'mac_address',
        'device_name',
        'phone_number',
        'status',
        'starts_at',
        'expires_at',
        'meta',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'meta' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(HotspotSite::class, 'site_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function hotspotAccess(): BelongsTo
    {
        return $this->belongsTo(HotspotAccess::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(TransActionKe::class, 'transaction_id');
    }

    /**
     * Normalize MAC address to standard colon-separated uppercase format: XX:XX:XX:XX:XX:XX
     */
    public static function normalizeMac(string $mac): string
    {
        $clean = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));
        if (strlen($clean) !== 12) {
            return strtoupper(trim($mac));
        }

        return implode(':', str_split($clean, 2));
    }

    /**
     * Validate if string is a valid IEEE 802 MAC address
     */
    public static function isValidMac(string $mac): bool
    {
        $normalized = self::normalizeMac($mac);
        return (bool) preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $normalized);
    }
}
