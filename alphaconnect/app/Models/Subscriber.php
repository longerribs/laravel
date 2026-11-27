<?php

namespace App\Models;

/**
 * Subscriber Model
 * Represents an ISP Subscriber entity matching Centipid Billing documentation naming conventions.
 * Maps directly to Customer model/table while providing Centipid Subscriber terminology methods.
 */
class Subscriber extends Customer
{
    protected $table = 'customers';

    /**
     * Scope query to subscriber type (pppoe, hotspot, binding)
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('connection_type', strtolower($type));
    }

    /**
     * Scope query to active subscribers
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
