<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Equipment Inventory Model
 * Centipid Billing: Track all ISP hardware — routers, modems, ONTs, CPEs, switches, cables.
 * @see https://docs.centipidbilling.com/network/equipment.md
 */
class EquipmentInventory extends Model
{
    use HasFactory;

    protected $table = 'equipment_inventory';

    protected $fillable = [
        'tenant_id', 'name', 'serial_number', 'mac_address',
        'type', 'brand', 'model', 'customer_id', 'router_id',
        'status', 'location', 'purchase_price', 'purchased_at', 'notes',
    ];

    protected $casts = [
        'purchase_price' => 'decimal:2',
        'purchased_at'   => 'date',
    ];

    public static array $types = [
        'router'       => 'Router / NAS (MikroTik)',
        'modem'        => 'Modem',
        'ont'          => 'ONT (Fiber Terminal)',
        'cpe'          => 'CPE (Customer Premises)',
        'switch'       => 'Network Switch',
        'cable'        => 'Cable Run',
        'access_point' => 'Wi-Fi Access Point',
        'other'        => 'Other',
    ];

    public static array $statuses = [
        'available' => 'emerald',
        'deployed'  => 'blue',
        'faulty'    => 'rose',
        'retired'   => 'slate',
    ];

    public function getTypeLabelAttribute(): string   { return self::$types[$this->type] ?? ucfirst($this->type); }
    public function getIsDeployedAttribute(): bool    { return $this->status === 'deployed'; }
    public function getIsFaultyAttribute(): bool      { return $this->status === 'faulty'; }

    public function scopeAvailable($query) { return $query->where('status', 'available'); }
    public function scopeDeployed($query)  { return $query->where('status', 'deployed'); }
    public function scopeFaulty($query)    { return $query->where('status', 'faulty'); }
    public function scopeOfType($query, string $type) { return $query->where('type', $type); }

    public function tenant(): BelongsTo   { return $this->belongsTo(Tenant::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function router(): BelongsTo   { return $this->belongsTo(Router::class); }
}
