<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Observers\DashboardCacheObserver;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\AI\ModelRouter;
use App\Services\AI\Tools\Read\AiBillingStatusTool;
use App\Services\AI\Tools\Read\CustomerAnalyticsTool;
use App\Services\AI\Tools\Read\FindExpiringCustomersTool;
use App\Services\AI\Tools\Read\FindPppoeServiceTool;
use App\Services\AI\Tools\Read\InsightsTargetsTool;
use App\Services\AI\Tools\Read\ListHotspotSessionsTool;
use App\Services\AI\Tools\Read\ListPppoeServicesTool;
use App\Services\AI\Tools\Read\ListPppoeSessionsTool;
use App\Services\AI\Tools\Read\NetworkTelemetryTool;
use App\Services\AI\Tools\Read\PppoeUsageTool;
use App\Services\AI\Tools\Read\RevenueReportTool;
use App\Services\AI\Tools\Read\RouterHealthTool;
use App\Services\AI\Tools\Read\RouterPerformanceTool;
use App\Services\AI\Tools\Read\SmsBalanceTool;
use App\Services\AI\Tools\Read\SmsQuoteTool;
use App\Services\AI\Tools\Read\TopPerformersTool;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\Write\AddSubscriberNoteTool;
use App\Services\AI\Tools\Write\AssignTicketTool;
use App\Services\AI\Tools\Write\ChangeSubscriberPackageTool;
use App\Services\AI\Tools\Write\CompensateSubscribersTool;
use App\Services\AI\Tools\Write\CreateLeadTool;
use App\Services\AI\Tools\Write\CreateTicketTool;
use App\Services\AI\Tools\Write\DeleteSubscriberTool;
use App\Services\AI\Tools\Write\DeleteVoucherTool;
use App\Services\AI\Tools\Write\ExtendSubscriberValidityTool;
use App\Services\AI\Tools\Write\GenerateRouterScriptTool;
use App\Services\AI\Tools\Write\GenerateVouchersTool;
use App\Services\AI\Tools\Write\NotifyExpiringCustomersTool;
use App\Services\AI\Tools\Write\ProvisionRouterTool;
use App\Services\AI\Tools\Write\ReactivatePppoeTool;
use App\Services\AI\Tools\Write\ReplyTicketTool;
use App\Services\AI\Tools\Write\SaveInsightsTargetsTool;
use App\Services\AI\Tools\Write\SendSmsTool;
use App\Services\AI\Tools\Write\SuspendPppoeTool;
use App\Services\AI\Tools\Write\TerminatePppoeSessionTool;
use App\Services\AI\Tools\Write\TerminatePppoeTool;
use App\Services\AI\Tools\Write\UpdateLeadTool;
use App\Services\AI\Tools\Write\UpdateTicketStatusTool;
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
        $this->app->bind(AiProviderInterface::class, ModelRouter::class);

        $this->app->singleton(ToolRegistry::class, function ($app): ToolRegistry {
            return new ToolRegistry([
                // Phase A (12 tools)
                $app->make(RevenueReportTool::class),
                $app->make(TopPerformersTool::class),
                $app->make(NetworkTelemetryTool::class),
                $app->make(RouterPerformanceTool::class),
                $app->make(RouterHealthTool::class),
                $app->make(CustomerAnalyticsTool::class),
                $app->make(InsightsTargetsTool::class),
                $app->make(ListPppoeServicesTool::class),
                $app->make(FindPppoeServiceTool::class),
                $app->make(ListPppoeSessionsTool::class),
                $app->make(PppoeUsageTool::class),
                $app->make(ListHotspotSessionsTool::class),
                $app->make(FindExpiringCustomersTool::class),
                // Phase B (3 tools + R1 canary)
                $app->make(SmsBalanceTool::class),
                $app->make(SmsQuoteTool::class),
                $app->make(AiBillingStatusTool::class),
                $app->make(SaveInsightsTargetsTool::class),
                // Step 2: R2 (Notes, Tickets, Leads)
                $app->make(AddSubscriberNoteTool::class),
                $app->make(CreateTicketTool::class),
                $app->make(ReplyTicketTool::class),
                $app->make(AssignTicketTool::class),
                $app->make(UpdateTicketStatusTool::class),
                $app->make(CreateLeadTool::class),
                $app->make(UpdateLeadTool::class),
                // Step 3: R3 (SMS, Vouchers, Subscriptions)
                $app->make(SendSmsTool::class),
                $app->make(NotifyExpiringCustomersTool::class),
                $app->make(GenerateVouchersTool::class),
                $app->make(ExtendSubscriberValidityTool::class),
                $app->make(ChangeSubscriberPackageTool::class),
                $app->make(CompensateSubscribersTool::class),
                // Step 4: R4 (Destructive & Provisioning)
                $app->make(SuspendPppoeTool::class),
                $app->make(ReactivatePppoeTool::class),
                $app->make(TerminatePppoeTool::class),
                $app->make(TerminatePppoeSessionTool::class),
                $app->make(DeleteVoucherTool::class),
                $app->make(DeleteSubscriberTool::class),
                $app->make(GenerateRouterScriptTool::class),
                $app->make(ProvisionRouterTool::class),
            ]);
        });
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
