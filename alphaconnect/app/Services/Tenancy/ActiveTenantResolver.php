<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;

class ActiveTenantResolver
{
    public function resolve(User $user): ?Tenant
    {
        $tenantId = $user->tenant_id;

        if (! $tenantId) {
            return null;
        }

        $tenant = Tenant::find($tenantId);

        if (! $tenant || ! in_array($tenant->status, ['active', 'trial'], true)) {
            return null;
        }

        $membership = $user->tenantUsers()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->first();

        return $membership ? $tenant : null;
    }
}
