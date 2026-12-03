<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\GeminiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private function addTenantMembership(User $user, ?Tenant $tenant = null): Tenant
    {
        $tenant ??= Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'AI Test ISP',
            'slug' => 'ai-test-'.Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);
        session(['active_tenant_id' => $tenant->id]);

        return $tenant;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->method('generate')->willReturn('This is a test AI response from ELARA.');
        $mockGemini->method('generateWithUsage')->willReturn([
            'text' => 'This is a test AI response from ELARA.',
            'prompt_tokens' => 80,
            'completion_tokens' => 12,
            'total_tokens' => 92,
            'model' => 'gemini-2.5-flash-lite',
            'completed' => true,
            'usage_available' => true,
            'finish_reason' => 'STOP',
            'error' => null,
        ]);
        $mockGemini->method('stream')->willReturnCallback(function (string $prompt, callable $onChunk, ?callable $onModel = null): array {
            $onChunk('Streamed ');
            $onChunk('test answer.');
            if ($onModel !== null) {
                $onModel('gemini-3.5-flash-lite');
            }

            return [
                'text' => 'Streamed test answer.',
                'prompt_tokens' => 80,
                'completion_tokens' => 12,
                'total_tokens' => 92,
                'model' => 'gemini-3.5-flash-lite',
                'completed' => true,
                'usage_available' => true,
                'finish_reason' => 'STOP',
                'error' => null,
            ];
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

    public function test_unauthenticated_stream_request_returns_json_instead_of_login_html(): void
    {
        $response = $this->post('/api/ai/chat/stream', [
            'message' => 'Hello',
        ], [
            'Accept' => 'application/json, text/event-stream',
        ]);

        $response->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_authenticated_web_user_can_chat_and_persist_messages(): void
    {
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);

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
            'tenant_id' => $tenant->id,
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
        $assistantMessage = AiMessage::where('conversation_id', $response->json('conversation_id'))
            ->where('role', 'assistant')
            ->firstOrFail();
        $this->assertSame('gemini-2.5-flash-lite', $assistantMessage->metadata['model']);
        $this->assertDatabaseHas('ai_conversations', [
            'id' => $response->json('conversation_id'),
            'model' => 'gemini-2.5-flash-lite',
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
        $tenant = $this->addTenantMembership($user);
        $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'How can I check account 0712345678 for alex@example.com?',
        ])->assertOk();

        $question = \DB::table('ai_frequent_questions')->first();

        $this->assertNotNull($question);
        $this->assertSame((string) $tenant->id, $question->tenant_scope);
        $this->assertStringNotContainsString('0712345678', $question->question);
        $this->assertStringNotContainsString('alex@example.com', $question->question);
        $this->assertStringContainsString('[phone]', $question->question);
        $this->assertStringContainsString('[email]', $question->question);
    }

    public function test_authenticated_user_receives_streamed_chat_tokens(): void
    {
        $user = User::factory()->create();
        $this->addTenantMembership($user);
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
        $assistantMessage = AiMessage::where('role', 'assistant')->firstOrFail();
        $this->assertSame('gemini-3.5-flash-lite', $assistantMessage->metadata['model']);
        $this->assertSame(80, $assistantMessage->metadata['prompt_tokens']);
        $this->assertSame(12, $assistantMessage->metadata['completion_tokens']);
        $this->assertSame(92, $assistantMessage->metadata['total_tokens']);
        $this->assertDatabaseHas('ai_conversations', [
            'id' => $assistantMessage->conversation_id,
            'model' => 'gemini-3.5-flash-lite',
        ]);
        $this->assertDatabaseHas('ai_usage_reservations', [
            'tenant_id' => $assistantMessage->conversation->tenant_id,
            'status' => 'completed',
        ]);
    }

    public function test_incomplete_stream_releases_reservation_and_does_not_persist_partial_assistant(): void
    {
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);
        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->method('stream')->willReturnCallback(function (string $prompt, callable $onChunk, ?callable $onModel = null): array {
            $onChunk('Partial answer');
            $onModel?->__invoke('gemini-3.5-flash-lite');

            return [
                'text' => 'Partial answer',
                'prompt_tokens' => null,
                'completion_tokens' => null,
                'total_tokens' => null,
                'model' => 'gemini-3.5-flash-lite',
                'completed' => false,
                'usage_available' => false,
                'finish_reason' => 'MAX_TOKENS',
                'error' => 'generation_incomplete',
            ];
        });
        $this->app->instance(GeminiProvider::class, $mockGemini);

        $response = $this->actingAs($user, 'web')->post('/api/ai/chat/stream', [
            'message' => 'Give me a partial answer.',
        ], ['Accept' => 'text/event-stream']);
        $streamed = '';
        ob_start(static function (string $chunk) use (&$streamed): string {
            $streamed .= $chunk;

            return '';
        }, 1);
        $response->baseResponse->sendContent();
        ob_end_clean();

        $this->assertStringContainsString('event: token', $streamed);
        $this->assertStringContainsString('event: error', $streamed);
        $this->assertStringNotContainsString('event: done', $streamed);
        $this->assertDatabaseMissing('ai_messages', ['role' => 'assistant']);
        $this->assertDatabaseHas('ai_usage_reservations', [
            'tenant_id' => $tenant->id,
            'status' => 'released',
        ]);
    }

    public function test_failed_assistant_persistence_rolls_back_finalized_credit(): void
    {
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);
        AiMessage::creating(function (AiMessage $message): void {
            if ($message->role === 'assistant') {
                throw new \RuntimeException('Simulated assistant message persistence failure.');
            }
        });

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'This response cannot be persisted.',
        ]);

        $response->assertServerError();
        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'free_credits_used' => 0,
        ]);
        $this->assertDatabaseHas('ai_usage_reservations', [
            'tenant_id' => $tenant->id,
            'status' => 'released',
        ]);
        $this->assertDatabaseMissing('ai_usage_reservations', [
            'tenant_id' => $tenant->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseMissing('ai_messages', [
            'role' => 'assistant',
            'content' => 'This is a test AI response from ELARA.',
        ]);
    }

    public function test_suggestions_use_tenant_popular_questions_as_fallback(): void
    {
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);
        app(\App\Services\AI\FrequentQuestionService::class)->record(
            $tenant->id,
            'How do I troubleshoot a router connection?'
        );

        $response = $this->actingAs($user, 'web')->getJson('/api/ai/suggestions');

        $response->assertOk()
            ->assertJsonPath('suggestions.0', 'How do I troubleshoot a router connection?');

        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 1,
        ]);
    }

    public function test_cached_suggestions_do_not_consume_additional_tenant_credits(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);
        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->expects($this->once())->method('generateWithUsage')->willReturn([
            'text' => '["How do I check router status?","How can I review invoices?"]',
            'prompt_tokens' => 40,
            'completion_tokens' => 20,
            'total_tokens' => 60,
            'model' => 'gemini-2.5-flash-lite',
            'completed' => true,
            'usage_available' => true,
            'finish_reason' => 'STOP',
            'error' => null,
        ]);
        $this->app->instance(GeminiProvider::class, $mockGemini);

        $first = $this->actingAs($user, 'web')->getJson('/api/ai/suggestions?context=invoice-cache-test');
        $first->assertOk()->assertJsonPath('cached', false);

        $second = $this->getJson('/api/ai/suggestions?context=invoice-cache-test');
        $second->assertOk()->assertJsonPath('cached', true);

        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 1,
        ]);
        $this->assertDatabaseHas('ai_usage_reservations', [
            'tenant_id' => $tenant->id,
            'status' => 'completed',
        ]);
    }

    public function test_authenticated_sanctum_token_user_can_chat(): void
    {
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/ai/chat', [
                'message' => 'Testing sanctum token authentication.',
            ]);

        $response->assertOk();
        $response->assertJsonPath('role', 'assistant');
        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'free_credits_used' => 1,
        ]);
    }

    public function test_user_cannot_access_another_users_conversation(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $tenant = $this->addTenantMembership($userA);
        $this->addTenantMembership($userB, $tenant);

        $conversation = AiConversation::create([
            'tenant_id' => $tenant->id,
            'user_id' => $userA->id,
            'title' => 'Secret conversation',
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ]);

        $response = $this->actingAs($userB, 'web')->getJson('/api/ai/conversations/'.$conversation->id);
        $response->assertNotFound();

        $deleteResponse = $this->actingAs($userB, 'web')->deleteJson('/api/ai/conversations/'.$conversation->id);
        $deleteResponse->assertNotFound();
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

    public function test_chat_and_stream_reject_requests_without_an_active_tenant(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $this->postJson('/api/ai/chat', ['message' => 'No tenant chat?'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'An active tenant is required to use ELARA chat. Select an active workspace and try again.');
        $this->postJson('/api/ai/chat/stream', ['message' => 'No tenant stream?'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'An active tenant is required to use ELARA chat. Select an active workspace and try again.');
        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertDatabaseCount('ai_conversations', 0);
    }

    public function test_conversation_access_and_chat_reuse_are_scoped_to_active_tenant(): void
    {
        $user = User::factory()->create();
        $tenantA = $this->addTenantMembership($user);
        $conversationA = AiConversation::create([
            'tenant_id' => $tenantA->id,
            'user_id' => $user->id,
            'title' => 'Tenant A chat',
        ]);
        $tenantB = $this->addTenantMembership($user);
        $conversationB = AiConversation::create([
            'tenant_id' => $tenantB->id,
            'user_id' => $user->id,
            'title' => 'Tenant B chat',
        ]);
        $this->actingAs($user, 'web');

        $this->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $conversationB->id);
        $this->getJson('/api/ai/conversations/'.$conversationA->id)->assertNotFound();
        $this->deleteJson('/api/ai/conversations/'.$conversationA->id)->assertNotFound();

        $this->postJson('/api/ai/chat', [
            'message' => 'Do not reuse the other tenant conversation.',
            'conversation_id' => $conversationA->id,
        ])->assertNotFound();

        $this->assertDatabaseCount('ai_messages', 0);
        $this->assertDatabaseHas('ai_conversations', ['id' => $conversationA->id]);
    }

    public function test_named_rate_limits_cover_chat_stream_and_suggestions(): void
    {
        config([
            'ai.rate_limits.chat_per_minute' => 1,
            'ai.rate_limits.chat_tenant_per_minute' => 100,
            'ai.rate_limits.suggestions_per_minute' => 1,
            'ai.rate_limits.suggestions_tenant_per_minute' => 100,
        ]);
        $user = User::factory()->create();
        $this->addTenantMembership($user);
        $this->actingAs($user, 'web');

        $this->postJson('/api/ai/chat', ['message' => 'First shared chat attempt.'])->assertOk();
        $this->postJson('/api/ai/chat/stream', ['message' => 'Second shared chat attempt.'])->assertStatus(429);
        $this->assertDatabaseCount('ai_messages', 2);

        $this->getJson('/api/ai/suggestions')->assertOk();
        $this->getJson('/api/ai/suggestions')->assertStatus(429);
    }

    public function test_chat_rate_limit_enforces_tenant_wide_ceiling_across_members(): void
    {
        config([
            'ai.rate_limits.chat_per_minute' => 100,
            'ai.rate_limits.chat_tenant_per_minute' => 1,
        ]);
        $firstUser = User::factory()->create();
        $tenant = $this->addTenantMembership($firstUser);
        $secondUser = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $secondUser->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($firstUser, 'web')->postJson('/api/ai/chat', [
            'message' => 'First tenant-wide request.',
        ])->assertOk();

        $this->actingAs($secondUser, 'web')->postJson('/api/ai/chat', [
            'message' => 'Second tenant-wide request.',
        ])->assertStatus(429);

        $this->assertDatabaseCount('ai_messages', 2);
    }

    public function test_ai_message_cleanup_only_deletes_messages_past_retention(): void
    {
        config(['ai.message_retention_days' => 90]);
        $user = User::factory()->create();
        $tenant = $this->addTenantMembership($user);
        $conversation = AiConversation::create([
            'tenant_id' => $tenant->id,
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
