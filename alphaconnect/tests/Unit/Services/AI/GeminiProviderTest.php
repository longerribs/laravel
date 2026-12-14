<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\GeminiProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiProviderTest extends TestCase
{
    public function test_it_uses_the_configured_fallback_when_the_primary_model_fails(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => ['gemini-3.5-flash-lite'],
        ]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/gemini-2.5-flash-lite:')) {
                return Http::response(['error' => ['message' => 'Model unavailable']], 404);
            }

            return Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Fallback response.']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 12,
                    'candidatesTokenCount' => 5,
                    'totalTokenCount' => 17,
                ],
            ], 200);
        });

        $result = app(GeminiProvider::class)->generateWithUsage('Say hello.');

        $this->assertSame('Fallback response.', $result['text']);
        $this->assertSame('gemini-3.5-flash-lite', $result['model']);
        $this->assertTrue($result['completed']);
        $this->assertTrue($result['usage_available']);
        $this->assertSame(17, $result['total_tokens']);
        $requests = Http::recorded()->map(fn (array $recorded): string => $recorded[0]->url())->all();
        $this->assertCount(2, $requests);
        $this->assertStringContainsString('/gemini-2.5-flash-lite:', $requests[0]);
        $this->assertStringContainsString('/gemini-3.5-flash-lite:', $requests[1]);
    }

    public function test_it_reports_the_fallback_model_when_streaming_after_primary_failure(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => ['gemini-3.5-flash-lite'],
        ]);

        $chunks = [
            ['candidates' => [['content' => ['parts' => [['text' => 'Fallback stream.']]]]]],
            [
                'candidates' => [['finishReason' => 'STOP']],
                'usageMetadata' => [
                    'promptTokenCount' => 12,
                    'candidatesTokenCount' => 5,
                    'totalTokenCount' => 17,
                ],
            ],
        ];
        $streamBody = implode("\n\n", array_map(fn (array $chunk): string => 'data: '.json_encode($chunk), $chunks))."\n\n";

        Http::fake(function (Request $request) use ($streamBody) {
            if (str_contains($request->url(), '/gemini-2.5-flash-lite:')) {
                return Http::response(['error' => ['message' => 'Model unavailable']], 404);
            }

            return Http::response($streamBody, 200, [
                'Content-Type' => 'text/event-stream',
            ]);
        });

        $servedModel = null;
        $result = app(GeminiProvider::class)->stream(
            'Say hello.',
            static function (string $text): void {},
            function (string $model) use (&$servedModel): void {
                $servedModel = $model;
            }
        );

        $this->assertSame('Fallback stream.', $result['text']);
        $this->assertTrue($result['completed']);
        $this->assertSame(17, $result['total_tokens']);
        $this->assertSame('gemini-3.5-flash-lite', $servedModel);
        $this->assertCount(2, Http::recorded());
    }

    public function test_it_reports_unavailable_when_all_generation_models_fail(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => ['gemini-3.5-flash-lite'],
        ]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 503)]);

        $result = app(GeminiProvider::class)->generateWithUsage('Say hello.');

        $this->assertSame('unavailable', $result['model']);
        $this->assertSame(2, Http::recorded()->count());
    }

    public function test_it_reports_unavailable_when_all_streaming_models_fail(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => ['gemini-3.5-flash-lite'],
        ]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 503)]);

        $servedModel = null;
        $result = app(GeminiProvider::class)->stream(
            'Say hello.',
            static function (string $text): void {},
            function (string $model) use (&$servedModel): void {
                $servedModel = $model;
            }
        );

        $this->assertSame('unavailable', $result['model']);
        $this->assertFalse($result['completed']);
        $this->assertSame('provider_unavailable', $result['error']);
        $this->assertSame('unavailable', $servedModel);
        $this->assertSame(2, Http::recorded()->count());
    }

    public function test_it_reports_local_fallback_when_streaming_without_an_api_key(): void
    {
        config(['services.gemini.api_key' => null]);

        $servedModel = null;
        $result = app(GeminiProvider::class)->stream(
            'Say hello.',
            static function (string $text): void {},
            function (string $model) use (&$servedModel): void {
                $servedModel = $model;
            }
        );

        $this->assertSame('local-fallback', $result['model']);
        $this->assertFalse($result['usage_available']);
        $this->assertSame('local-fallback', $servedModel);
        Http::assertNothingSent();
    }

    public function test_it_reports_local_fallback_when_generating_without_an_api_key(): void
    {
        config(['services.gemini.api_key' => null]);

        $result = app(GeminiProvider::class)->generateWithUsage('Say hello.');

        $this->assertSame('local-fallback', $result['model']);
        Http::assertNothingSent();
    }

    public function test_it_streams_gemini_sse_text_using_the_api_key_header(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => [],
        ]);

        $chunks = [
            ['candidates' => [['content' => ['parts' => [['text' => 'Hello from Gemini.']]]]]],
            [
                'candidates' => [['finishReason' => 'STOP']],
                'usageMetadata' => [
                    'promptTokenCount' => 9,
                    'candidatesTokenCount' => 4,
                    'totalTokenCount' => 13,
                ],
            ],
        ];
        $streamBody = implode("\n\n", array_map(fn (array $chunk): string => 'data: '.json_encode($chunk), $chunks))."\n\n";

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response($streamBody, 200, [
                'Content-Type' => 'text/event-stream',
            ]),
        ]);

        $receivedChunks = [];
        $result = app(GeminiProvider::class)->stream('Say hello.', function (string $text) use (&$receivedChunks): void {
            $receivedChunks[] = $text;
        });

        $this->assertSame('Hello from Gemini.', $result['text']);
        $this->assertTrue($result['completed']);
        $this->assertSame(13, $result['total_tokens']);
        $this->assertSame(['Hello from Gemini.'], $receivedChunks);
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), ':streamGenerateContent?alt=sse')
            && $request->hasHeader('x-goog-api-key', 'test-key')
        );
    }

    public function test_it_preserves_a_bounded_gemini_error_message_for_generation_400_responses(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => [],
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Invalid function response name.'],
            ], 400),
        ]);

        $result = app(GeminiProvider::class)->generateContents(
            [['role' => 'user', 'parts' => [['text' => 'test']]]],
            ['pinnedModel' => 'gemini-2.5-flash-lite']
        );

        $this->assertSame('invalid_request', $result['error']);
        $this->assertSame('Invalid function response name.', $result['provider_message']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), ':generateContent'));
    }

    public function test_it_does_not_estimate_usage_or_retry_after_emitting_incomplete_stream_text(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash-lite',
            'services.gemini.fallback_models' => ['gemini-3.5-flash-lite'],
        ]);
        $payload = json_encode([
            'candidates' => [[
                'content' => ['parts' => [['text' => 'Partial output.']]],
                'finishReason' => 'MAX_TOKENS',
            ]],
        ]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response("data: {$payload}\n\n", 200)]);

        $result = app(GeminiProvider::class)->stream('Say hello.', static function (string $text): void {});

        $this->assertSame('Partial output.', $result['text']);
        $this->assertSame('MAX_TOKENS', $result['finish_reason']);
        $this->assertFalse($result['completed']);
        $this->assertFalse($result['usage_available']);
        $this->assertNull($result['prompt_tokens']);
        $this->assertSame('usage_unavailable', $result['error']);
        $this->assertCount(1, Http::recorded());
    }
}