<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\HotspotSite;
use App\Models\Package;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Repositories\PPPoESessionRepository;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ElaraToolIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeContext(Tenant $tenant, User $user, TenantUser $membership, bool $liveRouter = true): ToolContext
    {
        $conv = AiConversation::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'title' => 'Isolation',
        ]);

        return new ToolContext(
            tenant: $tenant,
            user: $user,
            membership: $membership,
            role: 'owner',
            conversation: $conv,
            requestId: 'iso-req-1',
            now: now(),
            flags: ['enabled' => true, 'phase' => 'all', 'live_router_calls' => $liveRouter],
            canUseTools: true,
            liveRouter: $liveRouter,
        );
    }

    public function test_cross_tenant_ids_and_usernames_return_not_found_with_no_leakage(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Tenant A',
            'slug' => 'tenant-a-' . Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Tenant B',
            'slug' => 'tenant-b-' . Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
        ]);

        $userA = User::factory()->create();
        $memberA = TenantUser::create(['tenant_id' => $tenantA->id, 'user_id' => $userA->id, 'role' => 'owner', 'status' => 'active']);

        $routerB = Router::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Secret-Router-B',
            'ip_address' => '10.99.99.1',
            'api_port' => 8728,
            'status' => 'online',
        ]);

        $siteB = HotspotSite::create([
            'tenant_id' => $tenantB->id,
            'router_id' => $routerB->id,
            'name' => 'Secret-Site-B',
            'site_code' => 'SECRET-B',
            'slug' => 'secret-site-b',
        ]);

        $customerB = \App\Models\Customer::forceCreate([
            'tenant_id' => $tenantB->id,
            'account_number' => 'SECRET-B-1',
            'name' => 'Secret Customer B',
            'phone' => '+254700000099',
        ]);
        $packageB = Package::forceCreate([
            'tenant_id' => $tenantB->id,
            'name' => 'Secret Package B',
            'access_type' => 'pppoe',
            'price' => 100,
            'billing_cycle' => 'monthly',
            'status' => 'active',
        ]);
        $subscriptionB = Subscription::create([
            'tenant_id' => $tenantB->id,
            'customer_id' => $customerB->id,
            'plan_id' => $packageB->id,
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
        ]);
        $netServiceB = \App\Models\NetworkService::create([
            'tenant_id' => $tenantB->id,
            'customer_id' => $customerB->id,
            'subscription_id' => $subscriptionB->id,
            'access_type' => 'pppoe',
            'status' => 'active',
            'provision_status' => 'provisioned',
        ]);
        \Illuminate\Support\Facades\DB::table('radius_identities')->insert([
            'tenant_id' => $tenantB->id,
            'network_service_id' => $netServiceB->id,
            'username' => 'secret_pppoe_b',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Mock PPPoESessionRepository to prove getSubscriberUsage is NEVER called for foreign username
        $sessionRepoMock = Mockery::mock(PPPoESessionRepository::class);
        $sessionRepoMock->shouldNotReceive('getSubscriberUsage');
        $this->app->instance(PPPoESessionRepository::class, $sessionRepoMock);

        $ctxA = $this->makeContext($tenantA, $userA, $memberA, liveRouter: true);
        $registry = app(ToolRegistry::class);

        $revenueRes = $registry->get('revenue_report')->execute($ctxA, ['router_id' => $routerB->id, 'period' => 'monthly']);
        $this->assertSame('not_found', $revenueRes->status);

        $topRes = $registry->get('top_performers')->execute($ctxA, ['type' => 'packages', 'router_id' => $routerB->id]);
        $this->assertSame('not_found', $topRes->status);

        $telemetryRes = $registry->get('network_telemetry')->execute($ctxA, ['metric' => 'online_now', 'router_id' => $routerB->id]);
        $this->assertSame('not_found', $telemetryRes->status);

        $healthRes = $registry->get('router_health')->execute($ctxA, ['router_id' => $routerB->id]);
        $this->assertSame('not_found', $healthRes->status);

        $findPppoe = $registry->get('find_pppoe_service')->execute($ctxA, ['username' => 'secret_pppoe_b']);
        $this->assertSame('not_found', $findPppoe->status);

        $pppoeUsage = $registry->get('pppoe_usage')->execute($ctxA, ['username' => 'secret_pppoe_b', 'days' => 30]);
        $this->assertSame('not_found', $pppoeUsage->status);

        $hotspotRes = $registry->get('list_hotspot_sessions')->execute($ctxA, ['site_id' => $siteB->id]);
        $this->assertSame('not_found', $hotspotRes->status);
    }

    public function test_tool_specific_safety_and_honesty_guarantees(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Safety ISP',
            'slug' => 'safety-isp-' . Str::uuid(),
            'status' => 'active',
            'currency' => 'KES',
            'ai_pricing_multiplier' => 1.75,
        ]);
        $user = User::factory()->create();
        $member = TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => 'owner', 'status' => 'active']);
        $ctx = $this->makeContext($tenant, $user, $member, liveRouter: false);
        $registry = app(ToolRegistry::class);

        // 1. usage_by_plan returns unsupported
        $planRes = $registry->get('network_telemetry')->execute($ctx, ['metric' => 'usage_by_plan']);
        $this->assertSame('unsupported', $planRes->status);

        // 2. router_health labels stored telemetry (live=false)
        Router::create([
            'tenant_id' => $tenant->id,
            'name' => 'Core-1',
            'ip_address' => '10.0.0.1',
            'api_port' => 8728,
            'status' => 'online',
        ]);
        $healthRes = $registry->get('router_health')->execute($ctx, []);
        $this->assertSame('ok', $healthRes->status);
        $this->assertFalse($healthRes->data['live']);
        $this->assertSame('stored_telemetry', $healthRes->source);

        // 3. list_hotspot_sessions makes no network call when live_router_calls=false
        $hotspotRes = $registry->get('list_hotspot_sessions')->execute($ctx, []);
        $this->assertSame('disabled', $hotspotRes->status);

        // 4. sms_quote reports units (not KES)
        $smsRes = $registry->get('sms_quote')->execute($ctx, ['message' => 'Hello customer', 'recipient_count' => 10]);
        $this->assertSame('ok', $smsRes->status);
        $this->assertSame('units', $smsRes->data['unit_currency']);
        $this->assertSame(10, $smsRes->data['total_units_required']);

        // 5. ai_billing_status strips pricing multiplier
        $billingRes = $registry->get('ai_billing_status')->execute($ctx, []);
        $this->assertSame('ok', $billingRes->status);
        $this->assertArrayNotHasKey('pricing', $billingRes->data);
    }
}

