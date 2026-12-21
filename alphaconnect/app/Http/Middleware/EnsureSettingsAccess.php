<?php

namespace App\Http\Middleware;

use App\Models\TenantUser;
use App\Services\Tenancy\ActiveTenantResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSettingsAccess
{
    public function __construct(
        private ActiveTenantResolver $tenantResolver,
    ) {}

    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! Auth::guard('web')->check()) {
            abort(403, 'Settings administration requires an authenticated web session.');
        }

        $tenant = $this->tenantResolver->resolve($user);

        if (! $tenant) {
            abort(409, 'An active tenant and active membership are required.');
        }

        $membership = TenantUser::where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            abort(403, 'You do not have access to this tenant.');
        }

        $allowedRoles = [];
        foreach ($roles as $roleGroup) {
            foreach (explode(',', (string) $roleGroup) as $role) {
                $role = trim($role);
                if ($role !== '') {
                    $allowedRoles[] = $role;
                }
            }
        }

        if ($allowedRoles === []) {
            $allowedRoles = ['owner', 'admin'];
        }

        if (! in_array($membership->role, $allowedRoles, true)) {
            abort(403, 'You do not have permission to administer these settings.');
        }

        $request->attributes->set('tenant_id', $tenant->id);
        $request->attributes->set('tenant_role', $membership->role);

        return $next($request);
    }
}
