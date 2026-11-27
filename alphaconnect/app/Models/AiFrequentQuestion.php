<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiFrequentQuestion extends Model
{
    protected $fillable = [
        'tenant_scope',
        'question_hash',
        'question',
        'ask_count',
        'last_asked_at',
    ];

    protected $casts = [
        'ask_count' => 'integer',
        'last_asked_at' => 'datetime',
    ];
}