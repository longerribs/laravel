<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SettingsAuditLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'actor_id',
        'resource',
        'action',
        'before_values',
        'after_values',
        'outcome',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'before_values' => 'array',
        'after_values' => 'array',
    ];
}
