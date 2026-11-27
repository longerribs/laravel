<?php

namespace App\Observers;

use App\Services\Dashboard\DashboardCacheService;
use Illuminate\Database\Eloquent\Model;

class DashboardCacheObserver
{
    public function __construct(
        protected DashboardCacheService $cacheService
    ) {}

    public function saved(Model $model): void
    {
        $this->invalidate($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidate($model);
    }

    protected function invalidate(Model $model): void
    {
        $tenantId = $model->tenant_id ?? null;
        if ($tenantId) {
            $this->cacheService->invalidateTenant($tenantId);
        }
    }
}

