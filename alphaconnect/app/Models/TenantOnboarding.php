<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantOnboarding extends Model
{
    protected $fillable = [
        'tenant_id',
        'status',
        'current_stage',
        'completed_steps',
        'attempts',
        'started_at',
        'completed_at',
        'failed_at',
        'failure_code',
        'failure_message',
        'welcome_sms_attempted_at',
        'welcome_sms_sent_at',
        'welcome_sms_error',
    ];

    protected function casts(): array
    {
        return [
            'completed_steps' => 'array',
            'attempts' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
            'welcome_sms_attempted_at' => 'datetime',
            'welcome_sms_sent_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
