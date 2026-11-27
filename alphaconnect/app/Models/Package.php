<?php

namespace App\Models;

/**
 * Package Model
 * Represents an Internet Plan / Package entity matching Centipid Billing documentation naming conventions.
 * Maps directly to plans table while providing Centipid Package terminology methods.
 */
class Package extends Plan
{
    protected $table = 'plans';

    /**
     * Scope query to public packages
     */
    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function hotspotThemes()
    {
        return $this->belongsToMany(\App\Models\HotspotTheme::class, 'hotspot_theme_plan', 'plan_id', 'hotspot_theme_id');
    }

    public function scopeHotspotVisible($query)
    {
        return $query->where('is_hotspot_visible', true);
    }
}
