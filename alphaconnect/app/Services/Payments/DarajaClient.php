<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DarajaClient
{
    protected array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? config('services.mpesa', []);
    }

    /**
     * Get OAuth bearer token from Safaricom Daraja API.
     */
    public function getAccessToken(): ?string
    {
        $cacheKey = 'daraja_access_token_' . md5($this->config['consumer_key'] ?? '');

        return Cache::remember($cacheKey, 3300, function () {
            $consumerKey = $this->config['consumer_key'] ?? '';
            $consumerSecret = $this->config['consumer_secret'] ?? '';
            $authUrl = $this->config['auth_url'] ?? 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';

            if (empty($consumerKey) || empty($consumerSecret)) {
                Log::warning('DarajaClient: Consumer Key or Secret not configured.');
                return null;
            }

            try {
                $response = Http::withBasicAuth($consumerKey, $consumerSecret)
                    ->timeout(15)
                    ->withOptions($this->tlsOptions())
                    ->get($authUrl);

                if ($response->successful()) {
                    $data = $response->json();
                    return $data['access_token'] ?? null;
                }

                Log::error('DarajaClient auth failure: ' . $response->body());
                return null;
            } catch (\Throwable $e) {
                Log::error('DarajaClient auth exception: ' . $e->getMessage());
                return null;
            }
        });
    }

    /**
     * Normalize Kenyan phone numbers to the canonical 2547XXXXXXXX / 2541XXXXXXXX format.
     */
    public static function normalizePhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);

        if (str_starts_with($clean, '0')) {
            $clean = '254' . substr($clean, 1);
        } elseif (str_starts_with($clean, '7') || str_starts_with($clean, '1')) {
            $clean = '254' . $clean;
        }

        return $clean;
    }

    /**
     * Initiate Safaricom M-Pesa STK Push.
     *
     * @param string $phone Customer phone number
     * @param float $amount Amount in KES
     * @param string $accountReference Account reference / Site code
     * @param string $description Transaction description
     * @param string|null $callbackUrl Webhook callback URL
     * @return array Result outcome with success flag and correlation IDs
     */
    public function initiateStkPush(
        string $phone,
        float $amount,
        string $accountReference = 'ALPHACONNECT',
        string $description = 'Hotspot Package Purchase',
        ?string $callbackUrl = null
    ): array {
        $token = $this->getAccessToken();
        if (! $token) {
            return [
                'success' => false,
                'message' => 'Failed to obtain M-Pesa authorization token.',
                'response_code' => 'AUTH_ERROR',
            ];
        }

        $businessShortCode = $this->config['business_shortcode']
            ?? $this->config['shortcode']
            ?? '';
        $partyB = $this->config['till_number'] ?: $businessShortCode;
        $passkey = $this->config['passkey'] ?? '';
        $timestamp = date('YmdHis');
        $password = base64_encode($businessShortCode . $passkey . $timestamp);
        $normalizedPhone = self::normalizePhone($phone);
        $stkUrl = $this->config['stk_push_url'] ?? 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest';
        $finalCallbackUrl = $callbackUrl ?: ($this->config['callback_url'] ?? url('/payment/callback/mpesa'));

        if ($callbackUrl === null || str_contains($finalCallbackUrl, '/payment/callback/mpesa')) {
            $callbackSecret = (string) ($this->config['callback_secret'] ?? '');
            if ($callbackSecret !== '' && ! str_contains($finalCallbackUrl, 'k=')) {
                $separator = str_contains($finalCallbackUrl, '?') ? '&' : '?';
                $finalCallbackUrl .= $separator . 'k=' . urlencode($callbackSecret);
            }
        }

        $payload = [
            'BusinessShortCode' => $businessShortCode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => $this->config['transaction_type'] ?? 'CustomerBuyGoodsOnline',
            'Amount' => max(1, (int) round($amount)),
            'PartyA' => $normalizedPhone,
            'PartyB' => $partyB,
            'PhoneNumber' => $normalizedPhone,
            'CallBackURL' => $finalCallbackUrl,
            'AccountReference' => substr($accountReference, 0, 12),
            'TransactionDesc' => substr($description, 0, 32),
        ];

        try {
            $response = Http::withToken($token)
                ->timeout(30)
                ->withOptions($this->tlsOptions())
                ->post($stkUrl, $payload);

            $data = $response->json();

            if ($response->successful() && isset($data['ResponseCode']) && (string) $data['ResponseCode'] === '0') {
                return [
                    'success' => true,
                    'checkout_request_id' => $data['CheckoutRequestID'] ?? null,
                    'merchant_request_id' => $data['MerchantRequestID'] ?? null,
                    'customer_message' => $data['CustomerMessage'] ?? 'Please check your phone and enter your M-Pesa PIN.',
                    'response_code' => $data['ResponseCode'],
                    'response_description' => $data['ResponseDescription'] ?? null,
                ];
            }

            $errorMessage = $data['errorMessage'] ?? $data['ResponseDescription'] ?? 'Failed to initiate M-Pesa payment.';
            Log::warning('Daraja STK Push rejected: ' . json_encode($data));

            return [
                'success' => false,
                'message' => $errorMessage,
                'response_code' => $data['ResponseCode'] ?? 'ERROR',
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Daraja STK Push exception: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Network error connecting to M-Pesa: ' . $e->getMessage(),
                'response_code' => 'EXCEPTION',
            ];
        }
    }

    /**
     * Query status of an ongoing STK Push request.
     */
    public function queryStkPush(string $checkoutRequestId): array
    {
        $token = $this->getAccessToken();
        if (! $token) {
            return ['success' => false, 'message' => 'Auth token unavailable'];
        }

        $businessShortCode = $this->config['business_shortcode']
            ?? $this->config['till_number']
            ?? $this->config['shortcode']
            ?? '';
        $passkey = $this->config['passkey'] ?? '';
        $timestamp = date('YmdHis');
        $password = base64_encode($businessShortCode . $passkey . $timestamp);
        $queryUrl = $this->config['stk_query_url'] ?? 'https://api.safaricom.co.ke/mpesa/stkpushquery/v1/query';

        $payload = [
            'BusinessShortCode' => $businessShortCode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutRequestId,
        ];

        try {
            $response = Http::withToken($token)
                ->timeout(15)
                ->withOptions($this->tlsOptions())
                ->post($queryUrl, $payload);
            return $response->json() ?? [];
        } catch (\Throwable $e) {
            Log::error('Daraja Query exception: ' . $e->getMessage());
            return ['ResultCode' => -1, 'ResultDesc' => $e->getMessage()];
        }
    }

    /**
     * Keep TLS verification enabled while supplying the local CA bundle used
     * by the Windows PHP runtime.
     */
    private function tlsOptions(): array
    {
        $caBundle = $this->config['ca_bundle'] ?? null;

        return $caBundle && is_file($caBundle) ? ['verify' => $caBundle] : [];
    }
}
