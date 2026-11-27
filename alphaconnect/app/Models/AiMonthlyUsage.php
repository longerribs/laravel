<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiMonthlyUsage extends Model
{
    protected $fillable = [
        'user_id',
        'month_key',
        'message_count',
    ];

    protected function casts(): array
    {
        return [
            'message_count' => 'integer',
        ];
    }
}