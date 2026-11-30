<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Observers\DashboardCacheObserver;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Invalidate tenant dashboard cache upon mutations
        Payment::observe(DashboardCacheObserver::class);
        Invoice::observe(DashboardCacheObserver::class);
        Customer::observe(DashboardCacheObserver::class);
    }
}
