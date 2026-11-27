<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\NetworkService;
use App\Models\Plan;
use App\Models\PPPoEService;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RouterOs\RouterOsClientFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use RouterOS\Client;
use Tests\TestCase;

class PppoeLiveSessionTerminationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;
    protected Router $router;
    protected Plan $plan;
    protected Customer $customer;
    protected Subscription $subscription;
    protected NetworkService $networkService;
    protected PPPoEService $pppoeService;
    protected RadiusIdentity $radiusIdentity;
    protected string $testAcctUniqueId;
    protected string $testUsername;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid'   => (string) Str::uuid(),
            'name'   => 'Live PPPoE Test ISP',
            'slug'   => 'live-pppoe-' . uniqid(),
            'status' => 'active',
        ]);

        $this->user = User::create([
            'name'     => 'PPPoE Operator',
            'email'    => 'operator_' . uniqid() . '@alphaconnect.test',
            'password' => bcrypt('password123'),
        ]);

        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id'   => $this->user->id,
            'role'      => 'owner',
            'status'    => 'active',
        ]);

        $this->router = Router::create([
            'tenant_id'     => $this->tenant->id,
            'name'          => 'Core Router 1',
            'management_ip' => '192.168.88.1',
            'api_username'  => 'admin',
            'secret_key'    => 'secret123',
            'api_port'      => 8728,
            'status'        => 'online',
        ]);

        $this->plan = Plan::create([
            'tenant_id'           => $this->tenant->id,
            'name'                => 'Fiber 20M',
            'access_type'         => 'pppoe',
            'speed_download_mbps' => 20,
            'speed_upload_mbps'   => 20,
            'price'               => 2500,
            'billing_cycle'       => 'monthly',
            'status'              => 'active',
        ]);

        $this->customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ACC-' . rand(1000, 9999),
            'name'            => 'Alice Mukami',
            'phone'           => '+254712345678',
            'status'          => 'active',
            'connection_type' => 'pppoe',
        ]);

        $this->subscription = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $this->customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'active',
            'starts_at'   => now()->subDays(10),
            'expires_at'  => now()->addDays(20),
        ]);

        $this->networkService = NetworkService::create([
            'tenant_id'        => $this->tenant->id,
            'customer_id'      => $this->customer->id,
            'subscription_id'  => $this->subscription->id,
            'router_id'        => $this->router->id,
            'access_type'      => 'pppoe',
            'status'           => 'active',
            'provision_status' => 'provisioned',
        ]);

        $this->testUsername = 'alice_' . uniqid() . '@alphaconnect';

        $this->pppoeService = PPPoEService::create([
            'tenant_id'          => $this->tenant->id,
            'network_service_id' => $this->networkService->id,
            'username'           => $this->testUsername,
            'password_encrypted' => Crypt::encryptString('SecretPass1!'),
            'service_name'       => 'pppoe-fiber',
            'static_ip'          => '10.10.10.50',
            'mac_address'        => 'AA:BB:CC:DD:EE:01',
            'radius_username'    => $this->testUsername,
        ]);

        $this->radiusIdentity = RadiusIdentity::create([
            'tenant_id'          => $this->tenant->id,
            'customer_id'        => $this->customer->id,
            'network_service_id' => $this->networkService->id,
            'username'           => $this->testUsername,
            'radius_group'       => 'pppoe_default',
            'status'             => 'active',
        ]);

        $this->testAcctUniqueId = 'TEST-ACT-' . strtoupper(Str::random(12));

        // Insert active session into radius_db radacct
        DB::connection('radius')->table('radacct')->insert([
            'radacctid'        => rand(1000000, 9999999),
            'acctsessionid'    => strtolower(Str::random(8)),
            'acctuniqueid'     => $this->testAcctUniqueId,
            'username'         => $this->testUsername,
            'realm'            => '',
            'nasipaddress'     => '192.168.88.1',
            'nasportid'        => 'pppoe-test',
            'nasporttype'      => 'Virtual',
            'acctstarttime'    => now()->subHour(),
            'acctstoptime'     => null,
            'acctsessiontime'  => 3600,
            'acctauthentic'    => 'RADIUS',
            'acctinputoctets'  => 1024 * 1024 * 50,
            'acctoutputoctets' => 1024 * 1024 * 100,
            'calledstationid'  => 'pppoe-server',
            'callingstationid' => 'AA:BB:CC:DD:EE:01',
            'servicetype'      => 'Framed-User',
            'framedprotocol'   => 'PPP',
            'framedipaddress'  => '10.10.10.50',
        ]);
    }

    protected function tearDown(): void
    {
        // Clean up test rows in radius_db
        DB::connection('radius')->table('radacct')
            ->where('username', 'like', 'alice_%@alphaconnect')
            ->orWhere('acctuniqueid', $this->testAcctUniqueId)
            ->delete();

        Mockery::close();

        parent::tearDown();
    }

    public function test_successful_pppoe_live_session_disconnect(): void
    {
        $mockClient = Mockery::mock(Client::class);

        // 1. Live sessions query on RouterOS
        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/print')))
            ->andReturnSelf();

        $mockClient->shouldReceive('read')
            ->andReturn([
                [
                    '.id'       => '*1A',
                    'name'      => $this->testUsername,
                    'service'   => 'pppoe',
                    'caller-id' => 'AA:BB:CC:DD:EE:01',
                    'address'   => '10.10.10.50',
                    'uptime'    => '1h',
                    'bytes-in'  => '52428800',
                    'bytes-out' => '104857600',
                ],
            ]);

        // 2. Removal execution on RouterOS
        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/remove')))
            ->andReturnSelf();

        $this->app->bind(RouterOsClientFactory::class, function () use ($mockClient) {
            $factory = Mockery::mock(RouterOsClientFactory::class);
            $factory->shouldReceive('make')->andReturn($mockClient);
            return $factory;
        });

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data'    => [
                    'acctuniqueid'      => $this->testAcctUniqueId,
                    'router_session_id' => '*1A',
                    'username'          => $this->testUsername,
                    'client_ip'         => '10.10.10.50',
                ],
            ]);

        // Critical verification: radacct.acctstoptime must NOT be fabricated by PHP
        $radacctRow = DB::connection('radius')->table('radacct')
            ->where('acctuniqueid', $this->testAcctUniqueId)
            ->first();

        $this->assertNotNull($radacctRow);
        $this->assertNull($radacctRow->acctstoptime, 'Application must NOT fabricate an accounting stop in radacct');
    }

    public function test_concurrent_sessions_disconnects_only_matching_session(): void
    {
        $mockClient = Mockery::mock(Client::class);
        $removedIds = [];

        // Return two concurrent sessions for the same user with different IPs and MACs
        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/print')))
            ->andReturnSelf();

        $mockClient->shouldReceive('read')
            ->andReturnUsing(function () use (&$removedIds) {
                // If checking safety of specific ID in disconnect()
                return [
                    [
                        '.id'       => '*1A',
                        'name'      => $this->testUsername,
                        'service'   => 'pppoe',
                        'caller-id' => 'AA:BB:CC:DD:EE:01', // Matches target session
                        'address'   => '10.10.10.50',
                        'uptime'    => '1h',
                    ],
                    [
                        '.id'       => '*2B',
                        'name'      => $this->testUsername,
                        'service'   => 'pppoe',
                        'caller-id' => 'AA:BB:CC:DD:EE:02', // Sibling concurrent session
                        'address'   => '10.10.10.51',
                        'uptime'    => '15m',
                    ],
                ];
            });

        $mockClient->shouldReceive('query')
            ->with(Mockery::on(function ($q) use (&$removedIds) {
                if (str_contains($q->getEndpoint(), '/ppp/active/remove')) {
                    foreach ($q->getAttributes() as $attr) {
                        if (str_starts_with($attr, '=.id=')) {
                            $removedIds[] = substr($attr, 5);
                        }
                    }
                }
                return true;
            }))
            ->andReturnSelf();

        $this->app->bind(RouterOsClientFactory::class, function () use ($mockClient) {
            $factory = Mockery::mock(RouterOsClientFactory::class);
            $factory->shouldReceive('make')->andReturn($mockClient);
            return $factory;
        });

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data'    => [
                    'router_session_id' => '*1A',
                ],
            ]);

        $this->assertContains('*1A', $removedIds);
        $this->assertNotContains('*2B', $removedIds, 'Concurrent sibling session *2B must remain untouched');
    }

    public function test_cross_tenant_session_termination_rejected(): void
    {
        $otherTenant = Tenant::create([
            'uuid'   => (string) Str::uuid(),
            'name'   => 'Other Competitor ISP',
            'slug'   => 'other-tenant-' . uniqid(),
            'status' => 'active',
        ]);

        $otherUser = User::create([
            'name'     => 'Intruder Admin',
            'email'    => 'intruder_' . uniqid() . '@competitor.test',
            'password' => bcrypt('password123'),
        ]);

        TenantUser::create([
            'tenant_id' => $otherTenant->id,
            'user_id'   => $otherUser->id,
            'role'      => 'owner',
            'status'    => 'active',
        ]);

        $response = $this->actingAs($otherUser)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(404);
    }

    public function test_stale_or_nonexistent_acctuniqueid_returns_404(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => 'NON-EXISTENT-ID',
        ]);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_service_without_assigned_router_fails_closed(): void
    {
        $this->networkService->update(['router_id' => null]);

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_nas_ip_mismatch_fails_closed(): void
    {
        DB::connection('radius')->table('radacct')
            ->where('acctuniqueid', $this->testAcctUniqueId)
            ->update(['nasipaddress' => '10.200.200.1']);

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_routeros_communication_failure_returns_502_and_does_not_modify_radacct(): void
    {
        $mockClient = Mockery::mock(Client::class);
        $mockClient->shouldReceive('query')
            ->andThrow(new \RuntimeException('Connection timed out to 192.168.88.1:8728'));

        $this->app->bind(RouterOsClientFactory::class, function () use ($mockClient) {
            $factory = Mockery::mock(RouterOsClientFactory::class);
            $factory->shouldReceive('make')->andReturn($mockClient);
            return $factory;
        });

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(502)
            ->assertJson([
                'success' => false,
            ]);

        $radacctRow = DB::connection('radius')->table('radacct')
            ->where('acctuniqueid', $this->testAcctUniqueId)
            ->first();

        $this->assertNull($radacctRow->acctstoptime, 'radacct must remain unstopped on router communication failure');
    }

    public function test_ambiguous_live_sessions_fails_closed_with_409(): void
    {
        $mockClient = Mockery::mock(Client::class);

        // Multiple sessions with identical IP and MAC
        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/print')))
            ->andReturnSelf();

        $mockClient->shouldReceive('read')
            ->andReturn([
                [
                    '.id'       => '*1A',
                    'name'      => $this->testUsername,
                    'address'   => '10.10.10.50',
                    'caller-id' => 'AA:BB:CC:DD:EE:01',
                ],
                [
                    '.id'       => '*1B',
                    'name'      => $this->testUsername,
                    'address'   => '10.10.10.50',
                    'caller-id' => 'AA:BB:CC:DD:EE:01',
                ],
            ]);

        $this->app->bind(RouterOsClientFactory::class, function () use ($mockClient) {
            $factory = Mockery::mock(RouterOsClientFactory::class);
            $factory->shouldReceive('make')->andReturn($mockClient);
            return $factory;
        });

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(409)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_session_dropped_on_router_fails_closed_with_404_without_modifying_radacct(): void
    {
        $mockClient = Mockery::mock(Client::class);

        // Router reports no active sessions for this user
        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/print')))
            ->andReturnSelf();

        $mockClient->shouldReceive('read')
            ->andReturn([]);

        $this->app->bind(RouterOsClientFactory::class, function () use ($mockClient) {
            $factory = Mockery::mock(RouterOsClientFactory::class);
            $factory->shouldReceive('make')->andReturn($mockClient);
            return $factory;
        });

        $response = $this->actingAs($this->user)->postJson('/api/sessions/pppoe/terminate', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
            ]);

        $radacctRow = DB::connection('radius')->table('radacct')
            ->where('acctuniqueid', $this->testAcctUniqueId)
            ->first();

        $this->assertNull($radacctRow->acctstoptime, 'radacct must not be updated if session is missing from router');
    }

    public function test_legacy_endpoint_delegates_to_live_disconnect(): void
    {
        $mockClient = Mockery::mock(Client::class);

        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/print')))
            ->andReturnSelf();

        $mockClient->shouldReceive('read')
            ->andReturn([
                [
                    '.id'       => '*1A',
                    'name'      => $this->testUsername,
                    'address'   => '10.10.10.50',
                    'caller-id' => 'AA:BB:CC:DD:EE:01',
                ],
            ]);

        $mockClient->shouldReceive('query')
            ->with(Mockery::on(fn ($q) => str_contains($q->getEndpoint(), '/ppp/active/remove')))
            ->andReturnSelf();

        $this->app->bind(RouterOsClientFactory::class, function () use ($mockClient) {
            $factory = Mockery::mock(RouterOsClientFactory::class);
            $factory->shouldReceive('make')->andReturn($mockClient);
            return $factory;
        });

        // Test POST /api/pppoe/sessions/terminate-by-id
        $response = $this->actingAs($this->user)->postJson('/api/pppoe/sessions/terminate-by-id', [
            'acctuniqueid' => $this->testAcctUniqueId,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        $radacctRow = DB::connection('radius')->table('radacct')
            ->where('acctuniqueid', $this->testAcctUniqueId)
            ->first();

        $this->assertNull($radacctRow->acctstoptime, 'Legacy route must also not write synthetic accounting stop');
    }
}
