<?php

namespace App\Http\Middleware;

use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $resolveTenant = function () use ($request): ?Tenant {
            $context = app(TenantContext::class);
            if ($context->hasTenant()) {
                return $context->get();
            }

            $user = $request->user();
            if ($user) {
                $tenantId = $user->tenant_id;

                return $tenantId ? Tenant::find($tenantId) : null;
            }

            return null;
        };

        return [
            ...parent::share($request),
            'auth' => function () use ($request, $resolveTenant): array {
                $tenant = $resolveTenant();

                return [
                    'user' => $request->user(),
                    'tenant' => $tenant ? [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'slug' => $tenant->slug,
                        'status' => $tenant->status,
                        'primary_domain' => $tenant->primaryDomain()->value('domain'),
                    ] : null,
                ];
            },
            'tenantName' => fn () => $resolveTenant()?->name ?? '',
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'success' => fn () => $request->session()->get('success'),
                'license_blocked' => fn () => $request->session()->get('license_blocked'),
            ],
            'smsBalance' => function () use ($resolveTenant): float {
                $tenant = $resolveTenant();

                return $tenant
                    ? (float) (SmsWallet::where('tenant_id', $tenant->id)->value('balance_units') ?? 0.0)
                    : 0.0;
            },
        ];
    }
}
