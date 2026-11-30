<?php

namespace App\Services\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;

class TenantResolver
{
    private const CACHE_TTL_SECONDS = 300;

    public function resolveByHostname(string $host): ?Tenant
    {
        $normalizedHost = $this->normalizeHost($host);

        if ($normalizedHost === '') {
            return null;
        }

        $tenantId = Cache::remember(
            $this->cacheKey($normalizedHost),
            self::CACHE_TTL_SECONDS,
            fn () => Domain::query()
                ->where('domain', $normalizedHost)
                ->value('tenant_id')
        );

        if (! $tenantId) {
            return null;
        }

        return Tenant::query()->find($tenantId);
    }

    public function flushDomainCache(string $host): void
    {
        $normalizedHost = $this->normalizeHost($host);

        if ($normalizedHost !== '') {
            Cache::forget($this->cacheKey($normalizedHost));
        }
    }

    private function normalizeHost(string $host): string
    {
        return strtolower(trim($host));
    }

    private function cacheKey(string $normalizedHost): string
    {
        return "tenant_domain:{$normalizedHost}";
    }
}

