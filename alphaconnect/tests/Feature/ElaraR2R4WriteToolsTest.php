<?php

namespace Tests\Feature;

use App\Jobs\SendSmsJob;
use App\Models\AiConversation;
use App\Models\AiToolAction;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Package;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Tools\ToolRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ElaraR2R4WriteToolsTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(string $role = 'owner'): array
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'R2R4 ISP',
            'slug' => 'r2r4-'.Str::uuid(),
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

    public function test_r2_lead_and_r3_sms_propose_confirm_queue_and_respect_caps(): void
    {
        Queue::fake();
        config(['ai.tools.enabled' => true, 'ai.tools.phase' => 'all', 'ai.tools.max_vouchers_per_run' => 5]);

        [$tenant, $user, $membership] = $this->createWorkspace('admin');
        $conv = AiConversation::create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'title' => 'R2R3']);
        $ctx = new ToolContext($tenant, $user, $membership, 'admin', $conv, (string) Str::uuid(), now(), ['enabled' => true, 'phase' => 'all']);

        $runner = app(ToolRunner::class);
        $total = 0;

        // R2: create_lead propose + confirm
        $leadOut = $runner->executeAll($ctx, [[
            'name' => 'create_lead',
            'args' => ['name' => 'Acme Cafe', 'phone' => '+254711223344'],
        ]], 0, $total, now()->addSeconds(30));
        $leadActionId = $leadOut[0]['result']->data['action_id'];
        $this->actingAs($user, 'web')->postJson("/api/ai/actions/{$leadActionId}/confirm")->assertOk();
        $this->assertDatabaseHas('leads', ['tenant_id' => $tenant->id, 'name' => 'Acme Cafe']);

        // R3: send_sms dispatches queued job
        $customer = Customer::forceCreate([
            'tenant_id' => $tenant->id,
            'account_number' => 'ACC-R3-1',
            'name' => 'Bob',
            'phone' => '+254700111222',
        ]);
        $smsOut = $runner->executeAll($ctx, [[
            'name' => 'send_sms',
            'args' => ['customer_id' => $customer->id, 'message' => 'Hello Bob'],
        ]], 1, $total, now()->addSeconds(30));
        $smsActionId = $smsOut[0]['result']->data['action_id'];
        $this->actingAs($user, 'web')->postJson("/api/ai/actions/{$smsActionId}/confirm")
            ->assertOk()
            ->assertJsonPath('result.data.status', 'queued');
        Queue::assertPushed(SendSmsJob::class);

        // R3: generate_vouchers enforces per-run cap
        $router = Router::create(['tenant_id' => $tenant->id, 'name' => 'R1', 'ip_address' => '10.0.0.1', 'api_port' => 8728, 'status' => 'online']);
        $site = HotspotSite::create(['tenant_id' => $tenant->id, 'router_id' => $router->id, 'name' => 'S1', 'site_code' => 'S1', 'slug' => 's1']);
        $pkg = Package::forceCreate(['tenant_id' => $tenant->id, 'name' => '1Hr', 'price' => 20]);

        $capped = $runner->executeAll($ctx, [[
            'name' => 'generate_vouchers',
            'args' => ['site_id' => $site->id, 'package_id' => $pkg->id, 'quantity' => 10],
        ]], 2, $total, now()->addSeconds(30));
        $this->assertSame('invalid_args', $capped[0]['result']->status);
    }

    public function test_r4_requires_owner_role_flag_and_typed_confirmation(): void
    {
        config(['ai.tools.enabled' => true, 'ai.tools.phase' => 'all', 'ai.tools.r4_enabled' => false]);

        [$tenant, $owner, $ownerMem] = $this->createWorkspace('owner');
        $admin = User::factory()->create();
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $admin->id, 'role' => 'admin', 'status' => 'active']);

        $router = Router::create(['tenant_id' => $tenant->id, 'name' => 'Core-GW', 'ip_address' => '10.0.0.2', 'api_port' => 8728, 'status' => 'online']);

        // Hidden from registry when r4_enabled=false
        $conv = AiConversation::create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'title' => 'R4']);
        $ctxOff = new ToolContext($tenant, $owner, $ownerMem, 'owner', $conv, 'r4-off', now(), ['enabled' => true, 'phase' => 'all', 'r4_enabled' => false]);
        $namesOff = array_map(fn ($t) => $t->definition()->name, app(ToolRegistry::class)->forContext($ctxOff));
        $this->assertNotContains('generate_router_script', $namesOff);

        // Enable R4 and propose
        config(['ai.tools.r4_enabled' => true]);
        $ctxOn = new ToolContext($tenant, $owner, $ownerMem, 'owner', $conv, 'r4-on', now(), ['enabled' => true, 'phase' => 'all', 'r4_enabled' => true]);
        $runner = app(ToolRunner::class);
        $total = 0;
        $out = $runner->executeAll($ctxOn, [[
            'name' => 'generate_router_script',
            'args' => ['router_id' => $router->id],
        ]], 0, $total, now()->addSeconds(30));
        $this->assertArrayHasKey('action_id', $out[0]['result']->data);
        $actionId = $out[0]['result']->data['action_id'];
        $this->assertDatabaseHas('ai_tool_actions', [
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'tool_name' => 'generate_router_script',
            'status' => AiToolAction::STATUS_PROPOSED,
        ]);

        $this->withSession(['active_tenant_id' => $tenant->id]);

        // Owner without matching typed confirmation -> 422
        Sanctum::actingAs($owner);
        $this->withSession(['active_tenant_id' => $tenant->id])
            ->postJson("/api/ai/actions/{$actionId}/confirm", ['confirm_text' => 'wrong'])
            ->assertStatus(422);

        // Owner with exact typed confirmation -> 200
        Sanctum::actingAs($owner);
        $this->withSession(['active_tenant_id' => $tenant->id])
            ->withSession(['active_tenant_id' => $tenant->id])
            ->postJson("/api/ai/actions/{$actionId}/confirm", ['confirm_text' => 'Core-GW'])
            ->assertOk();

        // Separate admin-owned R4 action cannot be confirmed by admin.
        $adminAction = AiToolAction::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'tool_name' => 'generate_router_script',
            'risk_tier' => 'R4',
            'status' => AiToolAction::STATUS_PROPOSED,
            'proposed_payload' => ['router_id' => $router->id, 'confirm_target' => 'Core-GW'],
            'preview' => [],
            'idempotency_key' => (string) Str::uuid(),
            'expires_at' => now()->addMinutes(10),
        ]);

        Sanctum::actingAs($admin);
        $this->withSession(['active_tenant_id' => $tenant->id])
            ->postJson("/api/ai/actions/{$adminAction->id}/confirm", ['confirm_text' => 'Core-GW'])
            ->assertStatus(403);
    }
}

