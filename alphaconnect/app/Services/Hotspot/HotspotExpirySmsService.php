<?php

namespace App\Services\Hotspot;

use App\Models\HotspotAccess;
use App\Modules\Outreach\Services\SmsSendService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class HotspotExpirySmsService
{
    public function __construct(protected SmsSendService $smsSendService) {}

    public function notify(HotspotAccess $access): bool
    {
        if (! $access->exists) {
            Log::channel('sms')->warning("[Hotspot expiry SMS] Skipped unpersisted access record.");

            return false;
        }

        if (! empty($access->sms_expiry_notified_at)) {
            Log::channel('sms')->info("[Hotspot expiry SMS] Skipped duplicate notification for access [{$access->id}].");

            return false;
        }

        if ($access->status !== 'expired' || ! $access->expires_at || $access->expires_at->isFuture()) {
            Log::channel('sms')->warning("[Hotspot expiry SMS] Skipped access [{$access->id}] because it is not in an expired state.");

            return false;
        }

        // Resolve customer (use eager-loaded relation if available to prevent N+1 queries)
        $customer = $access->relationLoaded('customer') ? $access->customer : $access->customer()->first();

        // Resolve phone number with intelligent sanitization & fallback (checks customer phone first, then access msisdn)
        $phone = $this->resolveValidPhone($customer?->phone, $access->msisdn);
        if (empty($phone)) {
            Log::channel('sms')->warning("[Hotspot expiry SMS] Skipped access [{$access->id}] because no valid customer phone was available.");

            return false;
        }

        // Resolve tenant ID with multi-level fallback
        $tenantId = (int) ($access->tenant_id ?: ($customer?->tenant_id ?: ($access->site?->tenant_id ?: $access->router?->tenant_id)));
        if ($tenantId <= 0) {
            Log::channel('sms')->warning("[Hotspot expiry SMS] Skipped access [{$access->id}] because tenant ID could not be resolved.");

            return false;
        }

        // Concurrency Lock: Guard against overlapping cron cycles or concurrent API calls sending duplicate SMS
        $lock = null;
        try {
            $lock = Cache::lock("hotspot_expiry_sms:lock:{$access->id}", 30);
            if (! $lock->get()) {
                Log::channel('sms')->info("[Hotspot expiry SMS] Skipped access [{$access->id}] due to concurrent in-flight notification.");

                return false;
            }
        } catch (\Throwable) {
            // Gracefully proceed if cache driver does not support atomic locks
            $lock = null;
        }

        try {
            // Re-check notification flag from database after acquiring lock
            $access->refresh();
            if (! empty($access->sms_expiry_notified_at)) {
                return false;
            }

            $plan = $access->relationLoaded('plan') ? $access->plan : $access->plan()->first();
            $packageName = $this->sanitizeText($plan?->name ?: 'Hotspot', 30);
            $rawName = $customer?->name ?: ($customer?->username ?: 'Customer');
            $customerName = $this->sanitizeText($rawName, 30);
            $username = $this->sanitizeText($access->username ?: ($customer?->username ?: 'N/A'), 30);

            $message = sprintf(
                'Hi %s! Your %s hotspot session expired. Username: %s Phone: %s. Buy a new package to get back online.',
                $customerName,
                $packageName,
                $username,
                $phone
            );

            $result = $this->smsSendService->sendSingle(
                $tenantId,
                $phone,
                $message,
                null,
                $customer?->id
            );

            $smsRequest = $result['sms_request'] ?? null;
            if ($smsRequest) {
                $access->update(['sms_expiry_sms_request_id' => $smsRequest->id]);
            }

            if (empty($result['success'])) {
                Log::channel('sms')->warning("[Hotspot expiry SMS] Request rejected for access [{$access->id}] to [{$phone}]: " . ($result['message'] ?? 'unknown provider failure'));

                return false;
            }

            // Mark notified for both immediate delivery ('accepted', 'completed') and asynchronous queue ('pending')
            // to prevent runaway duplicate SMS dispatches on subsequent cron runs.
            if ($smsRequest && in_array($smsRequest->status, ['accepted', 'completed', 'pending'], true)) {
                $access->update(['sms_expiry_notified_at' => now()]);
                Log::channel('sms')->info("[Hotspot expiry SMS] Dispatched to [{$phone}] for access [{$access->id}] using username [{$username}] (status: {$smsRequest->status}).");

                return true;
            }

            Log::channel('sms')->info("[Hotspot expiry SMS] Submitted with unconfirmed status for access [{$access->id}] to [{$phone}]. Status: " . ($smsRequest?->status ?? 'unknown'));

            return false;
        } catch (\Throwable $e) {
            Log::channel('sms')->error("[Hotspot expiry SMS] Failed for access [{$access->id}] to [{$phone}]: " . $e->getMessage());

            return false;
        } finally {
            try {
                $lock?->release();
            } catch (\Throwable) {
                // Ignore lock release failures
            }
        }
    }

    /**
     * Resolve a valid Kenyan phone number candidate from available sources.
     */
    protected function resolveValidPhone(?string $customerPhone, ?string $msisdn): ?string
    {
        foreach ([$customerPhone, $msisdn] as $candidate) {
            if ($candidate === null) {
                continue;
            }

            $trimmed = trim((string) $candidate);
            if ($trimmed === '') {
                continue;
            }

            $digits = preg_replace('/[^0-9]/', '', $trimmed);
            if (strlen($digits) >= 9 && strlen($digits) <= 15 && ! preg_match('/^0+$/', $digits)) {
                return $trimmed;
            }
        }

        return null;
    }

    /**
     * Sanitize and truncate dynamic text to prevent SMS line breaks, injection, or excessive wallet billing.
     */
    protected function sanitizeText(?string $text, int $maxLength = 30): string
    {
        if ($text === null) {
            return '';
        }

        $clean = str_replace(["\r", "\n", "\t"], ' ', $text);
        $clean = preg_replace('/\s+/', ' ', $clean);
        $clean = trim($clean);

        return mb_substr($clean, 0, $maxLength);
    }
}
