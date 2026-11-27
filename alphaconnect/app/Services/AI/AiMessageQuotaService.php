<?php

namespace App\Services\AI;

use App\Models\AiConversation;
use Illuminate\Support\Facades\DB;

class AiMessageQuotaService
{
    public function limit(): int
    {
        return max(1, (int) config('ai.monthly_message_limit', 20));
    }

    public function resetAt(): string
    {
        return now()->endOfMonth()->toIso8601String();
    }

    public function recordUserMessage(AiConversation $conversation, string $message): bool
    {
        $now = now();
        $monthKey = $now->format('Y-m');

        return DB::transaction(function () use ($conversation, $message, $now, $monthKey): bool {
            $inserted = DB::table('ai_monthly_usage')->insertOrIgnore([
                'user_id' => $conversation->user_id,
                'month_key' => $monthKey,
                'message_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted) {
                $alreadySent = DB::table('ai_messages')
                    ->join('ai_conversations', 'ai_conversations.id', '=', 'ai_messages.conversation_id')
                    ->where('ai_conversations.user_id', $conversation->user_id)
                    ->where('ai_messages.role', 'user')
                    ->where('ai_messages.created_at', '>=', $now->copy()->startOfMonth())
                    ->count();

                DB::table('ai_monthly_usage')
                    ->where('user_id', $conversation->user_id)
                    ->where('month_key', $monthKey)
                    ->update(['message_count' => $alreadySent]);
            }

            $usage = DB::table('ai_monthly_usage')
                ->where('user_id', $conversation->user_id)
                ->where('month_key', $monthKey)
                ->lockForUpdate()
                ->first();

            if ($usage->message_count >= $this->limit()) {
                return false;
            }

            DB::table('ai_monthly_usage')
                ->where('id', $usage->id)
                ->update([
                    'message_count' => $usage->message_count + 1,
                    'updated_at' => $now,
                ]);

            $conversation->messages()->create([
                'role' => 'user',
                'content' => $message,
                'created_at' => $now,
            ]);

            return true;
        });
    }
}