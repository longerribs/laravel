<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Services\AI\AiMessageQuotaService;
use App\Services\AI\AIChatService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Str;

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

    public function stream(Request $request, AIChatService $aiChatService, AiMessageQuotaService $quota): JsonResponse|StreamedResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'conversation_id' => ['nullable', 'integer', 'exists:ai_conversations,id'],
        ]);

        $messageText = trim($data['message']);
        $conversation = $this->prepareConversation($request, $data, $messageText, $quota);
        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        return response()->stream(function () use ($conversation, $messageText, $aiChatService): void {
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
                $answer = $aiChatService->streamReply($conversation, $messageText, function (string $chunk) use ($emit): void {
                    $emit('token', ['text' => $chunk]);
                });

                $assistantMessage = $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => trim($answer),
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

    public function chat(Request $request, AIChatService $aiChatService, AiMessageQuotaService $quota): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'conversation_id' => ['nullable', 'integer', 'exists:ai_conversations,id'],
        ]);

        $messageText = trim($data['message']);
        $conversation = $this->prepareConversation($request, $data, $messageText, $quota);
        if ($conversation instanceof JsonResponse) {
            return $conversation;
        }

        $reply = $aiChatService->reply($conversation, $messageText);

        $assistantMessage = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $reply,
            'created_at' => now(),
        ]);

        $conversation->title = $conversation->title === 'New chat'
            ? Str::limit($messageText, 40, '...')
            : $conversation->title;
        $conversation->save();

        return response()->json([
            'conversation_id' => $conversation->id,
            'message' => $assistantMessage->content,
            'role' => 'assistant',
            'created_at' => $assistantMessage->created_at,
        ]);
    }

    private function prepareConversation(
        Request $request,
        array $data,
        string $message,
        AiMessageQuotaService $quota,
    ): AiConversation|JsonResponse {
        return DB::transaction(function () use ($request, $data, $message, $quota): AiConversation|JsonResponse {
            $user = $request->user();
            $created = false;

            if (! empty($data['conversation_id'])) {
                $conversation = AiConversation::where('id', $data['conversation_id'])
                    ->where('user_id', $user->id)
                    ->first();

                if (! $conversation) {
                    return response()->json(['message' => 'Conversation not found.'], 404);
                }
            } else {
                $conversation = AiConversation::create([
                    'tenant_id' => $user->tenant_id,
                    'user_id' => $user->id,
                    'title' => 'New chat',
                    'provider' => 'gemini',
                    'model' => config('services.gemini.model', 'gemini-2.5-flash'),
                ]);
                $created = true;
            }

            if (! $quota->recordUserMessage($conversation, $message)) {
                if ($created) {
                    $conversation->delete();
                }

                return response()->json([
                    'message' => 'You have reached your monthly limit of '.$quota->limit().' messages. Your limit resets next month.',
                    'limit' => $quota->limit(),
                    'resets_at' => $quota->resetAt(),
                ], 429);
            }

            return $conversation;
        });
    }
}
