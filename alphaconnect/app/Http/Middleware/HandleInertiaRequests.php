<?php

namespace App\Http\Middleware;

use App\Models\SmsWallet;
use App\Models\Tenant;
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
        $user = $request->user();
        $smsBalance = 0.0;
        $tenant = null;
        if ($user) {
            $tenantId = (int) (! empty($user->tenant_id) ? $user->tenant_id : (Tenant::value('id') ?? 1));
            $smsBalance = (float) (SmsWallet::where('tenant_id', $tenantId)->value('balance_units') ?? 0.0);
            $tenant = Tenant::find($tenantId);
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'tenant' => $tenant ? [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'status' => $tenant->status,
                ] : null,
            ],
            'tenantName' => $tenant?->name ?? '',
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'success' => fn () => $request->session()->get('success'),
                'license_blocked' => fn () => $request->session()->get('license_blocked'),
            ],
            'smsBalance' => $smsBalance,
        ];
    }
}
