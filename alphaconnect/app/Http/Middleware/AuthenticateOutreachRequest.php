<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\TenantApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * AuthenticateOutreachRequest
 *
 * Allows authentication via:
 * 1. Active Web Session (cookie-based session auth from Vue/Inertia UI)
 * 2. Personal Access Token (Sanctum)
 * 3. Tenant API Key (Authorization: Bearer apk_live_... / X-API-KEY header)
 */
class AuthenticateOutreachRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Check if user is already authenticated via Web Session or Sanctum
        if ($user = $request->user()) {
            $tenantId = (int) ($user->tenant_id ?: (Tenant::value('id') ?? 1));
            $request->attributes->set('tenant_id', $tenantId);
            $request->attributes->set('auth_method', 'web_session');
            return $next($request);
        }

        // 2. Check for Tenant API Key in Authorization Bearer or X-API-KEY header
        $bearerToken = $request->bearerToken() ?: $request->header('X-API-KEY');

        if (!empty($bearerToken)) {
            $token = trim((string) $bearerToken);

            $internalKey = TenantApiKey::where('api_key', $token)
                ->where('status', 'active')
                ->first();

            if ($internalKey) {
                $internalKey->updateQuietly(['last_used_at' => now()]);
                $request->attributes->set('tenant_id', (int) $internalKey->tenant_id);
                $request->attributes->set('api_key_id', (int) $internalKey->id);
                $request->attributes->set('auth_method', 'tenant_api_key');
                return $next($request);
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Unauthenticated. Please log in or provide a valid Bearer API key.',
        ], 401);
    }
}
