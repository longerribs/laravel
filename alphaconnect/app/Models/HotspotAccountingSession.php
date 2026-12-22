<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotAccountingSession extends Model
{
    protected $table = 'hotspot_accounting_sessions';

    protected $fillable = [
        'tenant_id',
        'hotspot_access_id',
        'nas_identity',
        'acctuniqueid',
        'username',
        'observed_session_seconds',
        'observed_input_octets',
        'observed_output_octets',
        'last_acct_at',
        'stopped_at',
        'is_stopped',
    ];

    protected $casts = [
        'observed_session_seconds' => 'integer',
        'observed_input_octets' => 'integer',
        'observed_output_octets' => 'integer',
        'last_acct_at' => 'datetime',
        'stopped_at' => 'datetime',
        'is_stopped' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function access(): BelongsTo
    {
        return $this->belongsTo(HotspotAccess::class, 'hotspot_access_id');
    }
}
