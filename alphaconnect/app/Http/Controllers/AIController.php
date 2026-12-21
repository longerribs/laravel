<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\AiToolCall;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AI\AIChatService;
use App\Services\AI\AiMeteredBillingService;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\Settings\SettingsAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AIController extends Controller
{
    public function suggestions(
        Request $request,
        AIChatService $aiChatService,
        AiMeteredBillingService $billingService
    ): JsonResponse {
        $data = $request->validate([
            'context' => ['nullable', 'string', 'max:200'],
        ]);
        $tenant = $this->resolveTenant($request);
        if (! $tenant) {
            return response()->json(['message' => 'An active tenant is required to use ELARA suggestions.'], 409);
        }

        $context = $data['context'] ?? '';
        $cachedSuggestions = $aiChatService->cachedSuggestions($tenant->id, $context);
        if ($cachedSuggestions !== null) {
            return response()->json(['suggestions' => $cachedSuggestions, 'cached' => true]);
        }

        $reservation = $billingService->reserve($tenant, (int) $request->user()->id);
        if (! $reservation) {
            return $this->reservationUnavailableResponse($tenant, $billingService);
        }

        try {
            $result = $aiChatService->generateSuggestionsWithUsage($tenant->id, $context);
        } catch (\Throwable $exception) {
            $billingService->release($reservation);
            throw $exception;
        }

        $providerResult = $result['provider_result'];
        if (! $this->hasVerifiedCompletedUsage($providerResult)) {
            $billingService->release($reservation);

            return response()->json([
                'message' => 'The AI service could not complete suggestions with verified usage. Please try again.',
                'error' => $providerResult['error'] ?? 'generation_incomplete',
            ], 503);
        }

        $usageData = $billingService->finalize(
            $reservation,
            $providerResult['prompt_tokens'],
            $providerResult['completion_tokens'],
            $providerResult['model']
        );
        if (! $usageData) {
            return $this->reservationUnavailableResponse($tenant, $billingService);
        }

        $aiChatService->cacheSuggestions($tenant->id, $context, $result['suggestions']);

        return response()->json([
            'suggestions' => $result['suggestions'],
            'cached' => false,
            'billing_status' => $billingService->getBillingStatus($tenant),
        ]);
    }

    public function billingStatus(Request $request, AiMeteredBillingService $billingService): JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        if (! $tenant) {
            return response()->json(['message' => 'No active tenant found.'], 404);
        }

        return response()->json($billingService->getBillingStatus($tenant));
    }

    public function updateTenantSettings(
        Request $request,
        AiMeteredBillingService $billingService,
        SettingsAuditService $auditService,
    ): JsonResponse {
        $tenant = $this->resolveTenant($request);
        if (! $tenant) {
            return response()->json(['message' => 'No active tenant found.'], 404);
        }

        $authorized = $request->user()->tenantUsers()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->whereIn('role', ['owner', 'admin'])
            ->exists();

        if (! $authorized) {
            return response()->json(['message' => 'Only active tenant owners and admins can update AI settings.'], 403);
        }

        $validated = $request->validate([
            'ai_monthly_budget_ceiling_kes' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'ai_pricing_multiplier' => ['prohibited'],
            'ai_free_tier_credits' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'ai_metered_billing_enabled' => ['nullable', 'boolean'],
        ]);

        $auditFields = [
            'ai_monthly_budget_ceiling_kes',
            'ai_free_tier_credits',
            'ai_metered_billing_enabled',
        ];
        $before = $tenant->only($auditFields);
        $tenant->update(array_filter($validated, fn ($val) => $val !== null));
        $auditService->record(
            $request,
            $tenant->id,
            'elara_settings',
            'update',
            $before,
            $tenant->fresh()->only($auditFields),
        );

        return response()->json([
            'success' => true,
            'billing_status' => $billingService->getBillingStatus($tenant->fresh()),
        ]);
    }

    public function chat(
        Request $request,
        AIChatService $aiChatService,
        AiMeteredBillingService $billingService,
        ToolRegistry $toolRegistry
    ): JsonResponse {
        $user = $request->user();
        $tenant = $this->resolveTenant($request);
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'conversation_id' => $this->conversationIdRules($user?->id, $tenant?->id),
        ]);

        if (! $tenant) {
            return response()->json(['message' => 'An active tenant is required to use ELARA chat. Select an active workspace and try again.'], 409);
        }

        $membership = $this->resolveActiveMembership($user->id, $tenant->id);
        $toolsActive = $this->shouldUseTools($toolRegistry, $tenant);
        if ($toolsActive && ! $membership) {
            return response()->json(['message' => 'Active workspace membership is required to use ELARA tools.'], 403);
        }

        $providerCalls = $toolsActive ? max(1, (int) config('ai.tools.max_provider_calls', 4)) : 1;
        $reservation = $billingService->reserve($tenant, (int) $user->id, $providerCalls);
        if (! $reservation) {
            return $this->reservationUnavailableResponse($tenant, $billingService);
        }

        $conversation = $this->resolveConversation($user, $tenant, $data['conversation_id'] ?? null);
        if (! $conversation) {
            $billingService->release($reservation);

            return response()->json(['message' => 'Conversation not found.'], 404);
        }

        $messageText = trim($data['message']);
        $conversation->messages()->create([
            'role' => 'user',
            'content' => $messageText,
            'created_at' => now(),
        ]);

        $toolContext = ($toolsActive && $membership)
            ? $this->buildToolContext($tenant, $user, $membership, $conversation)
            : null;
        $useTools = $toolContext !== null && $toolRegistry->declarationsFor($toolContext) !== [];

        try {
            $replyData = $useTools
                ? $aiChatService->replyWithTools($toolContext, $messageText)
                : $aiChatService->replyWithUsage($conversation, $messageText);
        } catch (\Throwable $exception) {
            $billingService->release($reservation);
            throw $exception;
        }

        if (! $this->hasVerifiedCompletedUsage($replyData)) {
            $this->finalizeOrReleaseIncomplete($billingService, $reservation, $replyData);

            return response()->json([
                'message' => $replyData['content'] ?? 'The AI service could not complete this response. Please try again.',
                'error' => $replyData['error'] ?? 'generation_incomplete',
            ], 503);
        }

        try {
            $persisted = DB::transaction(function () use ($billingService, $reservation, $replyData, $conversation, $messageText, $toolContext) {
                $usageData = $billingService->finalize(
                    $reservation,
                    $replyData['prompt_tokens'],
                    $replyData['completion_tokens'],
                    $replyData['model']
                );
                if (! $usageData) {
                    return null;
                }

                $metadata = [
                    'prompt_tokens' => $replyData['prompt_tokens'],
                    'completion_tokens' => $replyData['completion_tokens'],
                    'total_tokens' => $replyData['total_tokens'],
                    'model' => $replyData['model'],
                    'is_free_tier' => $usageData['is_free_tier'] ?? true,
                    'cost_kes' => $usageData['cost_kes'] ?? 0.0,
                ];
                if (! empty($replyData['agent'])) {
                    $metadata['agent'] = $replyData['agent'];
                }

                $assistantMessage = $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $replyData['content'],
                    'metadata' => $metadata,
                    'created_at' => now(),
                ]);

                if ($toolContext !== null) {
                    AiToolCall::where('request_id', $toolContext->requestId)
                        ->update(['message_id' => $assistantMessage->id]);
                }

                $conversation->model = $replyData['model'];
                if ($conversation->title === 'New chat') {
                    $conversation->title = Str::limit($messageText, 40, '...');
                }
                $conversation->save();

                return ['usage' => $usageData, 'message' => $assistantMessage];
            }, attempts: 3);
        } catch (\Throwable $exception) {
            $billingService->release($reservation);
            throw $exception;
        }

        if (! $persisted) {
            return $this->reservationUnavailableResponse($tenant, $billingService);
        }

        $usageData = $persisted['usage'];
        $assistantMessage = $persisted['message'];

        return response()->json([
            'conversation_id' => $conversation->id,
            'message' => $assistantMessage->content,
            'role' => 'assistant',
            'created_at' => $assistantMessage->created_at,
            'billing_status' => $billingService->getBillingStatus($tenant),
        ]);
    }

    public function stream(
        Request $request,
        AIChatService $aiChatService,
        AiMeteredBillingService $billingService,
        ToolRegistry $toolRegistry
    ): JsonResponse|StreamedResponse {
        $user = $request->user();
        $tenant = $this->resolveTenant($request);
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'conversation_id' => $this->conversationIdRules($user?->id, $tenant?->id),
        ]);

        if (! $tenant) {
            return response()->json(['message' => 'An active tenant is required to use ELARA chat. Select an active workspace and try again.'], 409);
        }

        $membership = $this->resolveActiveMembership($user->id, $tenant->id);
        $toolsActive = $this->shouldUseTools($toolRegistry, $tenant);
        if ($toolsActive && ! $membership) {
            return response()->json(['message' => 'Active workspace membership is required to use ELARA tools.'], 403);
        }

        $providerCalls = $toolsActive ? max(1, (int) config('ai.tools.max_provider_calls', 4)) : 1;
        $reservation = $billingService->reserve($tenant, (int) $user->id, $providerCalls);
        if (! $reservation) {
            return $this->reservationUnavailableResponse($tenant, $billingService);
        }

        $conversation = $this->resolveConversation($user, $tenant, $data['conversation_id'] ?? null);
        if (! $conversation) {
            $billingService->release($reservation);

            return response()->json(['message' => 'Conversation not found.'], 404);
        }

        $messageText = trim($data['message']);
        $conversation->messages()->create([
            'role' => 'user',
            'content' => $messageText,
            'created_at' => now(),
        ]);

        $toolContext = ($toolsActive && $membership)
            ? $this->buildToolContext($tenant, $user, $membership, $conversation)
            : null;
        $useTools = $toolContext !== null && $toolRegistry->declarationsFor($toolContext) !== [];

        return response()->stream(function () use ($conversation, $messageText, $aiChatService, $tenant, $billingService, $reservation, $toolContext, $useTools): void {
            $emit = static function (string $event, array $data): void {
                echo 'event: '.$event."\n";
                echo 'data: '.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };

            $emit('start', ['conversation_id' => $conversation->id]);

            try {
                $accumulatedText = '';
                $model = null;

                if ($useTools && $toolContext !== null) {
                    $result = $aiChatService->streamReplyWithTools(
                        $toolContext,
                        $messageText,
                        function (string $chunk) use ($emit, &$accumulatedText): void {
                            $accumulatedText .= $chunk;
                            $emit('token', ['text' => $chunk]);
                        },
                        function (string $toolName, string $label, int $turn) use ($emit): void {
                            $emit('tool', [
                                'tool' => $toolName,
                                'label' => $label,
                                'turn' => $turn,
                            ]);
                        }
                    );
                } else {
                    $result = $aiChatService->streamReply(
                        $conversation,
                        $messageText,
                        function (string $chunk) use ($emit, &$accumulatedText): void {
                            $accumulatedText .= $chunk;
                            $emit('token', ['text' => $chunk]);
                        },
                        function (string $servedModel) use (&$model): void {
                            $model = $servedModel;
                        }
                    );
                }

                $result['model'] = $result['model'] ?? $model;
                if (! $this->hasVerifiedCompletedUsage($result)) {
                    $this->finalizeOrReleaseIncomplete($billingService, $reservation, $result);
                    $emit('error', [
                        'message' => $result['content'] ?? 'The AI service could not complete this response. Please try again.',
                        'error' => $result['error'] ?? 'generation_incomplete',
                    ]);

                    return;
                }

                $cleanContent = trim((string) ($result['text'] ?? $accumulatedText));
                $persisted = DB::transaction(function () use ($billingService, $reservation, $result, $conversation, $messageText, $cleanContent, $toolContext) {
                    $usageData = $billingService->finalize(
                        $reservation,
                        $result['prompt_tokens'],
                        $result['completion_tokens'],
                        $result['model']
                    );
                    if (! $usageData) {
                        return null;
                    }

                    $metadata = [
                        'prompt_tokens' => $result['prompt_tokens'],
                        'completion_tokens' => $result['completion_tokens'],
                        'total_tokens' => $result['total_tokens'],
                        'model' => $result['model'],
                        'is_free_tier' => $usageData['is_free_tier'] ?? true,
                        'cost_kes' => $usageData['cost_kes'] ?? 0.0,
                    ];
                    if (! empty($result['agent'])) {
                        $metadata['agent'] = $result['agent'];
                    }

                    $assistantMessage = $conversation->messages()->create([
                        'role' => 'assistant',
                        'content' => $cleanContent,
                        'metadata' => $metadata,
                        'created_at' => now(),
                    ]);

                    if ($toolContext !== null) {
                        AiToolCall::where('request_id', $toolContext->requestId)
                            ->update(['message_id' => $assistantMessage->id]);
                    }

                    $conversation->model = $result['model'];
                    if ($conversation->title === 'New chat') {
                        $conversation->title = Str::limit($messageText, 40, '...');
                    }
                    $conversation->save();

                    return ['usage' => $usageData, 'message' => $assistantMessage];
                }, attempts: 3);
                if (! $persisted) {
                    $emit('error', ['message' => 'AI usage could not be finalized. Please try again.']);

                    return;
                }
                $assistantMessage = $persisted['message'];

                $donePayload = [
                    'conversation_id' => $conversation->id,
                    'message_id' => $assistantMessage->id,
                    'created_at' => $assistantMessage->created_at,
                    'billing_status' => $billingService->getBillingStatus($tenant),
                ];
                if (! empty($result['agent']['tool_calls'])) {
                    $donePayload['tool_calls'] = array_map(
                        fn (array $tc): array => ['name' => $tc['name'], 'status' => $tc['status']],
                        $result['agent']['tool_calls']
                    );
                }

                $emit('done', $donePayload);
            } catch (\Throwable $exception) {
                $billingService->release($reservation);
                report($exception);
                $emit('error', ['message' => 'The AI service could not complete this response. Please try again.']);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function resolveTenant(Request $request): ?Tenant
    {
        $tenantId = $request->user()?->tenant_id;

        return $tenantId ? Tenant::find($tenantId) : null;
    }

    private function hasVerifiedCompletedUsage(array $result): bool
    {
        return ($result['completed'] ?? false) === true
            && ($result['usage_available'] ?? false) === true
            && ($result['finish_reason'] ?? null) === 'STOP'
            && empty($result['error'])
            && ! in_array($result['model'] ?? null, [null, '', 'local-fallback', 'unavailable'], true)
            && is_numeric($result['prompt_tokens'] ?? null)
            && is_numeric($result['completion_tokens'] ?? null)
            && is_numeric($result['total_tokens'] ?? null)
            && (string) ($result['text'] ?? $result['content'] ?? '') !== '';
    }

    private function reservationUnavailableResponse(Tenant $tenant, AiMeteredBillingService $billingService): JsonResponse
    {
        $license = $tenant->license;
        if ($license && ($license->isExpired() || $license->status === 'cancelled')) {
            return response()->json([
                'error' => 'license_expired',
                'message' => 'AlphaConnect platform license has expired. Please renew your subscription to use ELARA AI.',
                'redirect' => route('dashboard'),
            ], 403);
        }

        $status = $billingService->getBillingStatus($tenant);
        $message = $tenant->ai_metered_billing_enabled
            ? 'The tenant AI monthly budget has been reached. Please contact your administrator to increase the budget.'
            : 'The tenant included AI credits are exhausted and paid AI usage is disabled. Please contact your administrator.';

        return response()->json([
            'message' => $message,
            'billing_status' => $status,
        ], 429);
    }

    private function resolveConversation($user, Tenant $tenant, ?int $conversationId): ?AiConversation
    {
        if (! empty($conversationId)) {
            return AiConversation::where('id', $conversationId)
                ->where('user_id', $user->id)
                ->where('tenant_id', $tenant->id)
                ->first();
        }

        return AiConversation::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'title' => 'New chat',
            'provider' => 'gemini',
            'model' => config('services.gemini.model', 'gemini-3.5-flash-lite'),
        ]);
    }

    private function conversationIdRules(?int $userId, ?int $tenantId): array
    {
        if (! $userId || ! $tenantId) {
            return ['nullable', 'integer'];
        }

        return [
            'nullable',
            'integer',
            Rule::exists('ai_conversations', 'id')
                ->where(fn ($query) => $query->where('user_id', $userId)->where('tenant_id', $tenantId)),
        ];
    }

    private function resolveActiveMembership(int $userId, int $tenantId): ?TenantUser
    {
        return TenantUser::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first();
    }

    private function shouldUseTools(ToolRegistry $registry, Tenant $tenant): bool
    {
        if (! (bool) config('ai.tools.enabled', false)) {
            return false;
        }

        $allowlist = config('ai.tools.tenant_allowlist', []);
        if (is_array($allowlist) && $allowlist !== [] && ! in_array((int) $tenant->id, array_map('intval', $allowlist), true)) {
            return false;
        }

        return true;
    }

    private function buildToolContext(Tenant $tenant, $user, TenantUser $membership, AiConversation $conversation): ToolContext
    {
        return new ToolContext(
            tenant: $tenant,
            user: $user,
            membership: $membership,
            role: (string) ($membership->role ?: 'viewer'),
            conversation: $conversation,
            requestId: (string) Str::uuid(),
            now: now($tenant->timezone ?: config('app.timezone', 'Africa/Nairobi')),
            flags: (array) config('ai.tools', []),
            canUseTools: true,
            liveRouter: (bool) config('ai.tools.live_router_calls', false),
        );
    }

    private function finalizeOrReleaseIncomplete(
        AiMeteredBillingService $billingService,
        $reservation,
        array $result
    ): void {
        if (
            ($result['usage_available'] ?? false) === true
            && is_numeric($result['prompt_tokens'] ?? null)
            && is_numeric($result['completion_tokens'] ?? null)
            && ! in_array($result['model'] ?? null, [null, '', 'local-fallback', 'unavailable'], true)
        ) {
            try {
                DB::transaction(function () use ($billingService, $reservation, $result): void {
                    $finalized = $billingService->finalize(
                        $reservation,
                        (int) $result['prompt_tokens'],
                        (int) $result['completion_tokens'],
                        (string) $result['model']
                    );
                    if (! $finalized) {
                        $billingService->release($reservation);
                    }
                }, attempts: 3);

                return;
            } catch (\Throwable) {
                // Fall through to release
            }
        }

        $billingService->release($reservation);
    }
}
