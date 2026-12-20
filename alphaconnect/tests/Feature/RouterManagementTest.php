<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\NetworkService;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RouterOs\Drivers\SimulatedRouterOsDriver;
use App\Services\RouterOs\RouterProvisioningService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class RouterManagementTest extends TestCase
{
    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $userA;
    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\App\Http\Middleware\RequireActiveLicense::class);

        $this->tenantA = Tenant::firstOrCreate(['slug' => 'alphanet'], [
            'uuid'   => (string) Str::uuid(),
            'name'   => 'AlphaNet',
            'email'  => 'admin@alphanet.test',
            'phone'  => '254700000001',
            'status' => 'active',
        ]);

        $this->tenantB = Tenant::firstOrCreate(['slug' => 'betanet'], [
            'uuid'   => (string) Str::uuid(),
            'name'   => 'BetaNet',
            'email'  => 'admin@betanet.test',
            'phone'  => '254700000002',
            'status' => 'active',
        ]);

        $this->userA = User::firstOrCreate(['email' => 'user_a@alphanet.test'], [
            'name'              => 'Admin A',
            'password'          => bcrypt('password'),
            'email_verified_at' => Carbon::now(),
        ]);
        $this->userA->forceFill(['email_verified_at' => Carbon::now()])->save();

        TenantUser::firstOrCreate([
            'tenant_id' => $this->tenantA->id,
            'user_id'   => $this->userA->id,
        ], [
            'role'   => 'admin',
            'status' => 'active',
        ]);

        $this->userB = User::firstOrCreate(['email' => 'user_b@betanet.test'], [
            'name'              => 'Admin B',
            'password'          => bcrypt('password'),
            'email_verified_at' => Carbon::now(),
        ]);
        $this->userB->forceFill(['email_verified_at' => Carbon::now()])->save();

        TenantUser::firstOrCreate([
            'tenant_id' => $this->tenantB->id,
            'user_id'   => $this->userB->id,
        ], [
            'role'   => 'admin',
            'status' => 'active',
        ]);

        // This test file is run against a persistent test database, so isolate router fixtures.
        Router::query()->delete();
    }

    public function test_tenant_can_list_routers_with_summary_counts(): void
    {
        $router = Router::create([
            'tenant_id'          => $this->tenantA->id,
            'name'               => 'Alpha1',
            'identity'           => 'ALPHA1',
            'model'              => 'RB951Ui-2HnD',
            'routeros_version'   => '7.15.2',
            'architecture'       => 'mipsbe',
            'status'             => 'online',
            'sstp_status'        => 'connected',
            'api_status'         => 'authenticated',
            'radius_status'      => 'active',
            'health_score'       => 100,
            'services_config'    => ['hotspot' => true, 'pppoe' => false],
            'is_simulated'       => true,
        ]);

        $response = $this->actingAs($this->userA)->get(route('routers.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Network/Routers')
            ->where('counts.online', 1)
            ->where('headerSummary.online', 1)
        );
    }

    public function test_tenant_isolation_prevents_viewing_other_tenant_routers(): void
    {
        $routerB = Router::create([
            'tenant_id'          => $this->tenantB->id,
            'name'               => 'BetaRouter',
            'identity'           => 'BETA1',
            'model'              => 'CCR2004',
            'status'             => 'online',
            'services_config'    => ['hotspot' => true],
            'is_simulated'       => true,
        ]);

        $response = $this->actingAs($this->userA)->get(route('routers.show', $routerB->id));
        $response->assertStatus(404);
    }

    public function test_router_creation_registers_nas_and_generates_provisioning_token(): void
    {
        $response = $this->actingAs($this->userA)->post(route('routers.store'), [
            'name'             => 'NewMoloNode',
            'identity'         => 'MOLO_01',
            'model'            => 'RB951Ui-2HnD',
            'routeros_version' => '7.15.2',
            'architecture'     => 'mipsbe',
            'location'         => 'Molo Station',
            'services'         => ['hotspot' => true, 'pppoe' => true],
            'is_simulated'     => true,
        ]);

        $router = Router::where('name', 'NewMoloNode')->first();
        $this->assertNotNull($router);
        $this->assertEquals($this->tenantA->id, $router->tenant_id);
        $this->assertNotNull($router->provisioning_token_hash);
        $this->assertNotNull($router->radius_secret);
        $this->assertNotNull($router->tunnel_password);
        $this->assertEquals('online', $router->status);

        $response->assertRedirect(route('routers.show', $router->id));
    }

    public function test_provisioning_script_download_via_valid_token(): void
    {
        $router = Router::create([
            'tenant_id'          => $this->tenantA->id,
            'name'               => 'DownloadTestRouter',
            'identity'           => 'DL_TEST',
            'model'              => 'RB951Ui-2HnD',
            'status'             => 'pending',
            'services_config'    => ['hotspot' => true, 'pppoe' => false],
            'is_simulated'       => true,
        ]);

        $provisioningService = app(RouterProvisioningService::class);
        $rawToken = $provisioningService->generateToken($router);

        $url = route('routers.provision.download', [
            'token'    => $rawToken,
            'filename' => 'ALPHACONNECT-DL_TEST.rsc',
        ]);

        $response = $this->get($url);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertStringContainsString('/system identity set name="DL_TEST"', $response->getContent());
        $this->assertStringContainsString('/interface/bridge add name="bridge-lan"', $response->getContent());
        $this->assertStringContainsString('/radius add service=hotspot,ppp', $response->getContent());
    }

    public function test_simulated_routeros_driver_returns_accurate_hardware_data(): void
    {
        $router = Router::create([
            'tenant_id'          => $this->tenantA->id,
            'name'               => 'SimTestRouter',
            'model'              => 'RB951Ui-2HnD',
            'architecture'       => 'mipsbe',
            'routeros_version'   => '7.15.2',
            'status'             => 'online',
            'is_simulated'       => true,
        ]);

        $driver = new SimulatedRouterOsDriver($router);
        $this->assertTrue($driver->ping());

        $resources = $driver->getSystemResource();
        $this->assertEquals('RB951Ui-2HnD', $resources['board-name']);
        $this->assertEquals('mipsbe', $resources['architecture-name']);

        $interfaces = $driver->getInterfaces();
        $this->assertCount(5, $interfaces);
        $this->assertEquals('WAN', $interfaces[0]['role']);

        $sessions = $driver->getActiveSessions();
        $this->assertGreaterThanOrEqual(1, $sessions['total']);
    }

    public function test_heartbeat_updates_telemetry_and_health_score(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $router = Router::create([
            'tenant_id'          => $this->tenantA->id,
            'name'               => 'HeartbeatRouter',
            'status'             => 'offline',
            'health_score'       => 20,
            'is_simulated'       => true,
        ]);

        $response = $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'      => $router->id,
            'probe_status'   => 'ok',
            'cpu_load'       => 15,
            'free_memory'    => 70000000,
            'active_hotspot' => 8,
            'active_hotspot_available' => true,
            'uptime'         => '2d 1h',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $router->refresh();
        $this->assertEquals('online', $router->status);
        $this->assertEquals(100, $router->health_score);
        $this->assertEquals(15, $router->telemetry_live['cpu_load']);
        $this->assertEquals(8, $router->telemetry_live['active_hotspot']);
    }

    public function test_heartbeat_rejects_unauthenticated_requests(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $router = Router::create([
            'tenant_id' => $this->tenantA->id,
            'name'      => 'UnauthRouter',
            'status'    => 'offline',
        ]);

        $this->postJson(route('api.routers.heartbeat'), [
            'router_id'    => $router->id,
            'probe_status' => 'ok',
            'cpu_load'     => 10,
        ])->assertStatus(401);
    }

    public function test_heartbeat_requires_probe_status(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $router = Router::create([
            'tenant_id' => $this->tenantA->id,
            'name'      => 'MissingProbeStatusRouter',
        ]);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id' => $router->id,
        ])->assertStatus(422);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'    => $router->id,
            'probe_status' => null,
        ])->assertStatus(422);
    }

    public function test_real_router_success_does_not_infer_sstp_or_radius(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $router = Router::create([
            'tenant_id'     => $this->tenantA->id,
            'name'          => 'RealHeartbeatRouter',
            'status'        => 'offline',
            'is_simulated'  => false,
            'sstp_status'   => 'disconnected',
            'radius_status' => 'pending',
        ]);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'    => $router->id,
            'probe_status' => 'ok',
            'cpu_load'     => 12,
        ])->assertStatus(200);

        $router->refresh();
        $this->assertEquals('authenticated', $router->api_status);
        $this->assertEquals('disconnected', $router->sstp_status);
        $this->assertEquals('pending', $router->radius_status);
        $this->assertEquals('online', $router->status);
        $this->assertArrayNotHasKey('active_pppoe', $router->telemetry_live);
        $this->assertEquals(12, $router->telemetry_live['cpu_load']);
    }

    public function test_poll_targets_requires_poller_token_and_excludes_simulated_and_disabled(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $activeReal = Router::create([
            'tenant_id'    => $this->tenantA->id,
            'name'         => 'RealRouter',
            'tunnel_ip'    => '10.16.6.10',
            'api_username' => 'api_user',
            'secret_key'   => 'super-secret',
            'api_port'     => 8729,
            'api_ssl'      => true,
            'is_simulated' => false,
            'status'       => 'online',
        ]);

        Router::create([
            'tenant_id'    => $this->tenantA->id,
            'name'         => 'SimRouter',
            'tunnel_ip'    => '10.16.6.11',
            'api_username' => 'api_user',
            'secret_key'   => 'super-secret',
            'is_simulated' => true,
            'status'       => 'online',
        ]);

        $this->getJson(route('api.internal.routers.poll-targets'))->assertStatus(401);

        $res = $this->withToken('test-poller-secret')->getJson(route('api.internal.routers.poll-targets'));
        $res->assertStatus(200);
        $ids = collect($res->json('targets'))->pluck('id')->all();
        $this->assertContains($activeReal->id, $ids);
        $this->assertCount(1, $ids);
    }

    public function test_heartbeat_records_unreachable_probe_failure(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $router = Router::create([
            'tenant_id'     => $this->tenantA->id,
            'name'          => 'UnreachableRouter',
            'status'        => 'online',
            'sstp_status'   => 'connected',
            'api_status'    => 'authenticated',
            'radius_status' => 'active',
            'health_score'  => 100,
            'last_seen_at'  => Carbon::now()->subMinutes(10),
        ]);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'    => $router->id,
            'probe_status' => 'unreachable',
            'error'        => 'dial tcp 10.16.6.10:8729: i/o timeout',
        ])->assertStatus(200);

        $router->refresh();
        $this->assertEquals('unreachable', $router->api_status);
        $this->assertEquals('offline', $router->status);
        $this->assertLessThan(100, $router->health_score);
    }

    public function test_heartbeat_enforces_count_availability_rules(): void
    {
        config(['routeros.poller_token' => 'test-poller-secret']);

        $router = Router::create([
            'tenant_id' => $this->tenantA->id,
            'name'      => 'CountRulesRouter',
        ]);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'    => $router->id,
            'probe_status' => 'unreachable',
            'active_pppoe' => 3,
        ])->assertStatus(422);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'               => $router->id,
            'probe_status'            => 'ok',
            'active_pppoe'            => 3,
            'active_pppoe_available' => false,
        ])->assertStatus(422);

        $this->withToken('test-poller-secret')->postJson(route('api.routers.heartbeat'), [
            'router_id'               => $router->id,
            'probe_status'            => 'ok',
            'active_pppoe_available' => false,
        ])->assertStatus(200);
    }
}
