<?php

namespace App\Jobs\Concerns;

use App\Models\Tenant;
use App\Tenancy\TenantContext;

trait InteractsWithTenantContext
{
    /**
     * Execute a job callback with TenantContext populated for the given tenant ID,
     * and always clear the context afterward so queue workers never leak state.
     */
    protected function runInTenantContext(?int $tenantId, callable $callback): mixed
    {
        $tenantContext = app(TenantContext::class);

        if ($tenantId) {
            $tenant = Tenant::find($tenantId);

            if ($tenant) {
                $tenantContext->set($tenant);
            }
        }

        try {
            return $callback();
        } finally {
            $tenantContext->clear();
        }
    }
}

