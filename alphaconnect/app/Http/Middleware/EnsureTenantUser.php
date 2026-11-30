<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    public function __construct(
        private TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $tenantId = $this->context->id();

        $belongs = $user->tenantUsers()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->exists();

        abort_unless($belongs, 403, 'You do not have access to this ISP account.');

        if ($request->hasSession()) {
            $request->session()->put('active_tenant_id', $tenantId);
        }

        return $next($request);
    }
}

