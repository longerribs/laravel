<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotThemeSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'theme_id',
        'setting_key',
        'setting_value',
        'setting_group',
    ];

    public function theme(): BelongsTo
    {
        return $this->belongsTo(HotspotTheme::class, 'theme_id');
    }
}
