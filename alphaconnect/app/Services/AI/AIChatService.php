<?php

namespace App\Services\AI;

use App\Models\AiConversation;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AIChatService
{
    public function __construct(
        protected AIPromptBuilder $promptBuilder,
        protected DocumentationRetrievalService $documentationRetrievalService,
        protected GeminiProvider $geminiProvider,
        protected FrequentQuestionService $frequentQuestionService,
    ) {}

    public function reply(AiConversation $conversation, string $message): string
    {
        return $this->replyWithUsage($conversation, $message)['content'];
    }

    public function replyWithUsage(AiConversation $conversation, string $message): array
    {
        $this->frequentQuestionService->record($conversation->tenant_id, $message);

        $relevantDocs = $this->documentationRetrievalService->search($message);
        $prompt = $this->promptBuilder->build($message, $relevantDocs);

        $result = $this->geminiProvider->generateWithUsage($prompt);
        if (empty($result) || ! isset($result['text'])) {
            $generated = $this->geminiProvider->generate($prompt);
            $result = [
                'text' => $generated,
                'prompt_tokens' => (int) ceil(mb_strlen($prompt) / 4),
                'completion_tokens' => (int) ceil(mb_strlen($generated) / 4),
                'total_tokens' => (int) ceil((mb_strlen($prompt) + mb_strlen($generated)) / 4),
                'model' => config('services.gemini.model', 'gemini-3.5-flash-lite'),
            ];
        }

        $cleanAnswer = $this->formatHumanReadable($result['text'] ?? '');

        return [
            'content' => $cleanAnswer ?: 'I could not find a clear answer from the current project docs. Please try a more specific question.',
            'prompt_tokens' => (int) ($result['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($result['completion_tokens'] ?? 0),
            'total_tokens' => (int) ($result['total_tokens'] ?? 0),
            'model' => $result['model'] ?? 'gemini-3.5-flash-lite',
        ];
    }

    public function suggestions(?int $tenantId, string $context = ''): array
    {
        $context = Str::limit(trim($context), 180, '');
        $cacheKey = 'elara-suggestions:'.($tenantId ?? 'global').':'.hash('sha256', Str::lower($context));

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($tenantId, $context): array {
            $popular = $this->frequentQuestionService->popular($tenantId, 5);
            $searchText = $context !== '' ? $context : 'ALPHACONNECT product guides and technical documentation';
            $docs = $this->documentationRetrievalService->search($searchText);
            $docContext = collect($docs)
                ->map(fn (array $doc): string => ($doc['title'] ?? '').': '.($doc['heading'] ?? ''))
                ->implode("\n");
            $prompt = 'Return only a JSON array of 3 short, useful follow-up questions about ALPHACONNECT. '
                ."Use the available documentation topics and popular questions. Do not answer the questions.\n"
                .'Context: '.($context !== '' ? $context : 'dashboard assistant')."\n"
                .'Popular questions: '.json_encode($popular, JSON_UNESCAPED_SLASHES)."\n"
                .'Documentation topics: '.$docContext;

            $generated = $this->geminiProvider->generate($prompt);
            $json = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($generated));
            $decoded = json_decode((string) $json, true);
            $suggestions = is_array($decoded) ? $decoded : [];
            $suggestions = array_values(array_unique(array_filter($suggestions, fn ($item): bool => is_string($item) && mb_strlen(trim($item)) >= 8 && mb_strlen(trim($item)) <= 100
            )));

            return array_slice($suggestions ?: $popular, 0, 4);
        });
    }

    public function streamReply(AiConversation $conversation, string $message, Closure $onChunk): string
    {
        $this->frequentQuestionService->record($conversation->tenant_id, $message);
        $documents = $this->documentationRetrievalService->search($message);
        $prompt = $this->promptBuilder->build($message, $documents);

        return $this->geminiProvider->stream($prompt, $onChunk);
    }

    public function formatHumanReadable(string $text): string
    {
        // Remove markdown heading hashes (#, ##, ###, etc.) at line starts
        $text = preg_replace('/^\s*#{1,6}\s+/m', '', $text);

        // Remove markdown bold and italic markers (**text**, __text__, *text*, _text_)
        $text = preg_replace('/(\*\*|__)(.*?)\1/', '$2', $text);
        $text = preg_replace('/(?<!\w)(\*|_)(.*?)\1(?!\w)/', '$2', $text);

        // Strip any residual markdown asterisks or hashes
        $text = str_replace(['**', '##', '###', '####'], '', $text);

        // Normalize excessive line breaks
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }
}
