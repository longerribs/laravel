<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Payments\DarajaClient;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Technician extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'phone',
        'status',
        'notes',
    ];

    protected $casts = [
        'status' => 'string',
    ];

    /**
     * Always format/normalize phone number before saving.
     */
    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = $value ? DarajaClient::normalizePhone($value) : '';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'technician_id');
    }

    public function openTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'technician_id')
            ->whereIn('status', ['open', 'in_progress', 'waiting']);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class, 'technician_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function getIsActiveAttribute(): bool
    {
        return $this->status === 'active';
    }
}

