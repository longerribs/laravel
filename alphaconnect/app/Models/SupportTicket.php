<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SupportTicket Model
 * Centipid Billing: Open, triage, communicate, resolve, and report on subscriber support work.
 * @see https://docs.centipidbilling.com/subscribers/tickets.md
 */
class SupportTicket extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id', 'customer_id', 'technician_id', 'ticket_number', 'subject', 'description',
        'status', 'priority', 'category', 'assigned_to', 'resolved_at',
    ];

    protected $casts = ['resolved_at' => 'datetime'];

    public static array $statuses = [
        'open'        => ['label' => 'Open',        'color' => 'blue'],
        'in_progress' => ['label' => 'In Progress', 'color' => 'amber'],
        'waiting'     => ['label' => 'Waiting',     'color' => 'purple'],
        'resolved'    => ['label' => 'Resolved',    'color' => 'emerald'],
        'closed'      => ['label' => 'Closed',      'color' => 'slate'],
    ];

    public static array $priorities = [
        'low' => 'slate', 'normal' => 'blue', 'high' => 'amber', 'urgent' => 'rose',
    ];

    /** Auto-generate ticket_number like TKT-2026-001 */
    protected static function booted(): void
    {
        static::creating(function (self $ticket) {
            if (empty($ticket->ticket_number)) {
                $year  = now()->year;
                $count = static::whereYear('created_at', $year)->count() + 1;
                $ticket->ticket_number = 'TKT-' . $year . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
            }
        });
    }

    public function getIsOpenAttribute(): bool    { return in_array($this->status, ['open', 'in_progress', 'waiting']); }
    public function getIsResolvedAttribute(): bool { return in_array($this->status, ['resolved', 'closed']); }

    public function scopeOpen($query)     { return $query->whereIn('status', ['open', 'in_progress', 'waiting']); }
    public function scopeResolved($query) { return $query->whereIn('status', ['resolved', 'closed']); }
    public function scopeUrgent($query)   { return $query->where('priority', 'urgent'); }

    public function tenant(): BelongsTo   { return $this->belongsTo(Tenant::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function technician(): BelongsTo { return $this->belongsTo(Technician::class, 'technician_id'); }
    public function assignments(): HasMany { return $this->hasMany(TicketAssignment::class, 'ticket_id'); }
    public function assignedTo(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function replies(): HasMany    { return $this->hasMany(TicketReply::class, 'ticket_id'); }
}
