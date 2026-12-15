<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id;

        if (! $tenantId) {
            return response()->json(['message' => 'An active tenant is required to access ELARA conversations.'], 409);
        }

        $conversations = AiConversation::query()
            ->where('user_id', $request->user()->id)
            ->where('tenant_id', $tenantId)
            ->latest('updated_at')
            ->get(['id', 'title', 'updated_at']);

        return response()->json($conversations);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->user()->tenant_id;

        if (! $tenantId) {
            return response()->json(['message' => 'An active tenant is required to create an ELARA conversation.'], 409);
        }

        $conversation = AiConversation::create([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()->id,
            'title' => 'New chat',
            'provider' => 'gemini',
            'model' => config('services.gemini.model', 'gemini-3.5-flash-lite'),
        ]);

        return response()->json([
            'id' => $conversation->id,
            'title' => $conversation->title,
            'updated_at' => $conversation->updated_at,
        ], 201);
    }

    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $tenantId = $request->user()->tenant_id;

        if (! $tenantId || (int) $conversation->user_id !== (int) $request->user()->id || (int) $conversation->tenant_id !== $tenantId) {
            return response()->json(['message' => 'Conversation not found.'], 404);
        }

        return response()->json([
            'id' => $conversation->id,
            'title' => $conversation->title,
            'messages' => $conversation->messages()->get()->map(fn ($message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'metadata' => $message->metadata,
                'created_at' => $message->created_at,
            ]),
        ]);
    }

    public function destroy(Request $request, AiConversation $conversation): JsonResponse
    {
        $tenantId = $request->user()->tenant_id;

        if (! $tenantId || (int) $conversation->user_id !== (int) $request->user()->id || (int) $conversation->tenant_id !== $tenantId) {
            return response()->json(['message' => 'Conversation not found.'], 404);
        }

        $conversation->delete();

        return response()->json(['deleted' => true]);
    }
}
