<?php

namespace App\Services\Analytics;

use App\Models\Customer;
use App\Models\TransActionKe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsIdentityHelper
{
    /**
     * Cache for tenant phone-to-customer mappings during a request lifecycle.
     * @var array<int, array<string, int>>
     */
    protected static array $tenantPhoneCache = [];

    /**
     * Normalize a phone number to Kenyan E.164 standard (254XXXXXXXXX).
     */
    public static function normalizePhone(?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (empty($digits)) {
            return null;
        }

        // Standard 12-digit Kenyan phone: 2547XXXXXXXX or 2541XXXXXXXX
        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return $digits;
        }

        // 10-digit format with leading zero: 07XXXXXXXX or 01XXXXXXXX
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '254' . substr($digits, 1);
        }

        // 9-digit format without leading zero: 7XXXXXXXX or 1XXXXXXXX
        if (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '1'))) {
            return '254' . $digits;
        }

        return $digits;
    }

    /**
     * Get or build tenant phone-to-customer_id map.
     *
     * @return array<string, int>
     */
    public static function getTenantPhoneMap(int $tenantId): array
    {
        if (!isset(self::$tenantPhoneCache[$tenantId])) {
            $map = [];
            $customers = Customer::where('tenant_id', $tenantId)
                ->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->select(['id', 'phone'])
                ->get();

            foreach ($customers as $c) {
                $raw = (string) $c->phone;
                $map[$raw] = (int) $c->id;
                $normalized = self::normalizePhone($raw);
                if ($normalized) {
                    $map[$normalized] = (int) $c->id;
                }
            }

            self::$tenantPhoneCache[$tenantId] = $map;
        }

        return self::$tenantPhoneCache[$tenantId];
    }

    /**
     * Clear memory cache (useful for testing).
     */
    public static function clearCache(): void
    {
        self::$tenantPhoneCache = [];
    }

    /**
     * Resolve a canonical person identity key from available transaction or payment attributes.
     *
     * Rules:
     * 1. If customer_id is provided, resolve to 'cid:{customer_id}'.
     * 2. If phone is provided, normalize it. If phone links to a registered Customer in the tenant,
     *    resolve to 'cid:{customer_id}'. Otherwise resolve to 'msisdn:{normalizedPhone}'.
     * 3. Do NOT personify transaction IDs ('tid:'). Transactions with neither customer_id
     *    nor phone are excluded from customer cohort tracking to prevent single-use identity distortion.
     */
    public static function resolveIdentityKey(
        int $tenantId,
        ?int $customerId,
        ?string $phone,
        ?array $phoneMap = null
    ): ?string {
        if (!empty($customerId)) {
            return 'cid:' . (int) $customerId;
        }

        $normalized = self::normalizePhone($phone);
        if ($normalized) {
            $map = $phoneMap ?? self::getTenantPhoneMap($tenantId);
            if (isset($map[$normalized])) {
                return 'cid:' . $map[$normalized];
            }
            if ($phone && isset($map[$phone])) {
                return 'cid:' . $map[$phone];
            }
            return 'msisdn:' . $normalized;
        }

        return null;
    }

    /**
     * Retrieve a deduplicated list of canonical Hotspot customer identity keys
     * who completed a purchase in the specified date range.
     *
     * @return array<int, string>
     */
    public static function getHotspotPurchaserIdentities(int $tenantId, Carbon $from, Carbon $to): array
    {
        $phoneMap = self::getTenantPhoneMap($tenantId);

        // 1. Completed transactions in trans_actions_ke
        $transactions = TransActionKe::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->where('trans_amount', '>', 0)
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('trans_time', [$from, $to])
                  ->orWhere(function ($sq) use ($from, $to) {
                      $sq->whereNull('trans_time')
                         ->whereBetween('created_at', [$from, $to]);
                  });
            })
            ->select(['customer_id', 'msisdn'])
            ->get();

        $keys = [];
        foreach ($transactions as $tx) {
            $key = self::resolveIdentityKey($tenantId, $tx->customer_id ? (int) $tx->customer_id : null, $tx->msisdn, $phoneMap);
            if ($key) {
                $keys[] = $key;
            }
        }

        // 2. Direct payments table records (if any)
        $payments = DB::table('payments')
            ->join('customers', 'customers.id', '=', 'payments.customer_id')
            ->where('payments.tenant_id', $tenantId)
            ->where('payments.status', 'completed')
            ->whereIn('customers.connection_type', ['hotspot', 'both'])
            ->where(function ($q) use ($from, $to) {
                $q->whereBetween('payments.paid_at', [$from, $to])
                  ->orWhere(function ($sq) use ($from, $to) {
                      $sq->whereNull('payments.paid_at')
                         ->whereBetween('payments.created_at', [$from, $to]);
                  });
            })
            ->select(['payments.customer_id', 'payments.phone_number'])
            ->get();

        foreach ($payments as $pay) {
            $key = self::resolveIdentityKey($tenantId, $pay->customer_id ? (int) $pay->customer_id : null, $pay->phone_number, $phoneMap);
            if ($key) {
                $keys[] = $key;
            }
        }

        return array_values(array_unique($keys));
    }
}
