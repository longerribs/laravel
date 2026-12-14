<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiToolAction extends Model
{
    public const STATUS_PROPOSED = 'proposed';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_EXECUTED = 'executed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'conversation_id',
        'tool_call_id',
        'tool_name',
        'risk_tier',
        'status',
        'proposed_payload',
        'preview',
        'idempotency_key',
        'expires_at',
        'confirmed_at',
        'confirmed_by_user_id',
        'executed_at',
        'cancelled_at',
        'result',
        'error_code',
        'error_message',
    ];

    protected $casts = [
        'proposed_payload' => 'array',
        'preview' => 'array',
        'result' => 'array',
        'expires_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'executed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function toolCall(): BelongsTo
    {
        return $this->belongsTo(AiToolCall::class, 'tool_call_id');
    }
}

