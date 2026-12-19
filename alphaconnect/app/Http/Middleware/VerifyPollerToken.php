<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPollerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = (string) config('routeros.poller_token', '');
        $provided = (string) $request->bearerToken();

        if ($configured === '' || $provided === '' || ! hash_equals($configured, $provided)) {
            return response()->json(['error' => 'Unauthorized poller token.'], 401);
        }

        return $next($request);
    }
}
