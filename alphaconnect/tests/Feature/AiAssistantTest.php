<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\User;
use App\Services\AI\GeminiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->method('generate')->willReturn('This is a test AI response from ELARA.');
        $mockGemini->method('stream')->willReturnCallback(function (string $prompt, callable $onChunk): string {
            $onChunk('Streamed ');
            $onChunk('test answer.');

            return 'Streamed test answer.';
        });
        $this->app->instance(GeminiProvider::class, $mockGemini);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/ai/chat', [
            'message' => 'Hello',
        ]);

        $response->assertStatus(401);
    }

    public function test_authenticated_web_user_can_chat_and_persist_messages(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'How does the dashboard work?',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'conversation_id',
            'message',
            'role',
            'created_at',
        ]);

        $this->assertDatabaseHas('ai_conversations', [
            'id' => $response->json('conversation_id'),
            'user_id' => $user->id,
        ]);

        $this->assertDatabaseHas('ai_messages', [
            'conversation_id' => $response->json('conversation_id'),
            'role' => 'user',
            'content' => 'How does the dashboard work?',
        ]);

        $this->assertDatabaseHas('ai_messages', [
            'conversation_id' => $response->json('conversation_id'),
            'role' => 'assistant',
            'content' => 'This is a test AI response from ELARA.',
        ]);

        $this->assertDatabaseHas('ai_frequent_questions', [
            'tenant_scope' => (string) ($user->tenant_id ?? 'global'),
            'question' => 'How does the dashboard work?',
            'ask_count' => 1,
        ]);
    }

    public function test_frequent_questions_redact_contact_details_before_storage(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'How can I check account 0712345678 for alex@example.com?',
        ])->assertOk();

        $question = \DB::table('ai_frequent_questions')->first();

        $this->assertNotNull($question);
        $this->assertStringNotContainsString('0712345678', $question->question);
        $this->assertStringNotContainsString('alex@example.com', $question->question);
        $this->assertStringContainsString('[phone]', $question->question);
        $this->assertStringContainsString('[email]', $question->question);
    }

    public function test_authenticated_user_receives_streamed_chat_tokens(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user, 'web')->post('/api/ai/chat/stream', [
            'message' => 'How does the dashboard work?',
        ], [
            'Accept' => 'text/event-stream',
        ]);

        $response->assertOk();
        $this->assertSame('text/event-stream; charset=UTF-8', $response->headers->get('Content-Type'));

        $streamed = '';
        ob_start(static function (string $chunk) use (&$streamed): string {
            $streamed .= $chunk;

            return '';
        }, 1);
        $response->baseResponse->sendContent();
        ob_end_clean();

        $this->assertStringContainsString('event: start', $streamed);
        $this->assertStringContainsString('event: token', $streamed);
        $this->assertStringContainsString('"text":"Streamed "', $streamed);
        $this->assertStringContainsString('"text":"test answer."', $streamed);
        $this->assertStringContainsString('event: done', $streamed);
        $this->assertDatabaseHas('ai_messages', [
            'role' => 'assistant',
            'content' => 'Streamed test answer.',
        ]);
    }

    public function test_suggestions_use_tenant_popular_questions_as_fallback(): void
    {
        $user = User::factory()->create();
        app(\App\Services\AI\FrequentQuestionService::class)->record(
            $user->tenant_id,
            'How do I troubleshoot a router connection?'
        );

        $response = $this->actingAs($user, 'web')->getJson('/api/ai/suggestions');

        $response->assertOk()
            ->assertJsonPath('suggestions.0', 'How do I troubleshoot a router connection?');
    }

    public function test_authenticated_sanctum_token_user_can_chat(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/ai/chat', [
                'message' => 'Testing sanctum token authentication.',
            ]);

        $response->assertOk();
        $response->assertJsonPath('role', 'assistant');
    }

    public function test_user_cannot_access_another_users_conversation(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $conversation = AiConversation::create([
            'tenant_id' => $userA->tenant_id,
            'user_id' => $userA->id,
            'title' => 'Secret conversation',
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ]);

        $response = $this->actingAs($userB, 'web')->getJson('/api/ai/conversations/'.$conversation->id);
        $response->assertStatus(403);

        $deleteResponse = $this->actingAs($userB, 'web')->deleteJson('/api/ai/conversations/'.$conversation->id);
        $deleteResponse->assertStatus(403);
    }

    public function test_chat_validates_message_input(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => '',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['message']);
    }

    public function test_user_is_limited_to_the_configured_monthly_message_quota(): void
    {
        config(['ai.monthly_message_limit' => 2]);
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $this->postJson('/api/ai/chat', ['message' => 'First distinct question?'])->assertOk();
        $this->postJson('/api/ai/chat', ['message' => 'Second distinct question?'])->assertOk();

        $this->postJson('/api/ai/chat', ['message' => 'Third distinct question?'])
            ->assertStatus(429)
            ->assertJsonPath('limit', 2);

        $this->assertDatabaseCount('ai_messages', 4);
    }

    public function test_monthly_message_quota_applies_to_streamed_chat_too(): void
    {
        config(['ai.monthly_message_limit' => 1]);
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'First distinct question?',
        ])->assertOk();

        $this->postJson('/api/ai/chat/stream', [
            'message' => 'Second distinct question?',
        ])->assertStatus(429)->assertJsonPath('limit', 1);

        $this->assertDatabaseCount('ai_messages', 2);
    }

    public function test_existing_messages_this_month_count_toward_the_new_quota(): void
    {
        config(['ai.monthly_message_limit' => 2]);
        $user = User::factory()->create();
        $conversation = AiConversation::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'title' => 'Existing chat',
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ]);

        foreach (['Existing question one?', 'Existing question two?'] as $message) {
            $conversation->messages()->create([
                'role' => 'user',
                'content' => $message,
                'created_at' => now()->startOfMonth()->addDays(1),
            ]);
        }

        $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'This should be blocked.',
            'conversation_id' => $conversation->id,
        ])->assertStatus(429);

        $this->assertDatabaseCount('ai_messages', 2);
        $this->assertDatabaseHas('ai_monthly_usage', [
            'user_id' => $user->id,
            'month_key' => now()->format('Y-m'),
            'message_count' => 2,
        ]);
    }

    public function test_ai_message_cleanup_only_deletes_messages_past_retention(): void
    {
        config(['ai.message_retention_days' => 90]);
        $user = User::factory()->create();
        $conversation = AiConversation::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'title' => 'Retention test',
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ]);

        $oldMessage = $conversation->messages()->create([
            'role' => 'user',
            'content' => 'Old question',
            'created_at' => now()->subDays(91),
        ]);
        $recentMessage = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Recent answer',
            'created_at' => now()->subDays(10),
        ]);

        $this->artisan('ai:prune-messages', ['--dry-run' => true])->assertExitCode(0);
        $this->assertDatabaseHas('ai_messages', ['id' => $oldMessage->id]);

        $this->artisan('ai:prune-messages')->assertExitCode(0);
        $this->assertDatabaseMissing('ai_messages', ['id' => $oldMessage->id]);
        $this->assertDatabaseHas('ai_messages', ['id' => $recentMessage->id]);
        $this->assertDatabaseHas('ai_conversations', ['id' => $conversation->id]);
    }
}
