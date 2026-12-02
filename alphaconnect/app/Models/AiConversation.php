<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    use BelongsToTenant;

    protected $table = 'ai_conversations';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'title',
        'provider',
        'model',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $conversation): void {
            $conversation->provider ??= 'gemini';
            $conversation->model ??= config('services.gemini.model', 'gemini-2.5-flash-lite');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id')->orderBy('created_at');
    }
}
