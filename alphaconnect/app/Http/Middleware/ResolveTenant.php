<?php

namespace App\Http\Middleware;

use App\Services\Tenants\TenantResolver;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(
        private TenantContext $context,
        private TenantResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $tenant = $this->resolver->resolveByHostname($host);

        abort_unless($tenant, 404, 'ISP not found on this platform.');

        abort_unless(
            in_array($tenant->status, ['active', 'trial'], true),
            403,
            'This ISP account is suspended.'
        );

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}

