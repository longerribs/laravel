<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies inbound Safaricom Daraja callbacks using:
 * 1. Source IP allowlist (services.mpesa.callback_ips)
 * 2. Shared callback URL secret token (?k=<secret>)
 */
class VerifyMpesaCallback
{
    public function handle(Request $request, Closure $next, string $channel = 'default'): Response
    {
        $allowedIps = config('services.mpesa.callback_ips', []);
        if (is_array($allowedIps) && count($allowedIps) > 0) {
            $clientIp = (string) $request->ip();
            if ($clientIp === '' || ! IpUtils::checkIp($clientIp, $allowedIps)) {
                Log::warning('VerifyMpesaCallback: Rejected request from non-allowlisted IP.', [
                    'ip' => $clientIp,
                    'path' => $request->path(),
                ]);

                return response()->json([
                    'ResultCode' => 1,
                    'ResultDesc' => 'Forbidden',
                ], 403);
            }
        }

        $expectedSecret = $channel === 'sms_topup'
            ? (string) (config('services.mpesa.sms_topup_callback_secret') ?: config('services.mpesa.callback_secret', ''))
            : (string) config('services.mpesa.callback_secret', '');

        if ($expectedSecret !== '') {
            $providedSecret = (string) $request->query('k', '');
            if ($providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
                Log::warning('VerifyMpesaCallback: Rejected request with missing or invalid callback secret.', [
                    'ip' => $request->ip(),
                    'path' => $request->path(),
                ]);

                return response()->json([
                    'ResultCode' => 1,
                    'ResultDesc' => 'Forbidden',
                ], 403);
            }
        }

        return $next($request);
    }
}

