<?php

namespace App\Services\Hotspot;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\HotspotVoucher;
use App\Services\Payments\DarajaClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VoucherRedemptionService
{
    protected AccessActivationService $activationService;

    public function __construct(AccessActivationService $activationService)
    {
        $this->activationService = $activationService;
    }

    /**
     * Atomically redeem a voucher code for a hotspot customer.
     *
     * @param  string  $code  Voucher code entered by user
     * @param  string|null  $phone  Customer phone number
     * @param  HotspotSite|null  $site  Captive portal site
     * @return array Redemption outcome
     */
    public function redeem(string $code, ?string $phone = null, ?HotspotSite $site = null): array
    {
        $cleanCode = trim(strtoupper($code));

        if (empty($cleanCode)) {
            return ['success' => false, 'message' => 'Please provide a valid voucher code.'];
        }

        // Normalize phone if provided
        $normalizedPhone = $phone ? DarajaClient::normalizePhone($phone) : null;

        return DB::transaction(function () use ($cleanCode, $normalizedPhone, $site) {
            // Find voucher with lock
            $query = HotspotVoucher::where('code', $cleanCode)->lockForUpdate();

            if ($site && $site->tenant_id) {
                $query->where('tenant_id', $site->tenant_id);
            }

            $voucher = $query->first();

            if (! $voucher) {
                return ['success' => false, 'message' => 'Voucher code not found or invalid for this hotspot location.'];
            }

            // Check status
            if (! in_array($voucher->status, ['available', 'unused'])) {
                return [
                    'success' => false,
                    'message' => "Voucher is already {$voucher->status}.",
                    'status' => $voucher->status,
                ];
            }

            // Verify router match if voucher is assigned to a specific router
            if ($site && $site->router_id && $voucher->router_id && $voucher->router_id !== $site->router_id) {
                return ['success' => false, 'message' => 'Voucher is not valid on this network router.'];
            }

            // Verify linked plan validity if plan assigned
            if ($voucher->plan && $voucher->plan->status !== 'active') {
                return ['success' => false, 'message' => 'The plan associated with this voucher is no longer active.'];
            }

            if (($voucher->time_policy ?? 'fixed') === 'cumulative'
                && ! config('hotspot.cumulative_packages_enabled', false)) {
                return ['success' => false, 'message' => 'Cumulative Hotspot packages are not available for redemption yet.'];
            }

            $now = Carbon::now();

            // Create or resolve customer if phone provided
            $customerId = null;
            $customerUsername = null;
            if ($normalizedPhone) {
                $tenantId = $voucher->tenant_id ?: ($site->tenant_id ?? 1);
                $customer = Customer::firstOrCreate([
                    'tenant_id' => $tenantId,
                    'phone' => $normalizedPhone,
                ], [
                    'account_number' => 'HST-'.strtoupper(substr(md5($normalizedPhone), 0, 6)),
                    'username' => Customer::generateSimpleUsername(null, $normalizedPhone, $tenantId),
                    'name' => 'Hotspot User '.substr($normalizedPhone, -4),
                    'connection_type' => 'hotspot',
                    'status' => 'active',
                ]);

                if (! $customer->username) {
                    $customer->username = Customer::generateSimpleUsername($customer->name, $normalizedPhone, $tenantId);
                    $customer->save();
                }

                $customerId = $customer->id;
                $customerUsername = $customer->username ?: $customer->account_number;
            }

            // Transition voucher state
            $voucher->status = 'used';
            $voucher->used_at = $now;
            $voucher->used_by_phone = $normalizedPhone;
            $voucher->used_by_customer_id = $customerId;
            $voucher->save();

            // Create HotspotAccess entitlement
            $access = HotspotAccess::create([
                'tenant_id' => $voucher->tenant_id ?: ($site->tenant_id ?? 1),
                'customer_id' => $customerId,
                'site_id' => $site ? $site->id : null,
                'router_id' => $voucher->router_id ?: ($site->router_id ?? null),
                'plan_id' => $voucher->plan_id,
                'voucher_id' => $voucher->id,
                'username' => $customerUsername ?: $voucher->code,
                'msisdn' => $normalizedPhone,
                'access_type' => 'voucher',
                'time_policy' => $voucher->time_policy ?? 'fixed',
                'status' => 'pending',
                'quota_seconds' => $voucher->cumulative_quota_seconds,
                'used_seconds' => 0,
                'validity_seconds' => $voucher->validity_seconds,
                'data_limit_mb' => $voucher->data_limit_mb,
                'shared_users' => $voucher->shared_users ?? 1,
            ]);

            if ($access->isCumulative()) {
                $access->username = 'hotspot_access_'.$access->id;
                $access->save();
            }

            // Activate and synchronize with FreeRADIUS
            $activationResult = $this->activationService->activate($access);

            if (! ($activationResult['success'] ?? false)) {
                // If activation failed, roll back voucher status
                $voucher->status = 'available';
                $voucher->used_at = null;
                $voucher->save();

                return [
                    'success' => false,
                    'message' => 'Failed to activate voucher on the network. Please try again.',
                ];
            }

            Log::info("Voucher [{$cleanCode}] redeemed successfully by [{$normalizedPhone}], access ID [{$access->id}]");

            return [
                'success' => true,
                'message' => 'Voucher redeemed successfully! Connecting to internet...',
                'voucher_id' => $voucher->id,
                'access_id' => $access->id,
                'username' => $access->username,
                'expires_at' => $access->expires_at?->toIso8601String(),
            ];
        });
    }
}
