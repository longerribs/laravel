<?php

namespace Tests\Feature;

use App\Services\AI\GeminiProvider;
use App\Services\AI\ModelRouter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiFailoverTest extends TestCase
{
    private const QUESTION = 'Which subscribers expire in the next 3 days?';

    public function test_model_failover_sends_the_same_question_to_primary_then_gemini_fallback(): void
    {
        Config::set('services.gemini.api_key', 'test-key');
        Config::set('services.gemini.model', 'gemini-primary-test');
        Config::set('services.gemini.fallback_models', ['gemini-fallback-test']);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/gemini-primary-test:')) {
                return Http::response(['error' => ['message' => 'Model retired']], 404);
            }

            return Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Gemini fallback answer.']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 4,
                    'totalTokenCount' => 14,
                ],
                'modelVersion' => 'gemini-fallback-test',
            ], 200);
        });

        $result = app(GeminiProvider::class)->generateContents([
            ['role' => 'user', 'parts' => [['text' => self::QUESTION]]],
        ]);

        $this->assertSame('gemini-fallback-test', $result['model']);
        $this->assertSame('Gemini fallback answer.', $result['text']);
        $this->assertTrue($result['completed']);
        $this->assertNull($result['error']);

        $requests = Http::recorded();
        $this->assertCount(2, $requests);
        $this->assertStringContainsString('/gemini-primary-test:', $requests[0][0]->url());
        $this->assertStringContainsString('/gemini-fallback-test:', $requests[1][0]->url());

        foreach ($requests as [$request]) {
            $this->assertStringContainsString(self::QUESTION, (string) $request->body());
        }
    }

    public function test_provider_failover_uses_nvidia_when_both_gemini_models_fail(): void
    {
        $this->configureFailoverProviders();

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'nvidia.test')) {
                return Http::response([
                    'model' => 'nvidia/test-model',
                    'choices' => [[
                        'message' => ['content' => 'NVIDIA provider answer.'],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => [
                        'prompt_tokens' => 12,
                        'completion_tokens' => 4,
                        'total_tokens' => 16,
                    ],
                ], 200);
            }

            return Http::response(['error' => ['message' => 'Gemini unavailable']], 503);
        });

        $result = app(ModelRouter::class)->generateContents([
            ['role' => 'user', 'parts' => [['text' => self::QUESTION]]],
        ]);

        $this->assertSame('NVIDIA provider answer.', $result['text']);
        $this->assertSame('nvidia/test-model', $result['model']);
        $this->assertTrue($result['completed']);
        $this->assertNull($result['error']);

        $requests = Http::recorded();
        $this->assertCount(3, $requests);
        $this->assertStringContainsString('/gemini-primary-test:', $requests[0][0]->url());
        $this->assertStringContainsString('/gemini-fallback-test:', $requests[1][0]->url());
        $this->assertStringContainsString('nvidia.test', $requests[2][0]->url());

        foreach ($requests as [$request]) {
            $this->assertStringContainsString(self::QUESTION, (string) $request->body());
        }
    }

    public function test_one_question_reaches_primary_model_fallback_model_and_fallback_provider_unchanged(): void
    {
        $this->configureFailoverProviders();

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'nvidia.test')) {
                return Http::response([
                    'model' => 'nvidia/test-model',
                    'choices' => [[
                        'message' => ['content' => 'NVIDIA.'],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
                ], 200);
            }

            return Http::response(['error' => ['message' => 'Gemini unavailable']], 503);
        });

        app(ModelRouter::class)->generateContents([
            ['role' => 'user', 'parts' => [['text' => self::QUESTION]]],
        ]);

        $targets = Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->all();

        $this->assertCount(3, $targets);
        $this->assertStringContainsString('/gemini-primary-test:', $targets[0]);
        $this->assertStringContainsString('/gemini-fallback-test:', $targets[1]);
        $this->assertStringContainsString('nvidia.test', $targets[2]);

        foreach (Http::recorded() as [$request]) {
            $this->assertStringContainsString(self::QUESTION, (string) $request->body());
        }
    }

    private function configureFailoverProviders(): void
    {
        Config::set('ai.routing.primary_provider', 'gemini');
        Config::set('ai.routing.fallback_provider', 'nvidia');

        Config::set('services.gemini.api_key', 'test-key');
        Config::set('services.gemini.model', 'gemini-primary-test');
        Config::set('services.gemini.fallback_models', ['gemini-fallback-test']);

        Config::set('services.nvidia.api_key', 'test-key');
        Config::set('services.nvidia.base_url', 'https://nvidia.test/v1');
        Config::set('services.nvidia.model', 'nvidia/test-model');
    }

}
