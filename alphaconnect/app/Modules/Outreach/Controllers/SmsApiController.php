<?php

namespace App\Modules\Outreach\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessSmsDlrJob;
use App\Models\SmsRequest;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsSendService;
use App\Modules\Outreach\Services\SmsTopupService;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\Settings\SettingsAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * SmsApiController
 *
 * Provides REST API endpoints for dispatching SMS, querying wallet telemetry,
 * initiating M-Pesa STK push topups, and processing provider webhooks.
 */
class SmsApiController extends Controller
{
    public function __construct(
        protected SmsSendService $sendService,
        protected SmsWalletService $walletService,
        protected SmsPricingService $pricingService,
        protected SmsTopupService $topupService
    ) {}

    /**
     * Resolve tenant ID.
     */
    protected function getTenantId(Request $request): int
    {
        if ($attrTenantId = $request->attributes->get('tenant_id')) {
            return (int) $attrTenantId;
        }

        $user = $request->user();
        if ($user && ! empty($user->tenant_id)) {
            return (int) $user->tenant_id;
        }

        abort(409, 'An active tenant and active membership are required.');
    }

    /**
     * Send single or bulk SMS messages.
     * POST /api/outreach/send
     */
    public function send(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'recipients' => ['required', 'array', 'min:1'],
            'sender_id' => ['nullable', 'string', 'max:32'],
        ]);

        $recipients = $validated['recipients'];
        $message = $validated['message'];
        $senderId = $validated['sender_id'] ?? null;

        if (count($recipients) === 1) {
            $item = $recipients[0];
            $phone = is_array($item) ? ($item['phone'] ?? '') : (string) $item;
            $customerId = is_array($item) ? ($item['customer_id'] ?? null) : null;
            $customMessage = is_array($item) ? $this->sendService->replacePlaceholders($message, $item) : $message;

            $result = $this->sendService->sendSingle($tenantId, $phone, $customMessage, $senderId, $customerId);

            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'data' => $result['sms_request'] ?? null,
                'wallet' => $this->walletService->getBalance($tenantId),
            ], $result['success'] ? 200 : 422);
        }

        // Bulk dispatch
        $result = $this->sendService->sendBulk($tenantId, $recipients, $message, $senderId);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'queued' => $result['queued_count'] ?? 0,
            'failed' => $result['failed_count'] ?? 0,
            'wallet' => $this->walletService->getBalance($tenantId),
        ], $result['success'] ? 200 : 422);
    }

    /**
     * Get live tenant SMS wallet balance with fallback to web sessions.
     * GET /api/outreach/balance
     */
    public function balance(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $user = $request->user();
        $tenant = Tenant::find($tenantId);
        $balance = $this->walletService->getBalance($tenantId);

        return response()->json([
            'success' => true,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ] : null,
            'tenant_id' => $tenantId,
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug ?? null,
                'account_number' => $tenant->account_number ?? null,
            ] : null,
            'balance' => $balance,
            'data' => $balance,
            'auth_method' => $request->attributes->get('auth_method', $user ? 'web_session' : 'default'),
        ]);
    }

    /**
     * Paginated SMS transmission history.
     * GET /api/outreach/history
     */
    public function history(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $search = $request->query('search', '');
        $status = $request->query('status', '');

        $query = SmsRequest::with('customer')
            ->where('tenant_id', $tenantId);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('recipient', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        if (! empty($status)) {
            $query->where('status', $status);
        }

        $history = $query->latest('id')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    /**
     * Initiate M-Pesa STK push for wallet token purchase.
     * POST /api/outreach/topup
     */
    public function topup(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:20'],
            'phone' => ['required', 'string', 'min:9', 'max:15'],
        ]);

        $result = $this->topupService->initiateStkPush($tenantId, (float) $validated['amount'], $validated['phone']);

        return response()->json($result, $result['success'] ? 200 : 400);
    }

    /**
     * Poll topup payment transaction status.
     * GET /api/outreach/topup/status
     */
    public function topupStatus(Request $request): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $checkoutId = $request->query('checkout_request_id');

        if (empty($checkoutId)) {
            return response()->json(['success' => false, 'message' => 'Missing checkout_request_id'], 400);
        }

        $status = $this->topupService->checkStatus($checkoutId, $tenantId);

        return response()->json($status);
    }

    /**
     * Award complimentary or manual credit units to a tenant wallet (Operator action).
     * POST /api/outreach/award
     */
    public function awardUnits(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'units' => ['required', 'numeric', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $tenantId = (int) $validated['tenant_id'];

        $units = (float) $validated['units'];
        $reason = $validated['reason'] ?: 'Complimentary operator bonus tokens';
        $ref = 'award_'.bin2hex(random_bytes(6));

        $credited = $this->walletService->creditUnits($tenantId, $units, $ref, $reason);

        return response()->json([
            'success' => $credited,
            'message' => "Awarded {$units} SMS units successfully.",
            'wallet' => $this->walletService->getBalance($tenantId),
        ]);
    }

    /**
     * Update tenant SMS settings (sender ID, thresholds, auto-notifications).
     * POST /api/outreach/settings
     */
    public function updateSettings(Request $request, SettingsAuditService $auditService): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $validated = $request->validate([
            'default_sender_id' => ['nullable', 'string', 'max:32'],
            'auto_notify_subscription_expiry' => ['boolean'],
            'auto_notify_payment_received' => ['boolean'],
            'auto_notify_invoice' => ['boolean'],
        ]);

        $settings = $this->pricingService->getSettings($tenantId);
        $before = $settings->only([
            'default_sender_id',
            'auto_notify_subscription_expiry',
            'auto_notify_payment_received',
            'auto_notify_invoice',
        ]);
        $settings->update($validated);
        $auditService->record(
            $request,
            $tenantId,
            'sms_settings',
            'update',
            $before,
            $settings->fresh()->only(array_keys($before)),
        );

        return response()->json([
            'success' => true,
            'message' => 'SMS Outreach settings updated successfully.',
            'data' => $settings,
        ]);
    }

    /**
     * Save/update internal API Key for tenant.
     * POST /api/outreach/api-key
     */
    public function saveApiKey(Request $request, SettingsAuditService $auditService): JsonResponse
    {
        $tenantId = $this->getTenantId($request);

        $validated = $request->validate([
            'api_key' => ['nullable', 'string', 'min:10'],
            'key_name' => ['nullable', 'string', 'max:100'],
        ]);

        if (empty($validated['api_key'])) {
            $apiKey = TenantApiKey::where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->latest('id')
                ->first();

            if (! $apiKey) {
                return response()->json([
                    'success' => false,
                    'message' => 'No active tenant API key exists. Regenerate a key before saving.',
                ], 422);
            }

            $apiKey->update([
                'key_name' => $validated['key_name'] ?? $apiKey->key_name,
            ]);

            $auditService->record(
                $request,
                $tenantId,
                'tenant_api_key',
                'rename',
                [],
                ['key_name' => $apiKey->key_name, 'status' => $apiKey->status],
            );

            return response()->json([
                'success' => true,
                'message' => 'Tenant API Key label saved successfully.',
                'data' => [
                    'id' => $apiKey->id,
                    'key_name' => $apiKey->key_name,
                    'status' => $apiKey->status,
                ],
            ]);
        }

        $apiKey = TenantApiKey::updateOrCreate(
            ['tenant_id' => $tenantId, 'status' => 'active'],
            [
                'api_key' => trim($validated['api_key']),
                'key_name' => $validated['key_name'] ?? 'AlphaConnect Tenant Key',
                'status' => 'active',
            ]
        );
        $auditService->record(
            $request,
            $tenantId,
            'tenant_api_key',
            'save',
            [],
            ['key_name' => $apiKey->key_name, 'status' => $apiKey->status],
        );

        return response()->json([
            'success' => true,
            'message' => 'Tenant API Key saved successfully.',
            'data' => [
                'id' => $apiKey->id,
                'key_name' => $apiKey->key_name,
                'status' => $apiKey->status,
            ],
        ]);
    }

    /**
     * Regenerate internal API Key for tenant.
     * POST /api/outreach/api-key/regenerate
     */
    public function regenerateApiKey(Request $request, SettingsAuditService $auditService): JsonResponse
    {
        $tenantId = $this->getTenantId($request);
        $apiKey = TenantApiKey::createOrRotateActive($tenantId, 'AlphaConnect Tenant Key');
        $auditService->record(
            $request,
            $tenantId,
            'tenant_api_key',
            'rotate',
            [],
            ['key_name' => $apiKey->key_name, 'status' => $apiKey->status],
        );

        return response()->json([
            'success' => true,
            'message' => 'New Tenant API Key generated successfully.',
            'data' => [
                'id' => $apiKey->id,
                'key_name' => $apiKey->key_name,
                'status' => $apiKey->status,
                'api_key' => $apiKey->api_key,
            ],
        ]);
    }

    /**
     * Save/update external SMS provider credential.
     * POST /api/outreach/provider-key
     *
     * The TalkSasa API key is now managed via the platform .env (TALKSASA_API_KEY).
     * Per-tenant provider keys are no longer stored in the database.
     * This endpoint is retained for compatibility but returns 410 Gone.
     */
    public function saveProviderKey(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Per-tenant provider keys are no longer supported. The platform TalkSasa credential is managed via the environment configuration.',
        ], 410);
    }

    /**
     * Public TalkSasa Delivery Report (DLR) Webhook.
     * POST /api/outreach/dlr
     */
    public function dlrCallback(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        if (empty($payload)) {
            $payload = $request->all();
        }

        if (empty($payload)) {
            $payload = json_decode($request->getContent(), true) ?: [];
        }

        Log::info('TalkSasa DLR Webhook received: '.json_encode($payload));

        if (! empty($payload)) {
            ProcessSmsDlrJob::dispatch($payload);
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Public M-Pesa Topup Webhook.
     * POST /api/outreach/topup/callback
     */
    public function topupCallback(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        if (empty($payload)) {
            $payload = $request->all();
        }

        if (empty($payload)) {
            $payload = json_decode($request->getContent(), true) ?: [];
        }

        $result = $this->topupService->handleMpesaCallback($payload, $request->ip());

        return response()->json([
            'ResultCode' => 0,
            'ResultDesc' => 'Accepted',
        ]);
    }
}
