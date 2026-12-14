<?php

namespace Tests\Feature;

use App\Models\AiToolAction;
use App\Models\AiToolCall;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\InsightsTarget;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ElaraToolCallingTest extends TestCase
{
    use RefreshDatabase;

    private function createAuthenticatedTenantUser(string $role = 'owner'): array
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Tool Test ISP',
            'slug' => 'tool-test-'.Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
            'ai_free_tier_credits' => 5,
            'ai_metered_billing_enabled' => true,
        ]);
        TenantLicense::create([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'current_period_starts_at' => now()->subDays(5),
            'current_period_ends_at' => now()->addDays(25),
        ]);
        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => 'active',
        ]);

        return [$tenant, $user];
    }

    public static function unsupportedQuestionPrompts(): array
    {
        return [
            'router performance' => [
                'How are my routers performing this month?',
                'router_performance',
                ['period' => 'monthly'],
                'succeeded',
                'Router performance was checked.',
            ],
            'customer analytics' => [
                'Show me monthly hotspot customer growth.',
                'customer_analytics',
                ['metric' => 'growth', 'service' => 'hotspot', 'period' => 'monthly'],
                'succeeded',
                'Monthly hotspot customer growth was checked.',
            ],
            'insights targets' => [
                'What are my targets for October 2026?',
                'insights_targets',
                ['year' => 2026, 'month' => 10, 'include_trailing_averages' => false],
                'succeeded',
                'October targets were checked.',
            ],
            'list pppoe services' => [
                'List my active PPPoE accounts.',
                'list_pppoe_services',
                ['status' => 'active', 'per_page' => 10, 'page' => 1],
                'succeeded',
                'Active PPPoE accounts were listed.',
            ],
            'find pppoe service' => [
                'Look up PPPoE account alice01.',
                'find_pppoe_service',
                ['username' => 'alice01'],
                'not_found',
                'The PPPoE account lookup completed.',
            ],
            'list pppoe sessions' => [
                'Show me currently active PPPoE sessions.',
                'list_pppoe_sessions',
                ['per_page' => 10, 'page' => 1],
                'succeeded',
                'Active PPPoE sessions were checked.',
            ],
            'pppoe usage' => [
                'How much data has PPPoE user alice01 used in the last 30 days?',
                'pppoe_usage',
                ['username' => 'alice01', 'days' => 30],
                'not_found',
                'The PPPoE usage lookup completed.',
            ],
            'hotspot sessions without a site' => [
                'Show active hotspot sessions.',
                'list_hotspot_sessions',
                ['limit' => 25],
                'succeeded',
                'Hotspot sessions were checked.',
            ],
            'sms quote' => [
                'How many SMS units would it take to send Hello customer to 10 customers?',
                'sms_quote',
                ['message' => 'Hello customer', 'recipient_count' => 10],
                'succeeded',
                'The SMS quote was calculated in units.',
            ],
            'ai billing status' => [
                'Can I use the AI assistant this month, and what is my remaining budget?',
                'ai_billing_status',
                ['month' => '2026-10'],
                'succeeded',
                'AI billing status was checked.',
            ],
        ];
    }

    #[DataProvider('unsupportedQuestionPrompts')]
    public function test_supported_question_executes_its_tool_and_returns_a_completed_answer(
        string $question,
        string $toolName,
        array $arguments,
        string $expectedToolStatus,
        string $answer,
    ): void {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'all',
            'ai.tools.live_router_calls' => false,
        ]);

        [$tenant, $user] = $this->createAuthenticatedTenantUser();
        if ($toolName === 'insights_targets') {
            InsightsTarget::create([
                'tenant_id' => $tenant->id,
                'year' => 2026,
                'month' => 10,
                'target_revenue' => 250000,
                'target_subscribers' => 500,
            ]);
        }

        if ($toolName === 'list_hotspot_sessions') {
            config(['ai.tools.live_router_calls' => true]);
            $mock = \Mockery::mock(\App\Services\RouterOs\HotspotSessionService::class);
            $mock->shouldReceive('list')->andReturn([]);
            $this->app->instance(\App\Services\RouterOs\HotspotSessionService::class, $mock);
        }

        $planningResponse = [
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [[
                        'functionCall' => [
                            'name' => $toolName,
                            'args' => (object) $arguments,
                            'id' => 'question-'.$toolName,
                        ],
                    ]],
                ],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 30,
                'candidatesTokenCount' => 8,
                'totalTokenCount' => 38,
            ],
        ];
        $answerResponse = [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => $answer]]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 50,
                'candidatesTokenCount' => 10,
                'totalTokenCount' => 60,
            ],
        ];
        $requestCount = 0;
        Http::fake(function () use ($planningResponse, $answerResponse, &$requestCount) {
            $requestCount++;

            return Http::response($requestCount === 1 ? $planningResponse : $answerResponse, 200);
        });

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', ['message' => $question]);

        $response->assertOk()->assertJsonPath('message', $answer);
        $this->assertSame(2, $requestCount, "Expected one planning call and one final answer for: {$question}");
        $this->assertSame(1, AiToolCall::where('tenant_id', $tenant->id)->where('tool_name', $toolName)->count());
        $this->assertDatabaseHas('ai_tool_calls', [
            'tenant_id' => $tenant->id,
            'tool_name' => $toolName,
            'status' => $expectedToolStatus,
        ]);
        $recorded = Http::recorded()->map(fn (array $request) => $request[0])->values();
        $this->assertSame($question, $recorded[0]->data()['contents'][0]['parts'][0]['text']);
        $this->assertSame($toolName, $recorded[1]->data()['contents'][1]['parts'][0]['functionCall']['name']);
    }

    public function test_find_expiring_customers_prompt_returns_masked_hotspot_customer(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'a',
            'ai.tools.live_router_calls' => false,
        ]);

        [$tenant, $user] = $this->createAuthenticatedTenantUser();

        $router = Router::create([
            'tenant_id' => $tenant->id,
            'name' => 'Expiring Router',
            'ip_address' => '10.20.30.40',
            'api_port' => 8728,
            'status' => 'online',
        ]);
        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'router_id' => $router->id,
            'name' => 'Expiring Site',
            'site_code' => 'EXP-'.Str::upper(Str::random(4)),
            'slug' => 'expiring-'.Str::random(6),
        ]);
        $customer = Customer::forceCreate([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-EXP-001',
            'name' => 'Expiring Customer',
            'phone' => '+254712345678',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
        HotspotAccess::forceCreate([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $site->id,
            'router_id' => $router->id,
            'status' => 'active',
            'expires_at' => now()->addDay(),
        ]);

        $question = 'Which hotspot customers are expiring in the next 3 days?';
        $planningResponse = [
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [[
                        'functionCall' => [
                            'name' => 'find_expiring_customers',
                            'args' => (object) ['window_days' => 3],
                            'id' => 'call-expiring-customers',
                        ],
                    ]],
                ],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => ['promptTokenCount' => 30, 'candidatesTokenCount' => 8, 'totalTokenCount' => 38],
        ];
        $answerResponse = [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => 'One hotspot customer is expiring soon.']]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10, 'totalTokenCount' => 60],
        ];
        $requestCount = 0;
        Http::fake(function () use ($planningResponse, $answerResponse, &$requestCount) {
            $requestCount++;

            return Http::response($requestCount === 1 ? $planningResponse : $answerResponse, 200);
        });

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', ['message' => $question]);

        $response->assertOk()->assertJsonPath('message', 'One hotspot customer is expiring soon.');
        $this->assertSame(2, $requestCount);
        $this->assertDatabaseHas('ai_tool_calls', [
            'tenant_id' => $tenant->id,
            'tool_name' => 'find_expiring_customers',
            'status' => 'succeeded',
        ]);

        $toolCall = AiToolCall::where('tenant_id', $tenant->id)
            ->where('tool_name', 'find_expiring_customers')
            ->firstOrFail();
        $this->assertSame(1, $toolCall->result['data']['counts']['total']);
        $this->assertSame('***678', $toolCall->result['data']['rows'][0]['masked_phone']);
        $this->assertStringNotContainsString('+254712345678', json_encode($toolCall->result));
    }

    public function test_save_insights_targets_prompt_proposes_then_confirms_once(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'all',
            'ai.tools.live_router_calls' => false,
            'ai.tools.r4_enabled' => false,
        ]);

        [$tenant, $user] = $this->createAuthenticatedTenantUser();
        $target = InsightsTarget::create([
            'tenant_id' => $tenant->id,
            'year' => 2026,
            'month' => 12,
            'target_revenue' => 100000,
            'target_subscribers' => 100,
        ]);

        $question = 'Set our December 2026 targets to 150,000 KES revenue and 250 subscribers.';
        $planningResponse = [
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [[
                        'functionCall' => [
                            'name' => 'save_insights_targets',
                            'args' => (object) [
                                'year' => 2026,
                                'month' => 12,
                                'target_revenue' => 150000,
                                'target_subscribers' => 250,
                            ],
                            'id' => 'call-save-targets',
                        ],
                    ]],
                ],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => ['promptTokenCount' => 30, 'candidatesTokenCount' => 8, 'totalTokenCount' => 38],
        ];
        $answerResponse = [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => 'I proposed the December 2026 target update.']]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10, 'totalTokenCount' => 60],
        ];
        $requestCount = 0;
        Http::fake(function () use ($planningResponse, $answerResponse, &$requestCount) {
            $requestCount++;

            return Http::response($requestCount === 1 ? $planningResponse : $answerResponse, 200);
        });

        $this->actingAs($user, 'web')
            ->postJson('/api/ai/chat', ['message' => $question])
            ->assertOk()
            ->assertJsonPath('message', 'I proposed the December 2026 target update.');

        $this->assertSame(2, $requestCount);
        $actions = AiToolAction::where('tenant_id', $tenant->id)
            ->where('tool_name', 'save_insights_targets')
            ->get();
        $this->assertCount(1, $actions);

        $action = $actions->first();
        $this->assertSame(AiToolAction::STATUS_PROPOSED, $action->status);
        $this->assertSame(150000.0, (float) $action->preview['after']['target_revenue']);
        $this->assertSame(250, $action->preview['after']['target_subscribers']);

        $target->refresh();
        $this->assertSame(100000.0, (float) $target->target_revenue);
        $this->assertSame(100, (int) $target->target_subscribers);

        $this->actingAs($user, 'web')
            ->postJson("/api/ai/actions/{$action->id}/confirm")
            ->assertOk()
            ->assertJsonPath('status', AiToolAction::STATUS_EXECUTED);

        $target->refresh();
        $this->assertSame(150000.0, (float) $target->target_revenue);
        $this->assertSame(250, (int) $target->target_subscribers);

        $this->actingAs($user, 'web')
            ->postJson("/api/ai/actions/{$action->id}/confirm")
            ->assertStatus(409);
    }

    public function test_flag_off_keeps_legacy_path_with_no_tools_payload(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => false,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Legacy answer.']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 5,
                    'totalTokenCount' => 15,
                ],
            ], 200),
        ]);

        [, $user] = $this->createAuthenticatedTenantUser();

        $res = $this->actingAs($user, 'web')->postJson('/api/ai/chat', ['message' => 'Hello']);
        $res->assertOk()->assertJsonPath('message', 'Legacy answer.');

        Http::assertSent(fn ($request) => ! isset($request->data()['tools']));
        $this->assertSame(0, AiToolCall::count());
    }

    public function test_happy_path_executes_tool_echoes_thought_signature_and_bills_sum(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'b',
        ]);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [[
                            'functionCall' => ['name' => 'sms_balance', 'args' => new \stdClass(), 'id' => 'call-1'],
                            'thoughtSignature' => 'opaque-sig-xyz',
                        ]],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 50,
                    'candidatesTokenCount' => 10,
                    'thoughtsTokenCount' => 5,
                    'totalTokenCount' => 65,
                ],
            ], 200)
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [['text' => 'Your SMS balance is 0 available units.']],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 90,
                    'candidatesTokenCount' => 12,
                    'totalTokenCount' => 102,
                ],
            ], 200);

        [$tenant, $user] = $this->createAuthenticatedTenantUser();

        $res = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'What is my SMS balance?',
        ]);

        $res->assertOk();
        $this->assertStringContainsString('SMS balance is 0', $res->json('message'));

        $this->assertSame(1, AiToolCall::where('tenant_id', $tenant->id)->where('tool_name', 'sms_balance')->count());
        $audit = AiToolCall::first();
        $this->assertSame('succeeded', $audit->status);
        $this->assertNotNull($audit->message_id);

        // Verify second request echoed the thoughtSignature verbatim and functionResponse id
        Http::assertSentCount(2);
        $recorded = Http::recorded();
        $secondBody = $recorded[1][0]->data();
        $this->assertSame('opaque-sig-xyz', $secondBody['contents'][1]['parts'][0]['thoughtSignature']);
        $this->assertStringContainsString('"args":{}', $recorded[1][0]->body());
        $this->assertSame('call-1', $secondBody['contents'][2]['parts'][0]['functionResponse']['id']);
        $this->assertSame('user', $secondBody['contents'][2]['role']);
    }

    public function test_stream_happy_path_executes_sms_balance_and_completes_sse_response(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'b',
        ]);

        $finalResponse = [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => 'You have 24 SMS units available.']]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 80,
                'candidatesTokenCount' => 12,
                'totalTokenCount' => 92,
            ],
        ];
        $planningResponse = [
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [['functionCall' => ['name' => 'sms_balance', 'args' => new \stdClass(), 'id' => 'sms-1']]],
                ],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 50,
                'candidatesTokenCount' => 10,
                'totalTokenCount' => 60,
            ],
        ];

        Http::fake(function ($request) use ($planningResponse, $finalResponse) {
            if (count(Http::recorded()) === 0) {
                return Http::response($planningResponse, 200);
            }

            return Http::response($finalResponse, 200);
        });

        [, $user] = $this->createAuthenticatedTenantUser();
        $response = $this->actingAs($user, 'web')->post('/api/ai/chat/stream', [
            'message' => 'How many SMS units do I have?',
        ]);

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('event: start', $content);
        $this->assertStringContainsString('event: token', $content);
        $this->assertStringContainsString('You have 24 SMS units available.', $content);
        $this->assertStringContainsString('event: done', $content);
        $this->assertSame(1, AiToolCall::where('tool_name', 'sms_balance')->where('status', 'succeeded')->count());

        $requests = Http::recorded()->map(fn (array $recorded) => $recorded[0])->values();
        $this->assertCount(2, $requests);
        $this->assertStringContainsString(':generateContent', $requests[0]->url());
        $this->assertStringContainsString(':generateContent', $requests[1]->url());
        $this->assertSame('AUTO', $requests[1]->data()['toolConfig']['functionCallingConfig']['mode']);
        $this->assertSame(
            'sms_balance',
            $requests[1]->data()['contents'][1]['parts'][0]['functionCall']['name']
        );
        $this->assertSame(
            'sms-1',
            $requests[1]->data()['contents'][2]['parts'][0]['functionResponse']['id']
        );
    }

    public function test_parallel_calls_and_call_cap_enforce_max_calls_per_turn(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'b',
            'ai.tools.max_calls_per_turn' => 2,
        ]);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [
                            ['functionCall' => ['name' => 'sms_balance', 'args' => new \stdClass(), 'id' => 'c1']],
                            ['functionCall' => ['name' => 'ai_billing_status', 'args' => new \stdClass(), 'id' => 'c2']],
                            ['functionCall' => ['name' => 'sms_quote', 'args' => ['message' => 'Hi'], 'id' => 'c3']],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 40, 'candidatesTokenCount' => 15, 'totalTokenCount' => 55],
            ], 200)
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Checked your balances.']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 80, 'candidatesTokenCount' => 10, 'totalTokenCount' => 90],
            ], 200);

        [, $user] = $this->createAuthenticatedTenantUser();
        $res = $this->actingAs($user, 'web')->postJson('/api/ai/chat', ['message' => 'Check everything']);
        $res->assertOk();

        $this->assertSame(2, AiToolCall::where('status', 'succeeded')->count());
        $this->assertSame(1, AiToolCall::where('status', 'skipped')->count());
    }

    public function test_unknown_tool_and_invalid_args_are_recorded_and_loop_continues(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'b',
        ]);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [
                            ['functionCall' => ['name' => 'delete_everything', 'args' => new \stdClass()]],
                            ['functionCall' => ['name' => 'sms_quote', 'args' => ['message' => '']]],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 30, 'candidatesTokenCount' => 10, 'totalTokenCount' => 40],
            ], 200)
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'I can only read data.']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 60, 'candidatesTokenCount' => 8, 'totalTokenCount' => 68],
            ], 200);

        [, $user] = $this->createAuthenticatedTenantUser();
        $res = $this->actingAs($user, 'web')->postJson('/api/ai/chat', ['message' => 'Delete all']);
        $res->assertOk();

        $this->assertSame(1, AiToolCall::where('status', 'denied')->count());
        $this->assertSame(1, AiToolCall::where('status', 'invalid_args')->count());
    }

    public function test_mid_loop_provider_failure_still_finalizes_accumulated_usage(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'b',
        ]);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [['functionCall' => ['name' => 'sms_balance', 'args' => new \stdClass()]]],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10, 'totalTokenCount' => 60],
            ], 200)
            ->push(['error' => ['message' => 'Internal error']], 500);

        [$tenant, $user] = $this->createAuthenticatedTenantUser();
        $res = $this->actingAs($user, 'web')->postJson('/api/ai/chat', ['message' => 'Check SMS']);
        $res->assertStatus(503);

        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'free_credits_used' => 1,
        ]);
    }
}

