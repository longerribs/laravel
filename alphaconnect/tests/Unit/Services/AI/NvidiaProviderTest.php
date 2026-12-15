<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\NvidiaProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NvidiaProviderTest extends TestCase
{
    public function test_it_returns_local_fallback_when_api_key_is_missing(): void
    {
        Config::set('services.nvidia.api_key', '');

        $provider = new NvidiaProvider();
        $result = $provider->generateWithUsage('Hello Elara');

        $this->assertSame('local-fallback', $result['model']);
        $this->assertSame('provider_unconfigured', $result['error']);
        $this->assertFalse($result['completed']);
        $this->assertNotEmpty($result['text']);
    }

    public function test_it_normalizes_non_streaming_tool_calls_and_usage(): void
    {
        Config::set('services.nvidia.api_key', 'test-nvidia-key');
        Config::set('services.nvidia.base_url', 'https://integrate.api.nvidia.com/v1');
        Config::set('services.nvidia.model', 'nvidia/nemotron-3.5-lightning-30b-a3b');

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response([
                'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b',
                'choices' => [[
                    'index' => 0,
                    'finish_reason' => 'tool_calls',
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_123',
                            'type' => 'function',
                            'function' => [
                                'name' => 'revenue_report',
                                'arguments' => '{"window":"7d"}',
                            ],
                        ]],
                    ],
                ]],
                'usage' => [
                    'prompt_tokens' => 120,
                    'completion_tokens' => 25,
                    'total_tokens' => 145,
                ],
            ], 200),
        ]);

        $provider = new NvidiaProvider();
        $result = $provider->generateContents([[
            'role' => 'user',
            'parts' => [['text' => 'Show revenue for 7d']],
        ]], [
            'tools' => [[
                'functionDeclarations' => [[
                    'name' => 'revenue_report',
                    'description' => 'Get revenue report',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['window' => ['type' => 'string']],
                    ],
                ]],
            ]],
        ]);

        $this->assertTrue($result['completed']);
        $this->assertTrue($result['usage_available']);
        $this->assertSame(120, $result['prompt_tokens']);
        $this->assertSame(25, $result['completion_tokens']);
        $this->assertSame(145, $result['total_tokens']);
        $this->assertCount(1, $result['function_calls']);
        $this->assertSame('call_123', $result['function_calls'][0]['id']);
        $this->assertSame('revenue_report', $result['function_calls'][0]['name']);
        $this->assertSame(['window' => '7d'], $result['function_calls'][0]['args']);
    }

    public function test_it_maps_429_to_rate_limited(): void
    {
        Config::set('services.nvidia.api_key', 'test-nvidia-key');

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response(['error' => 'rate limit'], 429),
        ]);

        $provider = new NvidiaProvider();
        $result = $provider->generateContents([[
            'role' => 'user',
            'parts' => [['text' => 'Hi']],
        ]]);

        $this->assertFalse($result['completed']);
        $this->assertSame('rate_limited', $result['error']);
    }

    public function test_it_streams_sse_text_and_usage(): void
    {
        Config::set('services.nvidia.api_key', 'test-nvidia-key');

        $sse = implode("\n\n", [
            'data: '.json_encode(['choices' => [['delta' => ['content' => 'Hello '], 'finish_reason' => null]]]),
            'data: '.json_encode(['choices' => [['delta' => ['content' => 'world'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12]]),
            'data: [DONE]',
        ])."\n\n";

        Http::fake([
            'https://integrate.api.nvidia.com/v1/chat/completions' => Http::response($sse, 200, ['Content-Type' => 'text/event-stream']),
        ]);

        $chunks = [];
        $provider = new NvidiaProvider();
        $result = $provider->stream('Say hello', function (string $chunk) use (&$chunks): void {
            $chunks[] = $chunk;
        });

        $this->assertSame(['Hello ', 'world'], $chunks);
        $this->assertSame('Hello world', $result['text']);
        $this->assertTrue($result['completed']);
        $this->assertTrue($result['usage_available']);
        $this->assertSame(12, $result['total_tokens']);
    }
}
