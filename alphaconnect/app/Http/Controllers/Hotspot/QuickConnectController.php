<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Services\Hotspot\VoucherRedemptionService;
use App\Services\Payments\DarajaClient;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class QuickConnectController extends Controller
{
    protected VoucherRedemptionService $voucherService;

    public function __construct(VoucherRedemptionService $voucherService)
    {
        $this->voucherService = $voucherService;
    }

    /**
     * Authenticate via Quick Connect (Voucher or Customer Credentials or Auto-Connect Cookie).
     */
    public function connect(Request $request): JsonResponse
    {
        $siteIdentifier = $request->input('site_code') ?? session('hotspot_context.site_code');
        $site = HotspotSite::where('site_code', $siteIdentifier)->where('status', 'active')->first();
        if (! $site && is_numeric($siteIdentifier)) {
            $site = HotspotSite::where('id', $siteIdentifier)->where('status', 'active')->first();
        }
        if (! $site) {
            $site = HotspotSite::where('status', 'active')->first();
        }

        $voucherCode = trim((string) $request->input('voucher_code', ''));
        $identifier = trim((string) $request->input('phone_or_account', $request->input('phone', $request->input('username', $request->input('msisdn', '')))));
        $authType = $request->input('auth_type');

        // 1. Voucher Login (if voucher code provided or auth_type explicitly requested voucher without account identifier)
        if (! empty($voucherCode) || ($authType === 'voucher' && empty($identifier))) {
            $phone = trim((string) $request->input('phone', ''));

            if (empty($voucherCode)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please enter a valid voucher code.',
                ], 422);
            }

            try {
                $redemption = $this->voucherService->redeem($voucherCode, $phone ?: null, $site);

                if ($redemption['success']) {
                    $accessId = $redemption['access_id'];
                    $access = HotspotAccess::find($accessId);

                    $request->session()->put('hotspot_access_id', $accessId);
                    $request->session()->put('hotspot_auth_confirmed', true);

                    // Set encrypted autoconnect cookie
                    $cookiePayload = Crypt::encryptString(json_encode([
                        'access_id' => $accessId,
                        'phone' => $phone,
                        'voucher_code' => $voucherCode,
                        'created_at' => time(),
                    ]));

                    $cookie = cookie(
                        'alphaconnect_autoconnect',
                        $cookiePayload,
                        60 * 24 * 30, // 30 days
                        null,
                        null,
                        $request->isSecure(),
                        true, // HttpOnly
                        false,
                        'Lax'
                    );

                    return response()->json([
                        'success' => true,
                        'message' => 'Voucher verified! Connecting to high-speed internet...',
                        'redirect_url' => route('hotspot.connect'),
                    ])->withCookie($cookie);
                }

                return response()->json([
                    'success' => false,
                    'message' => $redemption['message'] ?? 'Invalid or expired voucher code.',
                ], 422);
            } catch (\Throwable $e) {
                Log::error('QuickConnect voucher error: '.$e->getMessage());

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage() ?: 'Unable to verify voucher.',
                ], 422);
            }
        }

        // 2. Phone / Username / Account Number Login
        if (! empty($identifier)) {
            $normalizedPhone = null;
            if (preg_match('/^[0-9+ ]+$/', $identifier)) {
                $normalizedPhone = DarajaClient::normalizePhone($identifier);
            }

            $customerQuery = Customer::query();
            if ($site && $site->tenant_id) {
                $customerQuery->where('tenant_id', $site->tenant_id);
            }

            $customer = $customerQuery->where(function ($q) use ($identifier, $normalizedPhone) {
                if ($normalizedPhone) {
                    $q->where('phone', $normalizedPhone)
                        ->orWhere('phone', $identifier);
                } else {
                    $q->where('phone', $identifier);
                }
                $q->orWhere('username', $identifier)
                    ->orWhere('account_number', $identifier);
            })->first();

            if ($customer) {
                // Check if customer has an active HotspotAccess
                $activeAccess = HotspotAccess::where('customer_id', $customer->id)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', Carbon::now());
                    })
                    ->latest()
                    ->first();

                if ($activeAccess) {
                    $request->session()->put('hotspot_access_id', $activeAccess->id);
                    $request->session()->put('hotspot_auth_confirmed', true);

                    $cookiePayload = Crypt::encryptString(json_encode([
                        'access_id' => $activeAccess->id,
                        'customer_id' => $customer->id,
                        'phone' => $customer->phone,
                        'created_at' => time(),
                    ]));

                    $cookie = cookie(
                        'alphaconnect_autoconnect',
                        $cookiePayload,
                        60 * 24 * 30,
                        null,
                        null,
                        $request->isSecure(),
                        true,
                        false,
                        'Lax'
                    );

                    return response()->json([
                        'success' => true,
                        'message' => "Welcome back, {$customer->name}! Reconnecting...",
                        'redirect_url' => route('hotspot.connect'),
                    ])->withCookie($cookie);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'No active internet subscription found for this account. Please purchase a package below.',
                ], 422);
            }

            return response()->json([
                'success' => false,
                'message' => 'Account not found. Please choose a package below to get connected.',
            ], 404);
        }

        return response()->json([
            'success' => false,
            'message' => 'Please provide a voucher code or account phone number.',
        ], 422);
    }

    /**
     * Check if client has a valid autoconnect cookie or active session.
     */
    public function checkAutoConnect(Request $request): JsonResponse
    {
        $rawCookie = $request->cookie('alphaconnect_autoconnect');
        if (! $rawCookie) {
            return response()->json(['can_autoconnect' => false]);
        }

        try {
            $data = null;
            if (is_string($rawCookie)) {
                try {
                    $data = json_decode(Crypt::decryptString($rawCookie), true);
                } catch (\Throwable) {
                    $data = json_decode($rawCookie, true);
                }
            } elseif (is_array($rawCookie)) {
                $data = $rawCookie;
            }

            $accessId = $data['access_id'] ?? null;

            if ($accessId) {
                $access = HotspotAccess::with(['plan', 'customer'])->find($accessId);
                if ($access && $access->status === 'active' && ($access->expires_at === null || $access->expires_at->isFuture())) {
                    $request->session()->put('hotspot_access_id', $access->id);
                    $request->session()->put('hotspot_auth_confirmed', true);

                    return response()->json([
                        'can_autoconnect' => true,
                        'package_name' => $access->plan?->name ?? 'Active Wi-Fi Pass',
                        'expires_at' => $access->expires_at ? $access->expires_at->diffForHumans(['parts' => 2, 'short' => false]) : 'Unlimited',
                        'username' => $access->username,
                        'customer_name' => $access->customer?->name ?? null,
                        'redirect_url' => route('hotspot.connect'),
                    ]);
                }
            }
        } catch (\Throwable) {
            // Invalid or expired cookie signature
        }

        return response()->json(['can_autoconnect' => false]);
    }
}
