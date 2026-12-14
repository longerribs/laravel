<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiToolAction;
use App\Models\AiToolCall;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElaraWriteActionFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(string $role = 'owner'): array
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Write Test ISP',
            'slug' => 'write-test-'.Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
        ]);
        TenantLicense::create([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'current_period_starts_at' => now()->subDays(5),
            'current_period_ends_at' => now()->addDays(25),
        ]);
        $user = User::factory()->create();
        $membership = TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => 'active',
        ]);

        return [$tenant, $user, $membership];
    }

    public function test_find_expiring_customers_returns_masked_phones_and_blocks_foreign_site(): void
    {
        [$tenantA, $userA, $memberA] = $this->createWorkspace('owner');
        [$tenantB] = $this->createWorkspace('owner');

        $routerA = Router::create([
            'tenant_id' => $tenantA->id,
            'name' => 'R-A',
            'ip_address' => '10.0.0.1',
            'api_port' => 8728,
            'status' => 'online',
        ]);
        $siteA = HotspotSite::create([
            'tenant_id' => $tenantA->id,
            'router_id' => $routerA->id,
            'name' => 'Site A',
            'site_code' => 'SITE-A',
            'slug' => 'site-a',
        ]);
        $siteB = HotspotSite::create([
            'tenant_id' => $tenantB->id,
            'router_id' => $routerA->id,
            'name' => 'Site B',
            'site_code' => 'SITE-B',
            'slug' => 'site-b',
        ]);

        $customerA = Customer::forceCreate([
            'tenant_id' => $tenantA->id,
            'account_number' => 'ACC-A-1',
            'name' => 'Alice',
            'phone' => '+254712345678',
        ]);

        HotspotAccess::forceCreate([
            'tenant_id' => $tenantA->id,
            'customer_id' => $customerA->id,
            'site_id' => $siteA->id,
            'status' => 'active',
            'expires_at' => now()->addDay(),
        ]);

        $conv = AiConversation::create(['tenant_id' => $tenantA->id, 'user_id' => $userA->id, 'title' => 'Expiring']);
        $ctx = new ToolContext($tenantA, $userA, $memberA, 'owner', $conv, 'req-exp', now(), ['enabled' => true, 'phase' => 'all']);

        $registry = app(ToolRegistry::class);
        $res = $registry->get('find_expiring_customers')->execute($ctx, ['window_days' => 3]);
        $this->assertSame('ok', $res->status);
        $this->assertSame(1, $res->data['counts']['total']);
        $this->assertSame('***678', $res->data['rows'][0]['masked_phone']);

        $foreign = $registry->get('find_expiring_customers')->execute($ctx, ['window_days' => 3, 'site_id' => $siteB->id]);
        $this->assertSame('not_found', $foreign->status);
    }

    public function test_write_tool_propose_confirm_execute_is_single_use_and_audits_risk_tier(): void
    {
        config(['ai.tools.enabled' => true, 'ai.tools.phase' => 'all']);

        [$tenant, $user, $membership] = $this->createWorkspace('owner');
        $conv = AiConversation::create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'title' => 'Targets']);
        $ctx = new ToolContext($tenant, $user, $membership, 'owner', $conv, (string) Str::uuid(), now(), ['enabled' => true, 'phase' => 'all']);

        $runner = app(ToolRunner::class);
        $totalExecuted = 0;
        $outcomes = $runner->executeAll($ctx, [[
            'name' => 'save_insights_targets',
            'args' => ['year' => 2026, 'month' => 12, 'target_revenue' => 150000, 'target_subscribers' => 250],
        ]], 0, $totalExecuted, now()->addSeconds(30));

        $this->assertCount(1, $outcomes);
        $this->assertSame('ok', $outcomes[0]['result']->status);
        $actionId = $outcomes[0]['result']->data['action_id'];

        $this->assertDatabaseHas('ai_tool_calls', [
            'tenant_id' => $tenant->id,
            'tool_name' => 'save_insights_targets',
            'risk_tier' => 'R1',
        ]);
        $this->assertDatabaseHas('ai_tool_actions', [
            'id' => $actionId,
            'status' => AiToolAction::STATUS_PROPOSED,
            'risk_tier' => 'R1',
        ]);

        // Confirm once -> executes and persists targets
        $confirmRes = $this->actingAs($user, 'web')->postJson("/api/ai/actions/{$actionId}/confirm");
        $confirmRes->assertOk()->assertJsonPath('status', AiToolAction::STATUS_EXECUTED);

        $this->assertDatabaseHas('ai_tool_actions', [
            'id' => $actionId,
            'status' => AiToolAction::STATUS_EXECUTED,
            'confirmed_by_user_id' => $user->id,
        ]);

        // Replay confirm -> 409 single-use
        $this->actingAs($user, 'web')->postJson("/api/ai/actions/{$actionId}/confirm")->assertStatus(409);
    }

    public function test_viewer_cannot_confirm_r1_action_and_prune_expires_stale_proposals(): void
    {
        [$tenant, $owner] = $this->createWorkspace('owner');
        $viewer = User::factory()->create();
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $viewer->id, 'role' => 'viewer', 'status' => 'active']);

        $action = AiToolAction::create([
            'tenant_id' => $tenant->id,
            'user_id' => $viewer->id,
            'tool_name' => 'save_insights_targets',
            'risk_tier' => 'R1',
            'status' => AiToolAction::STATUS_PROPOSED,
            'proposed_payload' => ['year' => 2026, 'month' => 12, 'target_revenue' => 1000, 'target_subscribers' => 10],
            'preview' => [],
            'idempotency_key' => (string) Str::uuid(),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->actingAs($viewer, 'web')->postJson("/api/ai/actions/{$action->id}/confirm")->assertStatus(403);

        // Stale proposal swept by ai:prune-tool-data
        $action->update(['expires_at' => now()->subMinute()]);
        $this->artisan('ai:prune-tool-data')->assertExitCode(0);
        $this->assertSame(AiToolAction::STATUS_EXPIRED, $action->fresh()->status);
    }
}

