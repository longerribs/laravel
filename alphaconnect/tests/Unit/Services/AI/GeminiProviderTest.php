<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\GeminiProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiProviderTest extends TestCase
{
    public function test_it_streams_gemini_sse_text_using_the_api_key_header(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash',
            'services.gemini.fallback_models' => [],
        ]);

        $chunk = json_encode([
            'candidates' => [[
                'content' => [
                    'parts' => [['text' => 'Hello from Gemini.']],
                ],
            ]],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response("data: {$chunk}\n\n", 200, [
                'Content-Type' => 'text/event-stream',
            ]),
        ]);

        $receivedChunks = [];
        $answer = app(GeminiProvider::class)->stream('Say hello.', function (string $text) use (&$receivedChunks): void {
            $receivedChunks[] = $text;
        });

        $this->assertSame('Hello from Gemini.', $answer);
        $this->assertSame(['Hello from Gemini.'], $receivedChunks);
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), ':streamGenerateContent?alt=sse')
            && $request->hasHeader('x-goog-api-key', 'test-key')
        );
    }
}