<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Plan;
use App\Models\TransActionKe;
use App\Models\TvDevice;
use App\Services\Hotspot\AccessActivationService;
use App\Services\Payments\DarajaClient;
use App\Services\Sms\TalkSasaSmsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    protected DarajaClient $darajaClient;

    public function __construct(DarajaClient $darajaClient)
    {
        $this->darajaClient = $darajaClient;
    }

    /**
     * Resolve site from request or session context safely.
     */
    protected function resolveSite(Request $request): HotspotSite
    {
        $siteCode = $request->input('site_code') ?? $request->query('site_code') ?? session('hotspot_context.site_code');

        if (! $siteCode) {
            abort(400, 'Site code is required.');
        }

        $site = HotspotSite::where('site_code', $siteCode)->where('status', 'active')->first();

        if (! $site && is_numeric($siteCode)) {
            $site = HotspotSite::where('id', $siteCode)->where('status', 'active')->first();
        }

        if (! $site) {
            abort(404, 'Active hotspot site not found.');
        }

        return $site;
    }

    /**
     * Initiate M-Pesa STK Push purchase for a hotspot plan.
     */
    public function initiate(Request $request): JsonResponse
    {
        $site = $this->resolveSite($request);

        $validated = $request->validate([
            'plan_id' => 'required|integer',
            'msisdn' => 'required|string|min:9|max:15',
            'site_code' => 'nullable|string',
            'tv_mac' => 'nullable|string|max:32',
            'device_name' => 'nullable|string|max:100',
        ]);

        $phone = DarajaClient::normalizePhone($validated['msisdn']);
        $tvMac = ! empty($validated['tv_mac']) ? TvDevice::normalizeMac($validated['tv_mac']) : null;

        if ($tvMac && ! TvDevice::isValidMac($tvMac)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid Smart TV MAC address. Expected format: XX:XX:XX:XX:XX:XX',
            ], 422);
        }

        // Enforce Plan ownership, tenant scoping, and hotspot availability
        $plan = Plan::where('id', $validated['plan_id'])
            ->where('tenant_id', $site->tenant_id)
            ->where('status', 'active')
            ->where('is_hotspot_visible', true)
            ->whereIn('access_type', ['hotspot', 'both', 'tv'])
            ->first();

        if (! $plan) {
            return response()->json([
                'success' => false,
                'message' => 'The selected plan is not available at this hotspot location.',
            ], 422);
        }

        if ($plan->isCumulative() && ! config('hotspot.cumulative_packages_enabled', false)) {
            return response()->json([
                'success' => false,
                'message' => 'Cumulative Hotspot packages are not available at this location yet.',
            ], 422);
        }

        if ($plan->access_type === 'tv' && empty($tvMac)) {
            return response()->json([
                'success' => false,
                'message' => 'Please enter your Smart TV MAC address to proceed with this TV package.',
            ], 422);
        }

        $tenantId = $site->tenant_id;
        $routerId = $site->router_id;
        $amount = (float) $plan->price;
        $deviceName = $validated['device_name'] ?? ($tvMac ? 'Smart TV Device' : null);

        // 1. Create customer, pending transaction, and TV binding records in DB
        $transaction = null;
        $access = null;

        try {
            DB::transaction(function () use ($phone, $plan, $site, $tenantId, $routerId, $amount, $tvMac, $deviceName, &$transaction, &$access) {
                $customer = Customer::firstOrCreate([
                    'tenant_id' => $tenantId,
                    'phone' => $phone,
                ], [
                    'account_number' => 'HST-'.strtoupper(substr(md5($phone), 0, 6)),
                    'username' => Customer::generateSimpleUsername(null, $phone, $tenantId),
                    'name' => 'Hotspot User '.substr($phone, -4),
                    'connection_type' => 'hotspot',
                    'status' => 'active',
                ]);

                if (! $customer->username) {
                    $customer->username = Customer::generateSimpleUsername($customer->name, $phone, $tenantId);
                    $customer->save();
                }

                $transId = 'TX-'.strtoupper((string) Str::uuid());

                $transaction = TransActionKe::create([
                    'tenant_id' => $tenantId,
                    'customer_id' => $customer->id,
                    'plan_id' => $plan->id,
                    'site_id' => $site->id,
                    'router_id' => $routerId,
                    'transaction_type' => 'mpesa_stk',
                    'trans_id' => $transId,
                    'trans_amount' => $amount,
                    'trans_time' => Carbon::now(),
                    'msisdn' => $phone,
                    'status' => 'pending',
                    'bill_ref_number' => $site->site_code,
                ]);

                $access = HotspotAccess::create([
                    'tenant_id' => $tenantId,
                    'customer_id' => $customer->id,
                    'site_id' => $site->id,
                    'router_id' => $routerId,
                    'plan_id' => $plan->id,
                    'transaction_id' => $transaction->id,
                    'username' => $customer->username ?: $customer->account_number,
                    'msisdn' => $phone,
                    'access_type' => 'mpesa',
                    'time_policy' => $plan->time_policy ?? 'fixed',
                    'status' => 'pending',
                    'quota_seconds' => $plan->cumulative_quota_seconds,
                    'used_seconds' => 0,
                    'validity_seconds' => $plan->validity_seconds,
                    'data_limit_mb' => $plan->data_limit_mb,
                    'shared_users' => $plan->shared_users ?? 1,
                ]);

                if ($access->isCumulative()) {
                    $access->username = 'hotspot_access_'.$access->id;
                    $access->save();
                }

                $transaction->hotspot_access_id = $access->id;
                $transaction->save();

                if ($tvMac) {
                    TvDevice::create([
                        'tenant_id' => $tenantId,
                        'site_id' => $site->id,
                        'customer_id' => $customer->id,
                        'plan_id' => $plan->id,
                        'hotspot_access_id' => $access->id,
                        'transaction_id' => $transaction->id,
                        'mac_address' => $tvMac,
                        'device_name' => $deviceName,
                        'phone_number' => $phone,
                        'status' => 'pending',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Failed to initialize purchase transaction: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Internal database error.'], 500);
        }

        // 2. Trigger Safaricom Daraja STK Push outside DB transaction lock
        $accountRef = $site->site_code ?: 'ALPHANET';
        $desc = substr($plan->name, 0, 30);
        $stkResult = $this->darajaClient->initiateStkPush($phone, $amount, $accountRef, $desc);

        if ($stkResult['success']) {
            $checkoutId = $stkResult['checkout_request_id'] ?? null;
            $merchantId = $stkResult['merchant_request_id'] ?? null;

            // Require both IDs for reliable callback correlation
            if (empty($checkoutId) || empty($merchantId)) {
                $transaction->status = 'failed';
                $transaction->provider_result_desc = 'Provider response missing CheckoutRequestID or MerchantRequestID';
                $transaction->save();
                if ($access) {
                    $access->status = 'failed';
                    $access->save();
                }

                return response()->json([
                    'success' => false,
                    'message' => 'M-Pesa response was incomplete. Please try again.',
                    'transaction_id' => $transaction->id,
                ], 400);
            }

            $transaction->checkout_request_id = $checkoutId;
            $transaction->merchant_request_id = $merchantId;
            $transaction->save();

            // Store session authorization for polling (session-bound, not bare ID)
            $request->session()->put("hotspot_auth_purchase_{$checkoutId}", [
                'transaction_id' => $transaction->id,
                'phone' => $phone,
                'site_id' => $site->id,
                'created_at' => time(),
            ]);

            return response()->json([
                'success' => true,
                'message' => $stkResult['customer_message'] ?? 'Please check your phone and enter your M-Pesa PIN.',
                'transaction_id' => $transaction->id,
                'checkout_request_id' => $checkoutId,
                'status' => 'pending',
            ], 200);
        }

        // 3. Mark transaction as failed if provider rejected request immediately
        $transaction->status = 'failed';
        $transaction->provider_result_desc = $stkResult['message'] ?? 'Provider initiation rejected';
        $transaction->save();

        if ($access) {
            $access->status = 'failed';
            $access->save();
        }

        Log::error("STK Push initiation failed for transaction [{$transaction->id}]: ".json_encode($stkResult));

        return response()->json([
            'success' => false,
            'message' => $stkResult['message'] ?? 'Unable to send M-Pesa prompt. Please try again.',
            'transaction_id' => $transaction->id,
        ], 400);
    }

    /**
     * Poll transaction status for live captive portal updates.
     * Matches the session-validated pattern in templates/check_payment.php
     */
    public function checkStatus(Request $request): JsonResponse
    {
        $checkoutId = $request->query('checkout_id') ?? $request->query('checkout_request_id');
        $transactionId = $request->query('transaction_id');

        if (! $checkoutId && ! $transactionId) {
            return response()->json(['success' => false, 'message' => 'Missing correlation ID.'], 400);
        }

        // Verify session authorization
        $sessionAuth = $checkoutId ? $request->session()->get("hotspot_auth_purchase_{$checkoutId}") : null;
        if (! $sessionAuth && $transactionId) {
            // Check if any session purchase matches transaction_id
            foreach ($request->session()->all() as $key => $val) {
                if (str_starts_with($key, 'hotspot_auth_purchase_') && isset($val['transaction_id']) && (string) $val['transaction_id'] === (string) $transactionId) {
                    $sessionAuth = $val;
                    break;
                }
            }
        }

        // If session not authorized, reject disclosure (no testing bypass)
        if (! $sessionAuth) {
            return response()->json(['success' => false, 'message' => 'Unauthorized or session expired.'], 401);
        }

        $query = TransActionKe::with('hotspotAccess');

        if ($checkoutId) {
            $query->where('checkout_request_id', $checkoutId);
        } else {
            $query->where('id', $transactionId);
        }

        $transaction = $query->first();

        if (! $transaction) {
            return response()->json(['success' => false, 'message' => 'Transaction not found.'], 404);
        }

        if ($transaction->status === 'pending' && ! empty($transaction->callback_payload)) {
            app(\App\Services\Payments\PaymentCallbackProcessor::class)->process($transaction->callback_payload, $request->ip());
            $transaction->refresh();
        }

        $access = $transaction->hotspotAccess;
        $isReady = ($transaction->status === 'completed' && $access && $access->status === 'active');

        // Store access_id in session so ConnectController can pick it up securely
        if ($isReady && $access) {
            $request->session()->put('hotspot_access_id', $access->id);
        }

        return response()->json([
            'success' => true,
            'status' => $transaction->status,
            'access_status' => $access ? $access->status : null,
            'access_ready' => $isReady,
            // Never return credentials or internal IDs not needed by the portal
        ]);
    }

    /**
     * Manual force-activation endpoint for completed payments where fast-path was deferred.
     *
     * Guards:
     *  - Session must contain hotspot_auth_purchase_{checkoutId} (set during initiate()).
     *  - Transaction must be in 'completed' state (enforces no unpaid access).
     *  - Idempotent: if access is already 'active', stores session and returns redirect.
     *
     * Route: POST /hotspot/payment/force-activate  (name: hotspot.payment.force_activate)
     */
    public function forceActivate(Request $request): JsonResponse
    {
        // --- 1. Resolve correlation IDs from request body ---
        $transactionId = $request->input('transaction_id');
        $checkoutId = $request->input('checkout_id') ?? $request->input('checkout_request_id');

        if (! $transactionId && ! $checkoutId) {
            return response()->json([
                'success' => false,
                'message' => 'Missing transaction correlation ID.',
            ], 400);
        }

        // --- 2. Verify session authorization (mirrors checkStatus() pattern) ---
        // The session key is set in initiate() when the STK push succeeds.
        $sessionAuth = $checkoutId
            ? $request->session()->get("hotspot_auth_purchase_{$checkoutId}")
            : null;

        if (! $sessionAuth && $transactionId) {
            // Fallback: scan all purchase sessions for matching transaction_id
            foreach ($request->session()->all() as $key => $val) {
                if (
                    str_starts_with($key, 'hotspot_auth_purchase_')
                    && isset($val['transaction_id'])
                    && (string) $val['transaction_id'] === (string) $transactionId
                ) {
                    $sessionAuth = $val;
                    break;
                }
            }
        }

        if (! $sessionAuth) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized or session expired.',
            ], 401);
        }

        // --- 3. Load transaction with its associated hotspot access ---
        $query = TransActionKe::with('hotspotAccess');
        if ($transactionId) {
            $query->where('id', $transactionId);
        } else {
            $query->where('checkout_request_id', $checkoutId);
        }
        $transaction = $query->first();

        // --- 4. Strict payment guard: only proceed if payment is confirmed ---
        if (! $transaction || $transaction->status !== 'completed') {
            return response()->json([
                'success' => false,
                'message' => 'Payment has not been confirmed yet.',
            ], 400);
        }

        $access = $transaction->hotspotAccess;

        if (! $access) {
            return response()->json([
                'success' => false,
                'message' => 'Hotspot access record not found.',
            ], 404);
        }

        // --- 5. Idempotency & Terminal State Guards ---
        // If access is already active, save session and return connect redirect
        if ($access->status === 'active') {
            $request->session()->put('hotspot_access_id', $access->id);

            return response()->json([
                'success' => true,
                'message' => 'Access is already active.',
                'redirect_url' => route('hotspot.connect'),
            ]);
        }

        // Terminal states check: cannot force-activate an expired or cancelled access pass
        if (in_array($access->status, ['expired', 'cancelled'])) {
            return response()->json([
                'success' => false,
                'message' => "This Wi-Fi access pass is {$access->status}.",
            ], 400);
        }

        // --- 6. Force provisioning via AccessActivationService ---
        // Transitions: pending/provisioning → active
        try {
            /** @var AccessActivationService $activationService */
            $activationService = app(AccessActivationService::class);
            $activationService->activate($access);

            // Send backup SMS credentials via TalkSasa
            try {
                $phone = $transaction->msisdn;
                $username = $access->username;
                $password = null;
                if (! empty($access->encrypted_radius_password)) {
                    try {
                        $password = Crypt::decryptString($access->encrypted_radius_password);
                    } catch (\Throwable) {
                    }
                }
                if (! $password) {
                    $password = $access->voucher?->code ?? 'N/A';
                }
                $expiresAt = $access->expires_at ? $access->expires_at->format('d-M H:i') : 'N/A';
                $message = "AlphaConnect: Payment received! Wi-Fi Username: {$username}, Password: {$password}. Valid until: {$expiresAt}.";

                app(TalkSasaSmsService::class)->sendSms($phone, $message);
            } catch (\Throwable $smsEx) {
                Log::warning("Force activation SMS dispatch error for access [{$access->id}]: ".$smsEx->getMessage());
            }

            // Store access_id in session for ConnectController handoff
            $request->session()->put('hotspot_access_id', $access->id);

            return response()->json([
                'success' => true,
                'message' => 'Access activated successfully.',
                'redirect_url' => route('hotspot.connect'),
            ]);
        } catch (\Throwable $e) {
            Log::error("Force activation failed for access [{$access->id}]: ".$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Network provisioning is taking longer than expected. '
                    .'Please check your SMS for login credentials or try again in a few seconds.',
            ], 500);
        }
    }
}
