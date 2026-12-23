<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyHotspotRadiusAuthorizationToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = (string) config('hotspot.radius_authorization_token', '');
        $provided = (string) $request->bearerToken();

        if ($configured === '' || $provided === '' || ! hash_equals($configured, $provided)) {
            return response()->json(['decision' => 'reject'], 401);
        }

        return $next($request);
    }
}
