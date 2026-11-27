<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AIConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $conversations = AiConversation::query()
            ->where('user_id', $request->user()->id)
            ->latest('updated_at')
            ->get(['id', 'title', 'updated_at']);

        return response()->json($conversations);
    }

    public function store(Request $request): JsonResponse
    {
        $conversation = AiConversation::create([
            'tenant_id' => $request->user()->tenant_id,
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
        if ((int) $conversation->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'id' => $conversation->id,
            'title' => $conversation->title,
            'messages' => $conversation->messages()->get()->map(fn ($message) => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'created_at' => $message->created_at,
            ]),
        ]);
    }

    public function destroy(Request $request, AiConversation $conversation): JsonResponse
    {
        if ((int) $conversation->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $conversation->delete();

        return response()->json(['deleted' => true]);
    }
}
