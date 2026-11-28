<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\Tenant;
use App\Services\AI\AIChatService;
use App\Services\AI\AiMessageQuotaService;
use App\Services\AI\AiMeteredBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AIController extends Controller
{
    public function suggestions(Request $request, AIChatService $aiChatService): JsonResponse
    {
        $data = $request->validate([
            'context' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json([
            'suggestions' => $aiChatService->suggestions(
                $request->user()->tenant_id,
                $data['context'] ?? '',
            ),
        ]);
    }

    public function billingStatus(Request $request, AiMeteredBillingService $billingService): JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        if (!$tenant) {
            return response()->json(['message' => 'No active tenant found.'], 404);
        }

        return response()->json($billingService->getBillingStatus($tenant));
    }

    public function updateTenantSettings(Request $request, AiMeteredBillingService $billingService): JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        if (!$tenant) {
            return response()->json(['message' => 'No active tenant found.'], 404);
        }

        $validated = $request->validate([
            'ai_monthly_budget_ceiling_kes' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'ai_pricing_multiplier' => ['nullable', 'numeric', 'min:0.1', 'max:10'],
            'ai_free_tier_credits' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'ai_metered_billing_enabled' => ['nullable', 'boolean'],
        ]);

        $tenant->update(array_filter($validated, fn($val) => $val !== null));

        return response()->json([
            'success' => true,
            'billing_status' => $billingService->getBillingStatus($tenant->fresh()),
        ]);
    }

    public function chat(
        Request $request,
        AIChatService $aiChatService,
        AiMeteredBillingService $billingService,
        AiMessageQuotaService $quota
    ): JsonResponse {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'conversation_id' => ['nullable', 'integer', 'exists:ai_conversations,id'],
        ]);

        $user = $request->user();
        $tenant = $this->resolveTenant($request);

        if ($tenant && $tenant->ai_metered_billing_enabled) {
            if (!$billingService->canPrompt($tenant)) {
                $status = $billingService->getBillingStatus($tenant);

                return response()->json([
                    'message' => 'Monthly AI spending limit of KES ' . number_format($status['metered']['budget_ceiling_kes'], 2) . ' reached. Please contact your administrator to increase the budget.',
                    'billing_status' => $status,
                ], 429);
            }
        }

        $conversation = $this->resolveConversation($user, $data['conversation_id'] ?? null);
        if (!$conversation) {
            return response()->json(['message' => 'Conversation not found.'], 404);
        }

        $messageText = trim($data['message']);

        // Non-metered path: quota service owns user-message write + count enforcement
        if (!$tenant || !$tenant->ai_metered_billing_enabled) {
            if (!$quota->recordUserMessage($conversation, $messageText)) {
                return response()->json([
                    'message' => 'You have reached your monthly limit of ' . $quota->limit() . ' messages. Your limit resets next month.',
                    'limit' => $quota->limit(),
                    'resets_at' => $quota->resetAt(),
                ], 429);
            }
        } else {
            // Metered path: controller owns user-message write
            $conversation->messages()->create([
                'role' => 'user',
                'content' => $messageText,
                'created_at' => now(),
            ]);
        }

        $replyData = $aiChatService->replyWithUsage($conversation, $messageText);

        $usageData = ($tenant && $tenant->ai_metered_billing_enabled)
            ? $billingService->recordUsage(
                $tenant,
                $replyData['prompt_tokens'],
                $replyData['completion_tokens'],
                $replyData['model']
            )
            : null;

        $assistantMessage = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $replyData['content'],
            'metadata' => [
                'prompt_tokens' => $replyData['prompt_tokens'],
                'completion_tokens' => $replyData['completion_tokens'],
                'total_tokens' => $replyData['total_tokens'],
                'model' => $replyData['model'],
                'is_free_tier' => $usageData['is_free_tier'] ?? true,
                'cost_kes' => $usageData['cost_kes'] ?? 0.0,
            ],
            'created_at' => now(),
        ]);

        if ($conversation->title === 'New chat') {
            $conversation->title = Str::limit($messageText, 40, '...');
            $conversation->save();
        }

        return response()->json([
            'conversation_id' => $conversation->id,
            'message' => $assistantMessage->content,
            'role' => 'assistant',
            'created_at' => $assistantMessage->created_at,
            'billing_status' => ($tenant && $tenant->ai_metered_billing_enabled) ? $billingService->getBillingStatus($tenant) : null,
        ]);
    }

    public function stream(
        Request $request,
        AIChatService $aiChatService,
        AiMeteredBillingService $billingService,
        AiMessageQuotaService $quota
    ): JsonResponse|StreamedResponse {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'conversation_id' => ['nullable', 'integer', 'exists:ai_conversations,id'],
        ]);

        $user = $request->user();
        $tenant = $this->resolveTenant($request);

        if ($tenant && $tenant->ai_metered_billing_enabled) {
            if (!$billingService->canPrompt($tenant)) {
                $status = $billingService->getBillingStatus($tenant);

                return response()->json([
                    'message' => 'Monthly AI spending limit of KES ' . number_format($status['metered']['budget_ceiling_kes'], 2) . ' reached. Please contact your administrator to increase the budget.',
                    'billing_status' => $status,
                ], 429);
            }
        }

        $conversation = $this->resolveConversation($user, $data['conversation_id'] ?? null);
        if (!$conversation) {
            return response()->json(['message' => 'Conversation not found.'], 404);
        }

        $messageText = trim($data['message']);

        // Non-metered path: quota service owns user-message write + count enforcement
        if (!$tenant || !$tenant->ai_metered_billing_enabled) {
            if (!$quota->recordUserMessage($conversation, $messageText)) {
                return response()->json([
                    'message' => 'You have reached your monthly limit of ' . $quota->limit() . ' messages. Your limit resets next month.',
                    'limit' => $quota->limit(),
                    'resets_at' => $quota->resetAt(),
                ], 429);
            }
        } else {
            // Metered path: controller owns user-message write
            $conversation->messages()->create([
                'role' => 'user',
                'content' => $messageText,
                'created_at' => now(),
            ]);
        }

        return response()->stream(function () use ($conversation, $messageText, $aiChatService, $tenant, $billingService): void {
            $emit = static function (string $event, array $data): void {
                echo 'event: ' . $event . "\n";
                echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };

            $emit('start', ['conversation_id' => $conversation->id]);

            try {
                $accumulatedText = '';
                $answer = $aiChatService->streamReply($conversation, $messageText, function (string $chunk) use ($emit, &$accumulatedText): void {
                    $accumulatedText .= $chunk;
                    $emit('token', ['text' => $chunk]);
                });

                $cleanContent = trim($answer ?: $accumulatedText);
                $estimatedPromptTokens = (int) ceil(mb_strlen($messageText) / 4);
                $estimatedCompletionTokens = (int) ceil(mb_strlen($cleanContent) / 4);
                $model = config('services.gemini.model', 'gemini-3.5-flash-lite');

                $usageData = ($tenant && $tenant->ai_metered_billing_enabled)
                    ? $billingService->recordUsage($tenant, $estimatedPromptTokens, $estimatedCompletionTokens, $model)
                    : null;

                $assistantMessage = $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $cleanContent,
                    'metadata' => [
                        'prompt_tokens' => $estimatedPromptTokens,
                        'completion_tokens' => $estimatedCompletionTokens,
                        'total_tokens' => $estimatedPromptTokens + $estimatedCompletionTokens,
                        'model' => $model,
                        'is_free_tier' => $usageData['is_free_tier'] ?? true,
                        'cost_kes' => $usageData['cost_kes'] ?? 0.0,
                    ],
                    'created_at' => now(),
                ]);

                if ($conversation->title === 'New chat') {
                    $conversation->title = Str::limit($messageText, 40, '...');
                    $conversation->save();
                }

                $emit('done', [
                    'conversation_id' => $conversation->id,
                    'message_id' => $assistantMessage->id,
                    'created_at' => $assistantMessage->created_at,
                    'billing_status' => ($tenant && $tenant->ai_metered_billing_enabled) ? $billingService->getBillingStatus($tenant) : null,
                ]);
            } catch (\Throwable $exception) {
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

    private function resolveConversation($user, ?int $conversationId): ?AiConversation
    {
        if (!empty($conversationId)) {
            return AiConversation::where('id', $conversationId)
                ->where('user_id', $user->id)
                ->first();
        }

        return AiConversation::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'title' => 'New chat',
            'provider' => 'gemini',
            'model' => config('services.gemini.model', 'gemini-3.5-flash-lite'),
        ]);
    }
}
