<?php

namespace App\Services\AI;

use App\Models\AiConversation;
use App\Services\AI\Agent\AgentLoop;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\AI\Tools\ToolContext;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AIChatService
{
    public function __construct(
        protected AIPromptBuilder $promptBuilder,
        protected DocumentationRetrievalService $documentationRetrievalService,
        protected AiProviderInterface $geminiProvider,
        protected FrequentQuestionService $frequentQuestionService,
        protected ?AgentLoop $agentLoop = null,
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
        $cleanAnswer = $this->formatHumanReadable((string) ($result['text'] ?? ''));

        return [
            'content' => $cleanAnswer ?: 'I could not find a clear answer from the current project docs. Please try a more specific question.',
            'prompt_tokens' => is_numeric($result['prompt_tokens'] ?? null) ? (int) $result['prompt_tokens'] : null,
            'completion_tokens' => is_numeric($result['completion_tokens'] ?? null) ? (int) $result['completion_tokens'] : null,
            'total_tokens' => is_numeric($result['total_tokens'] ?? null) ? (int) $result['total_tokens'] : null,
            'model' => $result['model'] ?? 'gemini-3.5-flash-lite',
            'completed' => (bool) ($result['completed'] ?? false),
            'usage_available' => (bool) ($result['usage_available'] ?? false),
            'finish_reason' => $result['finish_reason'] ?? null,
            'error' => $result['error'] ?? null,
        ];
    }

    public function cachedSuggestions(?int $tenantId, string $context = ''): ?array
    {
        $cacheKey = $this->suggestionCacheKey($tenantId, $context);
        $suggestions = Cache::get($cacheKey);

        return is_array($suggestions) ? $suggestions : null;
    }

    public function generateSuggestionsWithUsage(?int $tenantId, string $context = ''): array
    {
        $context = Str::limit(trim($context), 180, '');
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

        $providerResult = $this->geminiProvider->generateWithUsage($prompt);
        $json = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim((string) ($providerResult['text'] ?? '')));
        $decoded = json_decode((string) $json, true);
        $suggestions = is_array($decoded) ? $decoded : [];
        $suggestions = array_values(array_unique(array_filter($suggestions, fn ($item): bool => is_string($item) && mb_strlen(trim($item)) >= 8 && mb_strlen(trim($item)) <= 100
        )));

        return [
            'suggestions' => array_slice($suggestions ?: $popular, 0, 4),
            'provider_result' => $providerResult,
        ];
    }

    public function cacheSuggestions(?int $tenantId, string $context, array $suggestions): void
    {
        Cache::put($this->suggestionCacheKey($tenantId, $context), $suggestions, now()->addMinutes(5));
    }

    private function suggestionCacheKey(?int $tenantId, string $context): string
    {
        $context = Str::limit(trim($context), 180, '');

        return 'elara-suggestions:'.($tenantId ?? 'global').':'.hash('sha256', Str::lower($context));
    }

    public function streamReply(AiConversation $conversation, string $message, Closure $onChunk, ?callable $onModel = null): array
    {
        $this->frequentQuestionService->record($conversation->tenant_id, $message);
        $documents = $this->documentationRetrievalService->search($message);
        $prompt = $this->promptBuilder->build($message, $documents);

        return $this->geminiProvider->stream($prompt, $onChunk, $onModel);
    }

    public function replyWithTools(ToolContext $ctx, string $message): array
    {
        $this->frequentQuestionService->record($ctx->tenant->id, $message);
        $documents = (bool) config('ai.tools.include_docs', true)
            ? $this->documentationRetrievalService->search($message)
            : [];

        $loop = $this->agentLoop ?? app(AgentLoop::class);
        $agentResult = $loop->run($ctx, $message, $documents, stream: false);
        $result = $agentResult->toControllerResult();
        $result['content'] = $this->formatHumanReadable((string) ($result['content'] ?? ''));
        $result['text'] = $result['content'];

        return $result;
    }

    public function streamReplyWithTools(
        ToolContext $ctx,
        string $message,
        Closure $onChunk,
        ?callable $onToolStart = null
    ): array {
        $this->frequentQuestionService->record($ctx->tenant->id, $message);
        $documents = (bool) config('ai.tools.include_docs', true)
            ? $this->documentationRetrievalService->search($message)
            : [];

        $loop = $this->agentLoop ?? app(AgentLoop::class);
        $agentResult = $loop->run($ctx, $message, $documents, stream: true, onChunk: $onChunk, onToolStart: $onToolStart);
        $result = $agentResult->toControllerResult();
        $result['content'] = $this->formatHumanReadable((string) ($result['content'] ?? ''));
        $result['text'] = $result['content'];

        return $result;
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
