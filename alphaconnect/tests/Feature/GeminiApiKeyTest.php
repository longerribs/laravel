<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiApiKeyTest extends TestCase
{
    public function test_gemini_api_key_can_answer_a_question(): void
    {
        $apiKey = env('GEMINI_API_KEY');
        $model = env('GEMINI_MODEL', 'gemini-2.5-flash-lite');

        $this->assertNotEmpty($apiKey, 'GEMINI_API_KEY is missing.');

        $response = Http::withOptions([
            'verify' => false,
        ])->withHeaders([
            'x-goog-api-key' => $apiKey,
        ])->timeout(30)->post(
            'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent',
            [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => 'What is 2 + 2? Reply with only the number.'],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'maxOutputTokens' => 128,
                ],
            ]
        );

        $this->assertTrue($response->successful(), 'Gemini API request failed: ' . $response->body());

        $answer = data_get($response->json(), 'candidates.0.content.parts.0.text');

        $this->assertNotEmpty($answer, 'Gemini returned no text content.');

        fwrite(STDOUT, "\nGemini API response: {$answer}\n");
    }
}
