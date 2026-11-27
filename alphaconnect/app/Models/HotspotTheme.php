<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class HotspotTheme extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'config',
        'template',
        'layout',
        'status',
        'is_default',
    ];

    protected $casts = [
        'config' => 'array',
        'is_default' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function portals(): HasMany
    {
        return $this->hasMany(HotspotPortal::class, 'theme_id');
    }

    public function settings(): HasMany
    {
        return $this->hasMany(HotspotThemeSetting::class, 'theme_id');
    }

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'hotspot_theme_plan', 'hotspot_theme_id', 'plan_id');
    }

    public function getResolvedConfigAttribute(): array
    {
        $settings = $this->settings()->get()->mapWithKeys(function ($setting) {
            return [$setting->setting_key => $setting->setting_value];
        })->all();

        return array_replace_recursive($this->config ?? [], $settings);
    }
}
