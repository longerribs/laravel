<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\GeminiProvider;
use App\Services\AI\ModelRouter;
use App\Services\AI\NvidiaProvider;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class ModelRouterTest extends TestCase
{
    public function test_it_fails_over_to_fallback_provider_on_non_streaming_error(): void
    {
        Config::set('ai.routing.primary_provider', 'gemini');
        Config::set('ai.routing.fallback_provider', 'nvidia');

        $gemini = $this->createMock(GeminiProvider::class);
        $gemini->expects($this->once())
            ->method('generateContents')
            ->willReturn([
                'text' => '',
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'model' => 'gemini-2.5-flash-lite',
                'completed' => false,
                'usage_available' => false,
                'finish_reason' => null,
                'error' => 'provider_unavailable',
                'provider_message' => null,
                'function_calls' => [],
                'raw_parts' => [],
            ]);

        $nvidia = $this->createMock(NvidiaProvider::class);
        $nvidia->expects($this->once())
            ->method('generateContents')
            ->willReturn([
                'text' => 'Handled by NVIDIA',
                'prompt_tokens' => 15,
                'completion_tokens' => 5,
                'total_tokens' => 20,
                'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b',
                'completed' => true,
                'usage_available' => true,
                'finish_reason' => 'stop',
                'error' => null,
                'provider_message' => null,
                'function_calls' => [],
                'raw_parts' => [],
            ]);

        $router = new ModelRouter($gemini, $nvidia);
        $result = $router->generateContents([['role' => 'user', 'parts' => [['text' => 'Hi']]]]);

        $this->assertTrue($result['completed']);
        $this->assertSame('Handled by NVIDIA', $result['text']);
        $this->assertSame('nvidia/nemotron-3.5-lightning-30b-a3b', $result['model']);
    }

    public function test_it_does_not_fail_over_mid_stream_after_first_chunk_is_emitted(): void
    {
        Config::set('ai.routing.primary_provider', 'gemini');
        Config::set('ai.routing.fallback_provider', 'nvidia');

        $gemini = $this->createMock(GeminiProvider::class);
        $gemini->expects($this->once())
            ->method('streamContents')
            ->willReturnCallback(function (array $contents, callable $onChunk): array {
                $onChunk('Partial ');

                return [
                    'text' => 'Partial ',
                    'prompt_tokens' => 10,
                    'completion_tokens' => 2,
                    'total_tokens' => 12,
                    'model' => 'gemini-2.5-flash-lite',
                    'completed' => false,
                    'usage_available' => false,
                    'finish_reason' => null,
                    'error' => 'provider_unavailable',
                    'provider_message' => null,
                    'function_calls' => [],
                    'raw_parts' => [],
                ];
            });

        $nvidia = $this->createMock(NvidiaProvider::class);
        $nvidia->expects($this->never())->method('streamContents');

        $chunks = [];
        $router = new ModelRouter($gemini, $nvidia);
        $result = $router->streamContents(
            [['role' => 'user', 'parts' => [['text' => 'Hi']]]],
            function (string $chunk) use (&$chunks): void {
                $chunks[] = $chunk;
            }
        );

        $this->assertSame(['Partial '], $chunks);
        $this->assertFalse($result['completed']);
        $this->assertSame('provider_unavailable', $result['error']);
    }
}
