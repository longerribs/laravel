<?php

namespace Tests\Unit\Services\AI\Tools;

use App\Models\AiConversation;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\Agent\UsageAccumulator;
use App\Services\AI\AiMeteredBillingService;
use App\Services\AI\Tools\Support\PayloadShaper;
use App\Services\AI\Tools\Support\WindowResolver;
use App\Services\AI\Tools\ToolArgumentValidator;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolResult;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ToolPrimitivesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_filters_by_phase_live_router_and_role_and_rejects_duplicates(): void
    {
        $registry = app(ToolRegistry::class);
        $all = $registry->all();
        $this->assertCount(38, $all);
        $this->assertCount(38, array_unique(array_map(fn ($tool) => $tool->definition()->name, $all)));

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test ISP',
            'slug' => 'test-isp-'.Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
        ]);
        $user = User::factory()->create();
        $membership = TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $conv = AiConversation::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'title' => 'Test',
        ]);

        $ctxAPrivateRouterOff = new ToolContext($tenant, $user, $membership, 'owner', $conv, 'req-1', now(), ['enabled' => true, 'phase' => 'a', 'live_router_calls' => false], true, false);
        $phaseATools = $registry->forContext($ctxAPrivateRouterOff);
        $this->assertCount(12, $phaseATools);
        $this->assertNotContains('list_hotspot_sessions', array_map(fn ($tool) => $tool->definition()->name, $phaseATools));
        $this->assertContains('find_expiring_customers', array_map(fn ($tool) => $tool->definition()->name, $phaseATools));

        $ctxALiveRouterOn = new ToolContext($tenant, $user, $membership, 'owner', $conv, 'req-live-a', now(), ['enabled' => true, 'phase' => 'a', 'live_router_calls' => true], true, true);
        $livePhaseATools = $registry->forContext($ctxALiveRouterOn);
        $this->assertCount(13, $livePhaseATools);
        $this->assertContains('list_hotspot_sessions', array_map(fn ($tool) => $tool->definition()->name, $livePhaseATools));

        $ctxAll = new ToolContext($tenant, $user, $membership, 'owner', $conv, 'req-2', now(), ['enabled' => true, 'phase' => 'all', 'live_router_calls' => true, 'r4_enabled' => false], true, true);
        $phaseAllTools = $registry->forContext($ctxAll);
        $this->assertCount(30, $phaseAllTools);
        $this->assertNotContains('suspend_pppoe', array_map(fn ($tool) => $tool->definition()->name, $phaseAllTools));

        $ctxR4 = new ToolContext($tenant, $user, $membership, 'owner', $conv, 'req-r4', now(), ['enabled' => true, 'phase' => 'all', 'live_router_calls' => true, 'r4_enabled' => true], true, true);
        $phaseAllR4Tools = $registry->forContext($ctxR4);
        $this->assertCount(38, $phaseAllR4Tools);
        $this->assertContains('suspend_pppoe', array_map(fn ($tool) => $tool->definition()->name, $phaseAllR4Tools));

        // Disabled => 0 tools
        $ctxOff = new ToolContext($tenant, $user, $membership, 'owner', $conv, 'req-3', now(), ['enabled' => false, 'phase' => 'all'], true, true);
        $this->assertCount(0, $registry->forContext($ctxOff));

        // Duplicate registration throws
        $this->expectException(\InvalidArgumentException::class);
        $registry->register($registry->all()[0]);
    }

    public function test_argument_validator_rejects_unknown_keys_bad_enums_and_bad_dates(): void
    {
        $validator = new ToolArgumentValidator();
        $def = new ToolDefinition(
            name: 'sample',
            description: 'Sample',
            label: 'Sample...',
            parameters: [
                'properties' => [
                    'period' => ['type' => 'string', 'enum' => ['daily', 'monthly'], 'default' => 'monthly'],
                    'limit' => ['type' => 'integer', 'min' => 1, 'max' => 10],
                    'start_date' => ['type' => 'string', 'format' => 'date'],
                ],
                'required' => ['limit'],
            ]
        );

        $bad = $validator->validate($def, ['unknown' => 1, 'period' => 'hourly', 'limit' => 25, 'start_date' => '2026-99-99']);
        $this->assertFalse($bad['valid']);
        $this->assertArrayHasKey('unknown', $bad['errors']);
        $this->assertArrayHasKey('period', $bad['errors']);
        $this->assertArrayHasKey('limit', $bad['errors']);
        $this->assertArrayHasKey('start_date', $bad['errors']);

        $ok = $validator->validate($def, ['limit' => '5', 'start_date' => '2026-12-01']);
        $this->assertTrue($ok['valid']);
        $this->assertSame(5, $ok['args']['limit']);
        $this->assertSame('monthly', $ok['args']['period']);
    }

    public function test_payload_shaper_redacts_pii_and_caps_rows_and_bytes(): void
    {
        $shaper = new PayloadShaper();
        $this->assertSame('***789', $shaper->redactPhone('+254712345789'));
        $this->assertSame('AA:BB:CC:**:**:**', $shaper->redactMac('aa:bb:cc:11:22:33'));

        $rows = array_map(fn ($i) => ['id' => $i, 'payload' => str_repeat('x', 400)], range(1, 30));
        $result = ToolResult::ok('Rows', ['rows' => $rows], 'db', null, 30);
        $shaped = $shaper->shape($result, 25, 2500);

        $this->assertTrue($shaped->truncated);
        $this->assertLessThanOrEqual(25, count($shaped->data['rows']));
        $this->assertLessThanOrEqual(2500, strlen(json_encode($shaped->toArray())));
    }

    public function test_usage_accumulator_sums_prompt_completion_thoughts_and_tool_use_tokens(): void
    {
        $acc = new UsageAccumulator();
        $acc->add([
            'model' => 'gemini-2.5-flash-lite',
            'usage_available' => true,
            'prompt_tokens' => 120,
            'completion_tokens' => 45,
            'candidate_tokens' => 30,
            'thought_tokens' => 15,
            'tool_use_prompt_tokens' => 20,
            'total_tokens' => 165,
            'finish_reason' => 'STOP',
        ]);
        $acc->add([
            'model' => 'gemini-2.5-flash-lite',
            'usage_available' => true,
            'prompt_tokens' => 200,
            'completion_tokens' => 50,
            'candidate_tokens' => 50,
            'thought_tokens' => 0,
            'tool_use_prompt_tokens' => 0,
            'total_tokens' => 250,
            'finish_reason' => 'STOP',
        ]);

        $this->assertSame(2, $acc->providerCalls);
        $this->assertSame(320, $acc->promptTokens);
        $this->assertSame(95, $acc->completionTokens);
        $this->assertSame(15, $acc->thoughtTokens);
        $this->assertSame(20, $acc->toolUsePromptTokens);
    }

    public function test_window_resolver_handles_presets_and_rejects_invalid_custom_ranges(): void
    {
        $resolver = new WindowResolver();
        $now = Carbon::parse('2026-12-13 15:00:00', 'Africa/Nairobi');

        $monthly = $resolver->resolve('monthly', null, null, $now, 'Africa/Nairobi');
        $this->assertSame('2026-12-01', $monthly['start']->toDateString());
        $this->assertSame('2026-12-13', $monthly['end']->toDateString());

        $lastYear = $resolver->resolve('last_year', null, null, $now, 'Africa/Nairobi');
        $this->assertSame('2025-01-01', $lastYear['start']->toDateString());
        $this->assertSame('2025-12-31', $lastYear['end']->toDateString());

        $this->expectException(\InvalidArgumentException::class);
        $resolver->resolve('custom', '2026-12-10', '2026-12-01', $now, 'Africa/Nairobi');
    }

    public function test_billing_reserve_scales_with_provider_calls_and_preserves_single_call_default(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Billing ISP',
            'slug' => 'billing-isp-'.Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
            'ai_free_tier_credits' => 0,
            'ai_metered_billing_enabled' => true,
            'ai_monthly_budget_ceiling_kes' => 2000,
        ]);
        $user = User::factory()->create();
        $billing = app(AiMeteredBillingService::class);

        $single = $billing->reserve($tenant, $user->id);
        $multi = $billing->reserve($tenant, $user->id, 4);

        $this->assertNotNull($single);
        $this->assertNotNull($multi);
        $this->assertGreaterThan((float) $single->reserved_cost_kes * 3.5, (float) $multi->reserved_cost_kes);
    }
}

