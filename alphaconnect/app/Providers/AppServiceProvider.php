<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Observers\DashboardCacheObserver;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        RateLimiter::for('ai-chat', function (Request $request): array {
            $userId = $request->user()?->getAuthIdentifier() ?? $request->ip();
            $tenantId = $request->user()?->tenant_id ?? 'none';

            return [
                Limit::perMinute((int) config('ai.rate_limits.chat_per_minute', 10))
                    ->by('user:'.$userId),
                Limit::perMinute((int) config('ai.rate_limits.chat_tenant_per_minute', 120))
                    ->by('tenant:'.$tenantId),
            ];
        });

        RateLimiter::for('ai-suggestions', function (Request $request): array {
            $userId = $request->user()?->getAuthIdentifier() ?? $request->ip();
            $tenantId = $request->user()?->tenant_id ?? 'none';

            return [
                Limit::perMinute((int) config('ai.rate_limits.suggestions_per_minute', 5))
                    ->by('user:'.$userId),
                Limit::perMinute((int) config('ai.rate_limits.suggestions_tenant_per_minute', 60))
                    ->by('tenant:'.$tenantId),
            ];
        });
    }
}
