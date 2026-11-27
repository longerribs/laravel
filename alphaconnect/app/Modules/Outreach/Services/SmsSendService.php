<?php

namespace App\Modules\Outreach\Services;

use App\Jobs\SendSmsJob;
use App\Models\Customer;
use App\Models\SmsAttempt;
use App\Models\HotspotAccess;
use App\Models\SmsProviderLog;
use App\Models\SmsRequest;
use App\Models\SmsSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SmsSendService
 *
 * Coordinates SMS number normalization, variable substitution,
 * unit reservations, request record creation, and queue job dispatching.
 */
class SmsSendService
{
    public function __construct(
        protected SmsWalletService $walletService,
        protected SmsPricingService $pricingService
    ) {}

    /**
     * Normalize phone number to international E.164 Kenyan format (254XXXXXXXXX).
     *
     * @param string $phone
     * @return string
     */
    public function formatPhone(string $phone): string
    {
        // Strip non-digits
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // Convert leading 0 to 254
        if (str_starts_with($phone, '0')) {
            $phone = '254' . substr($phone, 1);
        }

        // Convert 9-digit Kenyan numbers (7XXXXXXXX or 1XXXXXXXX)
        if (strlen($phone) === 9) {
            $phone = '254' . $phone;
        }

        // Convert +254 (if already captured)
        if (str_starts_with($phone, '+254')) {
            $phone = substr($phone, 1);
        }

        return $phone;
    }

    /**
     * Replace dynamic `@variable` tokens in template messages.
     * Supported: @first_name, @name, @account_number, @username, @password, @expiry_date, @plan_name
     *
     * @param string $template
     * @param array $params
     * @return string
     */
    public function replacePlaceholders(string $template, array $params = []): string
    {
        $replacements = [
            '@first_name'      => $params['first_name'] ?? (($params['name'] ?? null) ? explode(' ', $params['name'])[0] : 'Subscriber'),
            '@name'            => $params['name'] ?? 'Subscriber',
            '@account_number'  => $params['account_number'] ?? '',
            '@username'        => $params['username'] ?? ($params['account_number'] ?? ''),
            '@password'        => $params['password'] ?? '',
            '@expiry_date'     => $params['expiry_date'] ?? '',
            '@plan_name'       => $params['plan_name'] ?? '',
            '@phone'           => $params['phone'] ?? '',
            '@days_overdue'    => (string) ($params['days_overdue'] ?? '0'),
            '@days_left'       => (string) ($params['days_left'] ?? '0'),
            '@grace_days'      => (string) ($params['grace_days'] ?? '7'),
            '@grace_end_date'  => $params['grace_end_date'] ?? '',
            '@suspension_date' => $params['suspension_date'] ?? '',
            '@sender'          => $params['sender'] ?? ($params['sender_id'] ?? 'AlphaConnect'),
        ];

        return strtr($template, $replacements);
    }

    /**
     * Dispatch a single SMS for a tenant.
     *
     * @param int $tenantId
     * @param string $recipient
     * @param string $message
     * @param string|null $senderId
     * @param int|null $customerId
     * @return array [success => bool, message => string, sms_request => ?SmsRequest]
     */
    public function sendSingle(
        int $tenantId,
        string $recipient,
        string $message,
        ?string $senderId = null,
        ?int $customerId = null
    ): array {
        $formattedPhone = $this->formatPhone($recipient);

        if (strlen($formattedPhone) < 10) {
            return [
                'success' => false,
                'message' => "Invalid recipient phone number: {$recipient}",
                'sms_request' => null,
            ];
        }

        // Resolve default sender ID if not provided
        if (empty($senderId)) {
            $settings = $this->pricingService->getSettings($tenantId);
            $senderId = $settings->default_sender_id ?: 'TALKSASA';
        }

        $segments = $this->pricingService->calculateSegments($message);
        $costUnits = (float) $segments;
        $reference = 'req_' . bin2hex(random_bytes(8));

        // Attempt to reserve units
        $reserved = $this->walletService->reserveUnits(
            $tenantId,
            $costUnits,
            $reference,
            "SMS reservation for {$formattedPhone}"
        );

        if (!$reserved) {
            return [
                'success' => false,
                'message' => 'Insufficient SMS balance. Please top up your wallet.',
                'sms_request' => null,
            ];
        }

        // Create SMS request record
        $smsRequest = SmsRequest::create([
            'tenant_id'          => $tenantId,
            'customer_id'        => $customerId,
            'request_reference'  => $reference,
            'recipient'          => $formattedPhone,
            'message'            => $message,
            'sender_id'          => $senderId,
            'estimated_segments' => $segments,
            'estimated_cost'     => $costUnits,
            'status'             => 'pending',
            'delivery_status'    => 'pending',
        ]);

        // Fast path: try immediate synchronous delivery. If the upstream rejects or the request fails,
        // the cron fallback will retry the same pending row automatically.
        $this->processSmsRequest($smsRequest);
        $smsRequest->refresh();

        if ($smsRequest->status === 'failed') {
            $providerError = $smsRequest->attempts()->latest('id')->value('error_message');

            return [
                'success'     => false,
                'message'     => $providerError ?: 'SMS provider rejected the request.',
                'sms_request' => $smsRequest,
            ];
        }

        return [
            'success'     => true,
            'message'     => in_array($smsRequest->status, ['accepted', 'completed'])
                ? 'SMS sent successfully.'
                : 'SMS submitted for processing. It will be retried automatically if needed.',
            'sms_request' => $smsRequest,
        ];
    }

    /**
     * Process a single SMS request immediately or via the cron fallback.
     */
    public function processSmsRequest(SmsRequest $smsRequest): bool
    {
        if (in_array($smsRequest->status, ['accepted', 'completed', 'failed'])) {
            return false;
        }

        $tenantId = $smsRequest->tenant_id;

        try {
            $apiKey = $this->resolveTenantTalkSasaApiKey($tenantId);
        } catch (\RuntimeException $exception) {
            Log::error('SmsSendService: ' . $exception->getMessage(), [
                'tenant_id' => $tenantId,
                'sms_request_id' => $smsRequest->id,
            ]);

            SmsAttempt::create([
                'sms_request_id'            => $smsRequest->id,
                'attempt_no'                => $smsRequest->attempts()->count() + 1,
                'provider_request_payload'  => json_encode(['tenant_id' => $tenantId]),
                'provider_response_payload' => null,
                'http_code'                 => 500,
                'error_message'             => $exception->getMessage(),
                'sent_at'                   => now(),
            ]);

            $this->handleFailure($smsRequest, $exception->getMessage());
            return false;
        }

        $talkSasaUrl = config('services.talksasa.url', env('TALKSASA_URL', 'https://bulksms.talksasa.com/api/v3/sms/send'));
        $callbackUrl = env('SMS_DLR_CALLBACK_PATH', rtrim(env('APP_URL', url('/')), '/') . '/api/outreach/dlr');
        $caBundle = env('MPESA_CA_BUNDLE', 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt');
        $tlsOptions = ($caBundle && is_file($caBundle)) ? ['verify' => $caBundle] : [];

        $attemptNo = $smsRequest->attempts()->count() + 1;
        $payload = [
            'recipient'    => $smsRequest->recipient,
            'sender_id'    => $smsRequest->sender_id,
            'message'      => $smsRequest->message,
            'type'         => 'plain',
            'callback_url' => $callbackUrl,
            'dlr_url'      => $callbackUrl,
        ];

        try {
            $response = Http::timeout(30)
                ->withOptions($tlsOptions)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . trim($apiKey),
                    'Accept'        => 'application/json',
                    'Content-Type'  => 'application/json',
                ])
                ->post($talkSasaUrl, $payload);

            $httpCode = $response->status();
            $rawBody = $response->body();
            $resData = $response->json() ?? [];

            SmsAttempt::create([
                'sms_request_id'            => $smsRequest->id,
                'attempt_no'                => $attemptNo,
                'provider_request_payload'  => json_encode($payload),
                'provider_response_payload' => $rawBody,
                'http_code'                 => $httpCode,
                'error_message'             => $response->successful() ? null : "HTTP {$httpCode}: {$rawBody}",
                'sent_at'                   => now(),
            ]);

            $isSuccess = $response->successful() && (
                (isset($resData['status']) && in_array($resData['status'], ['success', true], true)) ||
                (isset($resData['success']) && $resData['success'] === true) ||
                isset($resData['data']['queue_uid']) ||
                isset($resData['data']['message_id']) ||
                isset($resData['message_id'])
            );

            if ($isSuccess) {
                $providerMsgId = $resData['data']['queue_uid']
                    ?? $resData['data']['message_id']
                    ?? $resData['queue_uid']
                    ?? $resData['message_id']
                    ?? $resData['id']
                    ?? ('ts_' . uniqid());

                SmsProviderLog::create([
                    'provider_message_id' => (string) $providerMsgId,
                    'sms_request_id'      => $smsRequest->id,
                    'sender_name'         => $smsRequest->sender_id,
                    'recipient'           => $smsRequest->recipient,
                    'sms_count'           => $smsRequest->estimated_segments,
                    'raw_payload'         => $rawBody,
                ]);

                $smsRequest->update([
                    'status'              => 'accepted',
                    'provider_message_id' => (string) $providerMsgId,
                    'final_cost'          => $smsRequest->estimated_cost,
                    'delivery_status'     => 'sent_to_provider',
                ]);

                $this->walletService->debitUnits(
                    $tenantId,
                    (float) $smsRequest->estimated_cost,
                    (string) $providerMsgId,
                    "SMS accepted by provider - Ref: {$smsRequest->request_reference}",
                    true
                );

                Log::info("SmsSendService: Successfully sent SMS #{$smsRequest->id} to {$smsRequest->recipient} via TalkSasa (MsgID: {$providerMsgId})");
                return true;
            }

            Log::warning("SmsSendService: Provider rejected SMS #{$smsRequest->id}: {$rawBody}");
            if ($response->clientError() || $smsRequest->attempts()->count() >= 3) {
                $this->handleFailure($smsRequest, $rawBody ?: 'Provider rejected SMS');
            }

            return false;
        } catch (\Throwable $e) {
            Log::error("SmsSendService Exception for SMS #{$smsRequest->id}: " . $e->getMessage());

            SmsAttempt::create([
                'sms_request_id'            => $smsRequest->id,
                'attempt_no'                => $attemptNo,
                'provider_request_payload'  => json_encode($payload),
                'provider_response_payload' => null,
                'http_code'                 => 500,
                'error_message'             => $e->getMessage(),
                'sent_at'                   => now(),
            ]);

            if ($smsRequest->attempts()->count() >= 3) {
                $this->handleFailure($smsRequest, $e->getMessage());
            }

            return false;
        }
    }

    protected function resolveTenantTalkSasaApiKey(int $tenantId): string
    {
        $platformKey = config('services.talksasa.api_key', env('TALKSASA_API_KEY'));

        if (blank($platformKey)) {
            Log::error("SmsSendService: TALKSASA_API_KEY is not configured in .env or config.");
            throw new \RuntimeException("No TalkSasa provider credential configured in environment (TALKSASA_API_KEY).");
        }

        return trim(rtrim((string) $platformKey, '.'));
    }

    /**
     * Process all pending SMS requests queued for cron retry.
     */
    public function processPendingSmsRequests(int $limit = 50): int
    {
        $pendingRequests = SmsRequest::where('status', 'pending')
            ->orderBy('created_at')
            ->limit($limit)
            ->get();

        $processed = 0;
        foreach ($pendingRequests as $smsRequest) {
            if ($this->processSmsRequest($smsRequest)) {
                $processed++;
            }
        }

        return $processed;
    }

    /**
     * Mark SMS request as failed and release reserved units back to available balance.
     */
    protected function handleFailure(SmsRequest $smsRequest, string $reason): void
    {
        if ($smsRequest->status === 'failed') {
            return;
        }

        $smsRequest->update([
            'status'          => 'failed',
            'delivery_status' => 'failed',
        ]);

        HotspotAccess::where('sms_expiry_sms_request_id', $smsRequest->id)
            ->update(['sms_expiry_notified_at' => null]);

        $this->walletService->refundUnits(
            $smsRequest->tenant_id,
            (float) $smsRequest->estimated_cost,
            $smsRequest->request_reference,
            "SMS failed to send: " . substr($reason, 0, 100),
            true
        );
    }

    /**
     * Dispatch bulk SMS messages to a list of recipients.
     *
     * @param int $tenantId
     * @param array $recipients List of arrays: [['phone' => '...', 'name' => '...', 'customer_id' => ...]] or string numbers
     * @param string $templateMessage Message with optional @variable placeholders
     * @param string|null $senderId
     * @return array [success => bool, queued_count => int, failed_count => int, total_units => float]
     */
    public function sendBulk(
        int $tenantId,
        array $recipients,
        string $templateMessage,
        ?string $senderId = null
    ): array {
        if (empty($recipients)) {
            return ['success' => false, 'message' => 'No recipients provided.', 'queued_count' => 0];
        }

        // Resolve default sender ID
        if (empty($senderId)) {
            $settings = $this->pricingService->getSettings($tenantId);
            $senderId = $settings->default_sender_id ?: 'TALKSASA';
        }

        $queuedCount = 0;
        $failedCount = 0;
        $totalUnits = 0.0;

        foreach ($recipients as $item) {
            $phone = is_array($item) ? ($item['phone'] ?? '') : (string) $item;
            $customerId = is_array($item) ? ($item['customer_id'] ?? null) : null;
            $customMessage = is_array($item) ? $this->replacePlaceholders($templateMessage, $item) : $templateMessage;

            $result = $this->sendSingle($tenantId, $phone, $customMessage, $senderId, $customerId);

            if ($result['success']) {
                $queuedCount++;
                $totalUnits += (float) ($result['sms_request']?->estimated_cost ?? 1);
            } else {
                $failedCount++;
                // If failed due to insufficient balance, stop processing further batch items
                if (str_contains($result['message'], 'Insufficient SMS balance')) {
                    break;
                }
            }
        }

        return [
            'success'      => $queuedCount > 0,
            'queued_count' => $queuedCount,
            'failed_count' => $failedCount,
            'total_units'  => $totalUnits,
            'message'      => "Queued {$queuedCount} messages for dispatch." . ($failedCount > 0 ? " ({$failedCount} failed or skipped)." : ""),
        ];
    }
}
