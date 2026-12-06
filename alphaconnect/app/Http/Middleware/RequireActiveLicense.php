<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\Licensing\PlatformLicensingService;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveLicense
{
    /**
     * Handle an incoming request.
     * Block operational system access if the tenant's license or trial is expired.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Identify the current tenant from TenantContext first, falling back to user session
        $context = app(TenantContext::class);
        $tenant = $context->hasTenant() ? $context->get() : null;

        if (! $tenant) {
            $tenantId = $request->user()?->tenant_id;
            if (! $tenantId) {
                abort(403, 'An active tenant membership is required.');
            }

            $tenant = Tenant::query()->find($tenantId);
        }

        if (! $tenant) {
            abort(403, 'The selected tenant is unavailable.');
        }

        $licensingService = app(PlatformLicensingService::class);
        $license = $licensingService->getOrInitLicense($tenant);

        if ($license->isExpired()) {
            // Allow routes required to pay, review billing, manage profile or authenticate
            $exemptRouteNames = [
                'dashboard',
                'billing.index',
                'platform.invoices.index',
                'platform.invoices.ai_quote',
                'platform.invoices.pay',
                'platform.invoices.payment_status',
                'platform.invoices.pdf',
                'payments.index',
                'payments.pay',
                'invoices.index',
                'invoices.pay',
                'profile.edit',
                'profile.update',
                'profile.destroy',
                'logout',
            ];

            $currentRoute = $request->route()?->getName();

            if (in_array($currentRoute, $exemptRouteNames, true)) {
                return $next($request);
            }

            // For JSON/API requests, return 403 Forbidden with licensing message
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => 'license_expired',
                    'message' => 'AlphaConnect platform license or free evaluation trial has expired. Please renew your subscription to access this resource.',
                    'redirect' => route('dashboard'),
                ], 403);
            }

            // For standard web page requests, redirect to dashboard where the renewal card is presented
            return redirect()->route('dashboard')
                ->with('error', 'Please settle your commercial renewal below to unlock all system features.')
                ->with('license_blocked', true);
        }

        return $next($request);
    }
}
