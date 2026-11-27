<?php

namespace App\Modules\Outreach\Services;

use App\Models\SmsSetting;

/**
 * SmsPricingService
 *
 * Encapsulates SMS segmentation calculations (Clayon 60-char pricing rules),
 * tenant markup rates, and M-Pesa unit conversion math.
 */
class SmsPricingService
{
    /**
     * Get or initialize SMS settings for a specific tenant.
     *
     * @param int $tenantId
     * @return SmsSetting
     */
    public function getSettings(int $tenantId): SmsSetting
    {
        return SmsSetting::firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'default_sender_id' => config('services.talksasa.default_sender_id', env('TALKSASA_DEFAULT_SENDER_ID', 'TALKSASA')),
                'units_per_kes' => (float) env('SMS_PROVIDER_UNITS_PER_KES', 2.0),
                'markup_type' => env('SMS_DEFAULT_MARKUP_TYPE', 'percentage'),
                'markup_value' => (float) env('SMS_DEFAULT_MARKUP_VALUE', 25.0),
                'min_topup' => (float) env('SMS_MIN_TOPUP_AMOUNT', 20.0),
                'auto_notify_subscription_expiry' => false,
                'auto_notify_payment_received' => false,
                'auto_notify_invoice' => false,
            ]
        );
    }

    /**
     * Calculate SMS segments based on Clayon custom reseller strategy:
     * - 60 characters per segment.
     * - 1st and 2nd segments cost 1 unit each.
     * - 3rd segment and beyond cost 2 units each.
     *
     * @param string $message
     * @return int Units required
     */
    public function calculateSegments(string $message): int
    {
        $len = mb_strlen($message);
        if ($len <= 0) {
            return 0;
        }

        // Each segment is 60 characters
        $totalSegments = (int) ceil($len / 60);

        if ($totalSegments <= 2) {
            return $totalSegments;
        }

        // 2 units for first two segments, then 2 units per additional segment
        return 2 + (($totalSegments - 2) * 2);
    }

    /**
     * Calculate actual units granted per KES for a tenant, factoring in markup profit margin.
     *
     * @param int $tenantId
     * @return float
     */
    public function calculateClientRate(int $tenantId): float
    {
        $settings = $this->getSettings($tenantId);
        $providerRate = (float) $settings->units_per_kes;
        $markupType = $settings->markup_type;
        $markupValue = (float) $settings->markup_value;

        if ($markupType === 'percentage') {
            // Client Rate = Provider Rate / (1 + (Markup% / 100))
            $clientRate = $providerRate / (1 + ($markupValue / 100));
        } else {
            // Fixed markup deduction
            $clientRate = $providerRate - $markupValue;
        }

        return max(0.1, round($clientRate, 4));
    }

    /**
     * Calculate how many units a tenant receives for a given KES amount.
     *
     * @param int $tenantId
     * @param float $amountKes
     * @return float Units to credit
     */
    public function calculateTopupUnits(int $tenantId, float $amountKes): float
    {
        $clientRate = $this->calculateClientRate($tenantId);
        return round($amountKes * $clientRate, 4);
    }

    /**
     * Estimate cost breakdown for composing an SMS.
     *
     * @param int $tenantId
     * @param string $message
     * @return array
     */
    public function calculateSmsCost(int $tenantId, string $message): array
    {
        $charCount = mb_strlen($message);
        $unitsRequired = $this->calculateSegments($message);
        $rawSegments = $charCount > 0 ? (int) ceil($charCount / 60) : 0;

        return [
            'char_count' => $charCount,
            'raw_segments' => $rawSegments,
            'units_required' => $unitsRequired,
            'estimated_cost' => $unitsRequired,
        ];
    }
}
