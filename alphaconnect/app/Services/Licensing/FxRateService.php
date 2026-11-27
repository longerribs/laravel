<?php

namespace App\Services\Licensing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FxRateService
{
    /**
     * Fetch the live USD to KES exchange rate.
     * Caches the rate for the configured TTL (default: 1 hour) with automatic fallback.
     */
    public function getUsdToKesRate(): array
    {
        $cacheKey = 'fx_rate_usd_kes';
        $cached = Cache::get($cacheKey);

        if ($cached && is_array($cached) && isset($cached['rate'])) {
            return $cached;
        }

        $apiUrl = config('licensing.fx_api_url', 'https://open.er-api.com/v6/latest/USD');
        $fallbackRate = (float) config('licensing.fx_fallback_rate', 129.50);

        try {
            $response = Http::timeout(5)->get($apiUrl);

            if ($response->successful()) {
                $data = $response->json();
                $rate = (float) ($data['rates']['KES'] ?? $fallbackRate);

                $result = [
                    'rate' => round($rate, 4),
                    'provider' => 'ExchangeRate-API',
                    'timestamp' => now()->toDateTimeString(),
                    'is_fallback' => false,
                ];

                $ttl = config('licensing.fx_cache_ttl', 3600);
                Cache::put($cacheKey, $result, $ttl);

                Log::channel('single')->info("[FxRateService] Live USD/KES FX rate fetched: {$rate}");
                return $result;
            }
        } catch (\Throwable $e) {
            Log::channel('single')->warning("[FxRateService] FX Rate API error: " . $e->getMessage() . ". Using fallback rate: {$fallbackRate}");
        }

        return [
            'rate' => $fallbackRate,
            'provider' => 'FallbackDefault',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ];
    }
}
