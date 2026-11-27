<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\HotspotVoucher;
use App\Models\NetworkService;
use App\Models\Plan;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RouterOs\HotspotSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ActiveSessionsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected Router $router;

    protected HotspotSite $site;

    protected Plan $hotspotPlan;

    protected Plan $pppoePlan;

    protected string $testAcctUniqueId;

    protected string $testPppoeUsername;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Visibility Test ISP',
            'slug' => 'visibility-test-'.uniqid(),
            'status' => 'active',
        ]);

        $this->user = User::create([
            'name' => 'Visibility Operator',
            'email' => 'vis_op_'.uniqid().'@alphaconnect.test',
            'password' => bcrypt('password123'),
        ]);

        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->router = Router::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Core-Gateway-Vis',
            'ip_address' => '192.168.88.1',
            'status' => 'online',
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'name' => 'Central Plaza Wi-Fi',
            'site_code' => 'PLAZA-'.rand(100, 999),
            'slug' => 'central-plaza-'.uniqid(),
        ]);

        $this->hotspotPlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Daily 2GB Voucher Plan',
            'code' => 'VOUCH-DAILY-'.rand(100, 999),
            'price' => 50.00,
            'currency' => 'KES',
            'access_type' => 'hotspot',
            'status' => 'active',
        ]);

        $this->pppoePlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Home Fiber 20M',
            'code' => 'PPP-20M-'.rand(100, 999),
            'price' => 2500.00,
            'currency' => 'KES',
            'access_type' => 'pppoe',
            'status' => 'active',
        ]);

        $this->testPppoeUsername = 'vis_pppoe_'.uniqid();
        $this->testAcctUniqueId = 'VIS-RAD-'.strtoupper(Str::random(12));

        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'ACC-'.rand(1000, 9999),
            'name' => 'Alice Subscriber',
            'phone' => '+254712345678',
            'status' => 'active',
            'connection_type' => 'pppoe',
        ]);

        $subscription = Subscription::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id' => $this->pppoePlan->id,
            'status' => 'active',
            'starts_at' => now()->subDays(10),
            'expires_at' => now()->addDays(20),
        ]);

        $netService = NetworkService::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'router_id' => $this->router->id,
            'access_type' => 'pppoe',
            'status' => 'active',
        ]);

        RadiusIdentity::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'network_service_id' => $netService->id,
            'username' => $this->testPppoeUsername,
            'status' => 'active',
        ]);

        // Insert active PPPoE session in FreeRADIUS radacct (acctstoptime IS NULL)
        DB::connection('radius')->table('radacct')->where('acctuniqueid', $this->testAcctUniqueId)->delete();
        DB::connection('radius')->table('radacct')->insert([
            'acctuniqueid' => $this->testAcctUniqueId,
            'acctsessionid' => strtolower(Str::random(8)),
            'username' => $this->testPppoeUsername,
            'realm' => '',
            'nasipaddress' => '192.168.88.1',
            'nasportid' => 'pppoe-test',
            'nasporttype' => 'Virtual',
            'acctstarttime' => now()->subMinutes(45),
            'acctstoptime' => null, // active
            'acctsessiontime' => 2700,
            'acctauthentic' => 'RADIUS',
            'acctinputoctets' => 52428800,  // 50 MB
            'acctoutputoctets' => 104857600, // 100 MB
            'calledstationid' => 'pppoe-server',
            'callingstationid' => '00:11:22:33:44:55',
            'servicetype' => 'Framed-User',
            'framedprotocol' => 'PPP',
            'framedipaddress' => '100.64.10.15',
        ]);
    }

    protected function tearDown(): void
    {
        DB::connection('radius')->table('radacct')->where('acctuniqueid', $this->testAcctUniqueId)->delete();
        parent::tearDown();
    }

    public function test_default_type_is_live_and_excludes_offline_vouchers(): void
    {
        // 1. Create offline voucher entitlement (no RouterOS active session)
        $offlineVoucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->hotspotPlan->id,
            'router_id' => $this->router->id,
            'code' => 'VOUCH-OFFLINE-99',
            'price' => 50.00,
            'status' => 'used',
        ]);

        HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->hotspotPlan->id,
            'voucher_id' => $offlineVoucher->id,
            'username' => 'VOUCH-OFFLINE-99',
            'access_type' => 'voucher',
            'status' => 'active',
            'starts_at' => now()->subHour(),
            'expires_at' => now()->addHours(23),
        ]);

        // Mock HotspotSessionService returning no live hotspot sessions
        $mockHotspot = Mockery::mock(HotspotSessionService::class);
        $mockHotspot->shouldReceive('list')->andReturn([]);
        $this->app->instance(HotspotSessionService::class, $mockHotspot);

        // GET /api/sessions/active (no query param defaults to type=live)
        $response = $this->actingAs($this->user)->getJson('/api/sessions/active');

        $response->assertOk();
        $data = $response->json();

        // live_total must equal 1 (only the live PPPoE subscriber), NOT 2!
        $this->assertEquals(1, $data['live_total']);
        $this->assertEquals(1, $data['pppoe_count']);
        $this->assertEquals(0, $data['hotspot_count']);
        $this->assertEquals(1, $data['voucher_count']);
        $this->assertEquals(0, $data['voucher_connected_count']);
        $this->assertEquals(1, $data['voucher_offline_count']);

        // The sessions returned by default (type=live) must only have is_live = true
        $this->assertCount(1, $data['sessions']);
        $this->assertEquals($this->testPppoeUsername, $data['sessions'][0]['username']);
        $this->assertTrue($data['sessions'][0]['is_live']);
    }

    public function test_offline_vouchers_emit_null_telemetry_bytes_instead_of_false_zero(): void
    {
        $offlineVoucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->hotspotPlan->id,
            'router_id' => $this->router->id,
            'code' => 'VOUCH-DORMANT-42',
            'price' => 50.00,
            'status' => 'used',
        ]);

        HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->hotspotPlan->id,
            'voucher_id' => $offlineVoucher->id,
            'username' => 'VOUCH-DORMANT-42',
            'access_type' => 'voucher',
            'status' => 'active',
            'starts_at' => now()->subMinutes(30),
            'expires_at' => now()->addHours(5),
        ]);

        $mockHotspot = Mockery::mock(HotspotSessionService::class);
        $mockHotspot->shouldReceive('list')->andReturn([]);
        $this->app->instance(HotspotSessionService::class, $mockHotspot);

        // Fetch voucher list explicitly
        $response = $this->actingAs($this->user)->getJson('/api/sessions/active?type=voucher');

        $response->assertOk();
        $voucherSession = collect($response->json('sessions'))
            ->firstWhere('username', 'VOUCH-DORMANT-42');

        $this->assertNotNull($voucherSession);
        $this->assertFalse($voucherSession['is_live']);
        $this->assertEquals('not_connected', $voucherSession['connection_status']);
        $this->assertEquals('entitlement', $voucherSession['session_source']);
        $this->assertNull($voucherSession['bytes_uploaded']);
        $this->assertNull($voucherSession['bytes_downloaded']);
        $this->assertNull($voucherSession['mb_uploaded']);
        $this->assertNull($voucherSession['mb_downloaded']);
        $this->assertNull($voucherSession['duration_seconds']);
        $this->assertFalse($voucherSession['can_terminate']);
    }

    public function test_active_routeros_session_matched_to_voucher_is_marked_live_and_deduplicated(): void
    {
        $activeVoucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->hotspotPlan->id,
            'router_id' => $this->router->id,
            'code' => 'VOUCH-LIVE-77',
            'price' => 50.00,
            'status' => 'used',
        ]);

        HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->hotspotPlan->id,
            'voucher_id' => $activeVoucher->id,
            'username' => 'VOUCH-LIVE-77',
            'access_type' => 'voucher',
            'status' => 'active',
            'starts_at' => now()->subMinutes(15),
            'expires_at' => now()->addHours(6),
        ]);

        // Mock HotspotSessionService returning a live RouterOS session for VOUCH-LIVE-77
        $mockHotspot = Mockery::mock(HotspotSessionService::class);
        $mockHotspot->shouldReceive('list')->andReturn([
            [
                '.id' => '*F1',
                'user' => 'VOUCH-LIVE-77',
                'address' => '192.168.88.50',
                'mac-address' => 'AA:BB:CC:DD:EE:FF',
                'bytes-in' => 1234567,
                'bytes-out' => 7654321,
                'uptime' => '15m20s',
            ],
            [
                '.id' => '*F2',
                'user' => 'regular-hotspot-user',
                'address' => '192.168.88.51',
                'mac-address' => '11:22:33:44:55:66',
                'bytes-in' => 500000,
                'bytes-out' => 1500000,
                'uptime' => '5m',
            ],
        ]);
        $this->app->instance(HotspotSessionService::class, $mockHotspot);

        $response = $this->actingAs($this->user)->getJson('/api/sessions/active?type=live');

        $response->assertOk();
        $data = $response->json();

        // 1 PPPoE + 1 regular Hotspot + 1 Live Voucher = 3 live connections!
        $this->assertEquals(3, $data['live_total']);
        $this->assertEquals(1, $data['pppoe_count']);
        $this->assertEquals(1, $data['hotspot_count']); // regular user
        $this->assertEquals(1, $data['voucher_count']);
        $this->assertEquals(1, $data['voucher_connected_count']);
        $this->assertEquals(0, $data['voucher_offline_count']);

        // Check deduplication: VOUCH-LIVE-77 should appear exactly ONCE
        $vouchMatches = collect($data['sessions'])->where('username', 'VOUCH-LIVE-77');
        $this->assertCount(1, $vouchMatches);

        $liveVoucher = $vouchMatches->first();
        $this->assertTrue($liveVoucher['is_live']);
        $this->assertEquals('connected', $liveVoucher['connection_status']);
        $this->assertEquals('routeros_hotspot', $liveVoucher['session_source']);
        $this->assertEquals(1234567, $liveVoucher['bytes_uploaded']);
        $this->assertEquals(7654321, $liveVoucher['bytes_downloaded']);
        $this->assertEquals('192.168.88.50', $liveVoucher['client_ip']);
        $this->assertEquals('AA:BB:CC:DD:EE:FF', $liveVoucher['client_mac']);
        $this->assertTrue($liveVoucher['can_terminate']);
    }

    public function test_type_filters_properly_isolate_subsets(): void
    {
        $mockHotspot = Mockery::mock(HotspotSessionService::class);
        $mockHotspot->shouldReceive('list')->andReturn([
            [
                '.id' => '*F99',
                'user' => 'hotspot_only_user',
                'address' => '192.168.88.99',
                'mac-address' => 'CC:DD:EE:FF:00:11',
                'bytes-in' => 1000,
                'bytes-out' => 2000,
                'uptime' => '1m',
            ],
        ]);
        $this->app->instance(HotspotSessionService::class, $mockHotspot);

        // Filter type=pppoe
        $pppoeResp = $this->actingAs($this->user)->getJson('/api/sessions/active?type=pppoe');
        $pppoeResp->assertOk();
        $this->assertNotEmpty($pppoeResp->json('sessions'));
        foreach ($pppoeResp->json('sessions') as $s) {
            $this->assertEquals('pppoe', $s['access_type']);
        }

        // Filter type=hotspot
        $hotspotResp = $this->actingAs($this->user)->getJson('/api/sessions/active?type=hotspot');
        $hotspotResp->assertOk();
        $this->assertNotEmpty($hotspotResp->json('sessions'));
        foreach ($hotspotResp->json('sessions') as $s) {
            $this->assertEquals('hotspot', $s['access_type']);
        }
    }

    public function test_hotspot_mpesa_access_is_included_and_cross_matched_to_routeros(): void
    {
        // 1. Offline M-Pesa user (paid STK push, but phone is not currently connected to hotspot)
        HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->hotspotPlan->id,
            'username' => 'hs_test_mpesa_offline',
            'msisdn' => '254700112233',
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => now()->subHour(),
            'expires_at' => now()->addHours(11),
        ]);

        // 2. Live M-Pesa user (connected and browsing on RouterOS)
        HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->hotspotPlan->id,
            'username' => 'hs_test_mpesa_live',
            'msisdn' => '254799887766',
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => now()->subMinutes(20),
            'expires_at' => now()->addHours(5),
        ]);

        // Mock HotspotSessionService returning a live session with phone number or username
        $mockHotspot = Mockery::mock(HotspotSessionService::class);
        $mockHotspot->shouldReceive('list')->andReturn([
            [
                '.id' => '*M10',
                'user' => '254799887766',
                'address' => '192.168.88.88',
                'mac-address' => 'EE:FF:AA:BB:CC:DD',
                'bytes-in' => 4500000,
                'bytes-out' => 12000000,
                'uptime' => '20m',
            ],
        ]);
        $this->app->instance(HotspotSessionService::class, $mockHotspot);

        // Fetch live sessions
        $response = $this->actingAs($this->user)->getJson('/api/sessions/active?type=live');
        $response->assertOk();
        $data = $response->json();

        // 1 PPPoE + 1 Live M-Pesa = 2 live connections
        $this->assertEquals(2, $data['live_total']);
        $this->assertEquals(2, $data['mpesa_count']);
        $this->assertEquals(1, $data['mpesa_connected_count']);
        $this->assertEquals(1, $data['mpesa_offline_count']);

        // Check the live M-Pesa session in results
        $liveMpesa = collect($data['sessions'])->firstWhere('msisdn', '254799887766');
        $this->assertNotNull($liveMpesa);
        $this->assertTrue($liveMpesa['is_live']);
        $this->assertEquals('mpesa', $liveMpesa['access_type']);
        $this->assertEquals('connected', $liveMpesa['connection_status']);
        $this->assertEquals('routeros_hotspot', $liveMpesa['session_source']);
        $this->assertEquals('192.168.88.88', $liveMpesa['client_ip']);
        $this->assertEquals(4500000, $liveMpesa['bytes_uploaded']);
        $this->assertEquals(12000000, $liveMpesa['bytes_downloaded']);
        $this->assertTrue($liveMpesa['can_terminate']);

        // Query explicit type=mpesa filter
        $mpesaOnlyResp = $this->actingAs($this->user)->getJson('/api/sessions/active?type=mpesa');
        $mpesaOnlyResp->assertOk();
        $mpesaSessions = $mpesaOnlyResp->json('sessions');
        $this->assertCount(2, $mpesaSessions);
        foreach ($mpesaSessions as $s) {
            $this->assertEquals('mpesa', $s['access_type']);
        }
    }
}
