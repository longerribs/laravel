<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotPortal extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'theme_id',
        'name',
        'slug',
        'status',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(HotspotTheme::class, 'theme_id');
    }
}
