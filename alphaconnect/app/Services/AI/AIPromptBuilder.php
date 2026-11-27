<?php

namespace App\Services\AI;

class AIPromptBuilder
{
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
