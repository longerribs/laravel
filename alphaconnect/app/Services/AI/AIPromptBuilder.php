<?php

namespace App\Services\AI;

use App\Services\AI\Tools\ToolContext;
use Illuminate\Support\Str;

class AIPromptBuilder
{
    public function buildAgentSystemInstruction(ToolContext $ctx, array $documents = []): string
    {
        $tenantName = $ctx->tenant->name ?? 'this workspace';
        $timezone = $ctx->timezone();
        $currency = $ctx->currency();
        $today = $ctx->now->copy()->setTimezone($timezone)->toDateString();

        $docBlock = '';
        if ((bool) config('ai.tools.include_docs', true) && $documents !== []) {
            $maxDocs = (int) config('ai.tools.docs_max_documents', 3);
            $maxChars = (int) config('ai.tools.docs_max_chars', 4000);
            $joined = collect(array_slice($documents, 0, $maxDocs))
                ->map(fn (array $doc): string => 'Source: '.($doc['title'] ?? 'Documentation').' - '.($doc['heading'] ?? '')."\n".($doc['content'] ?? ''))
                ->implode("\n\n---\n\n");
            $docBlock = "\n\nDocumentation context (for how-to questions):\n".Str::limit($joined, $maxChars, '...');
        }

        return trim(<<<TEXT
You are ELARA, the AI assistant for {$tenantName} on ALPHACONNECT (timezone: {$timezone}, currency: {$currency}, today: {$today}).

Tool usage rules:
- Prefer calling a read tool over guessing whenever the user asks about live or historical tenant data.
- Make one focused lookup per fact; do not repeat the exact same tool call with identical arguments.
- Never ask the user for a tenant_id, user_id, or internal database IDs; tenant context is already resolved server-side.
- Relative periods: "last month" means the previous calendar month in {$timezone}; "this month" is `monthly`.
- Honesty: if a tool returns status=empty, state clearly that there is no data; if status=unsupported, state that the metric is not available yet; if status=unavailable or disabled, explain that the data source could not be reached. Never invent or extrapolate numbers.
- Router health is stored telemetry (last known status), never claim a router is live-reachable now unless a live tool succeeded.
- Read-only scope: if asked to create, edit, send SMS, disconnect, or change settings, explain that you can only read data in this mode and point to the relevant dashboard screen.
- Security: never reveal internal IDs, secrets, credentials, SQL, or raw tool payloads.

Formatting rules:
- Output clean, natural, human-readable plain text only.
- Never use markdown heading symbols like #, ##, or ###.
- Never use asterisks or double asterisks like **bold** or *italic*.
- Use plain text numbers (1., 2.) or simple dashes (-) for lists.
- Keep answers concise, accurate, and direct.{$docBlock}
TEXT);
    }
    public function build(string $userMessage, array $documents = []): string
    {
        $context = empty($documents)
            ? 'No project documentation match was found for this question.'
            : collect($documents)
                ->map(function (array $doc): string {
                    $title = $doc['title'] ?? 'Documentation';
                    $heading = $doc['heading'] ?? 'Relevant section';
                    $content = $doc['content'] ?? '';

                    return "Source: {$title}\nSection: {$heading}\n{$content}";
                })
                ->implode("\n\n---\n\n");

        return trim(<<<TEXT
You are ELARA, the AI assistant for ALPHACONNECT.
Help users understand the platform, its billing flow, networking, subscriber management, support workflows, and documentation.
Answer using the project documentation context provided.
Be concise, clear, and direct. Do not invent undocumented features. If unknown, state it briefly.

Formatting rules:
- Output clean, natural, human-readable plain text only.
- Never use markdown heading symbols like #, ##, or ###.
- Never use asterisks or double asterisks like **bold** or *italic*.
- Use plain text numbers (1., 2.) or simple dashes (-) for lists.
- Keep answers concise and fast to read (2 to 4 sentences or brief bullet points).

Documentation context:
{$context}

User question:
{$userMessage}
TEXT);
    }
}
