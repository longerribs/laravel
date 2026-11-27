<?php

namespace App\Services\AI;

use App\Models\AiFrequentQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FrequentQuestionService
{
    public function record(?int $tenantId, string $question): void
    {
        $question = $this->sanitize($question);

        if (mb_strlen($question) < 12) {
            return;
        }

        $now = now();

        DB::table('ai_frequent_questions')->upsert([
            [
                'tenant_scope' => (string) ($tenantId ?? 'global'),
                'question_hash' => hash('sha256', Str::lower($question)),
                'question' => Str::limit($question, 240, ''),
                'ask_count' => 1,
                'last_asked_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['tenant_scope', 'question_hash'], [
            'ask_count' => DB::raw('ai_frequent_questions.ask_count + 1'),
            'last_asked_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function popular(?int $tenantId, int $limit = 5): array
    {
        return AiFrequentQuestion::query()
            ->where('tenant_scope', (string) ($tenantId ?? 'global'))
            ->orderByDesc('ask_count')
            ->orderByDesc('last_asked_at')
            ->limit($limit)
            ->pluck('question')
            ->all();
    }

    protected function sanitize(string $question): string
    {
        $question = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/u', '[email]', $question);
        $question = preg_replace('/(?:\+?\d[\d\s().-]{7,}\d)/u', '[phone]', (string) $question);
        $question = preg_replace('/\b\d{4,}\b/u', '[number]', (string) $question);
        $question = preg_replace('/\s+/u', ' ', strip_tags((string) $question));

        return trim((string) $question);
    }
}