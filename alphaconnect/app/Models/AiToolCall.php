<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiToolCall extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'conversation_id',
        'message_id',
        'request_id',
        'turn_index',
        'call_index',
        'tool_name',
        'risk_tier',
        'status',
        'arguments',
        'result',
        'error_code',
        'error_message',
        'latency_ms',
        'rows_returned',
        'truncated',
        'created_at',
    ];

    protected $casts = [
        'arguments' => 'array',
        'result' => 'array',
        'truncated' => 'boolean',
        'turn_index' => 'integer',
        'call_index' => 'integer',
        'latency_ms' => 'integer',
        'rows_returned' => 'integer',
        'created_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'message_id');
    }
}

