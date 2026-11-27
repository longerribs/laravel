<?php

namespace App\Services\Sms;

use App\Services\Payments\DarajaClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Service class for dispatching SMS notifications via TalkSasa Bulk SMS API v3.
 *
 * Credentials and settings are loaded from config('services.talksasa') / .env:
 *   - TALKSASA_URL (default: https://bulksms.talksasa.com/api/v3/sms/send)
 *   - TALKSASA_API_KEY
 *   - TALKSASA_SENDER_ID (default: TalkSasa)
 *
 * All SMS dispatches, payloads, and provider responses are logged to the dedicated
 * log channel 'sms' (storage/logs/sms.log) for auditing and follow-up.
 */
class TalkSasaSmsService
{
    protected string $url;
    protected ?string $apiKey;
    protected string $defaultSenderId;

    public function __construct()
    {
        $this->url = config('services.talksasa.url', 'https://bulksms.talksasa.com/api/v3/sms/send');
        $this->apiKey = config('services.talksasa.api_key');
        $this->defaultSenderId = config('services.talksasa.sender_id', 'TalkSasa');
    }

    /**
     * Dispatch an SMS message to a recipient phone number via TalkSasa API.
     *
     * @param string      $phone     Target phone number (normalized to 2547XXXXXXXX)
     * @param string      $message   The text message payload
     * @param string|null $senderId  Optional custom sender ID (defaults to config TALKSASA_SENDER_ID)
     * @return array                 ['success' => bool, 'message' => string, 'response' => array|null]
     */
    public function sendSms(string $phone, string $message, ?string $senderId = null): array
    {
        $normalizedPhone = DarajaClient::normalizePhone($phone);
        $sender = $senderId ?: $this->defaultSenderId;

        // Guard 1: Validate recipient phone number format
        if (empty($normalizedPhone) || strlen($normalizedPhone) < 9) {
            $errorMsg = "Invalid recipient phone number provided: '{$phone}'.";
            Log::channel('sms')->warning("[TalkSasa SMS] Dispatch skipped: {$errorMsg}");

            return [
                'success' => false,
                'message' => $errorMsg,
                'response' => null,
            ];
        }

        // Guard 2: Check if TalkSasa API key is configured
        if (empty($this->apiKey)) {
            $errorMsg = 'TalkSasa API Key (TALKSASA_API_KEY) is not set in .env.';
            Log::channel('sms')->warning("[TalkSasa SMS] Dispatch skipped to [{$normalizedPhone}]: {$errorMsg}");

            return [
                'success' => false,
                'message' => $errorMsg,
                'response' => null,
            ];
        }

        $payload = [
            'recipient' => $normalizedPhone,
            'sender_id' => $sender,
            'message'   => $message,
            'type'      => 'plain',
        ];

        Log::channel('sms')->info("[TalkSasa SMS] Initiating dispatch to [{$normalizedPhone}] via sender [{$sender}].", [
            'recipient' => $normalizedPhone,
            'sender_id' => $sender,
            'message_length' => strlen($message),
        ]);

        try {
            $http = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ])->timeout(10);

            // In local environment, disable SSL verification if local CA bundle is unverified
            if (app()->environment('local')) {
                $http = $http->withoutVerifying();
            }

            $response = $http->post($this->url, $payload);

            $status = $response->status();
            $body   = $response->json() ?? [];

            $isSuccess = $response->successful() && (
                (isset($body['status']) && ($body['status'] === 'success' || $body['status'] === true)) ||
                (isset($body['success']) && $body['success'] === true)
            );

            if ($isSuccess) {
                Log::channel('sms')->info("[TalkSasa SMS] Dispatch SUCCESS to [{$normalizedPhone}] (HTTP {$status}).", [
                    'recipient' => $normalizedPhone,
                    'response'  => $body,
                ]);

                return [
                    'success'  => true,
                    'message'  => 'SMS dispatched successfully.',
                    'response' => $body,
                ];
            }

            Log::channel('sms')->error("[TalkSasa SMS] Dispatch FAILED to [{$normalizedPhone}] (HTTP {$status}).", [
                'recipient' => $normalizedPhone,
                'status'    => $status,
                'response'  => $body,
            ]);

            return [
                'success'  => false,
                'message'  => $body['message'] ?? 'Provider returned non-success status.',
                'response' => $body,
            ];

        } catch (\Throwable $e) {
            Log::channel('sms')->error("[TalkSasa SMS] HTTP Exception during dispatch to [{$normalizedPhone}]: " . $e->getMessage(), [
                'exception' => $e->getMessage(),
                'recipient' => $normalizedPhone,
            ]);

            return [
                'success'  => false,
                'message'  => 'HTTP request exception: ' . $e->getMessage(),
                'response' => null,
            ];
        }
    }
}
