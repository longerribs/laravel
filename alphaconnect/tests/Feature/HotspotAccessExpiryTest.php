<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Tenant;
use App\Services\Radius\HotspotRadiusSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HotspotAccessExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Router $router;

    protected HotspotSite $site;

    protected Plan $plan;

    protected array $testRadiusUsernames = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Expiry Test ISP',
            'slug' => 'expiry-test-'.uniqid(),
            'status' => 'active',
        ]);

        $this->router = Router::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Core-Gateway-Expiry',
            'management_ip' => '192.168.88.1',
            'status' => 'online',
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'name' => 'Downtown Hotspot',
            'site_code' => 'DWTN-'.uniqid(),
            'hotspot_server_name' => 'hotspot1',
            'status' => 'active',
        ]);

        $this->plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '1 Hour Voucher Plan',
            'service_type' => 'hotspot',
            'price' => 20.00,
            'duration_hours' => 1,
            'status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        if (! empty($this->testRadiusUsernames)) {
            try {
                DB::connection('radius')->table('radcheck')->whereIn('username', $this->testRadiusUsernames)->delete();
                DB::connection('radius')->table('radreply')->whereIn('username', $this->testRadiusUsernames)->delete();
                DB::connection('radius')->table('radusergroup')->whereIn('username', $this->testRadiusUsernames)->delete();
            } catch (\Throwable) {
                // Ignore cleanup errors
            }
        }

        parent::tearDown();
    }

    protected function seedRadiusCredentials(string $username): void
    {
        $this->testRadiusUsernames[] = $username;

        DB::connection('radius')->table('radcheck')->updateOrInsert(
            ['username' => $username, 'attribute' => 'Cleartext-Password'],
            ['op' => ':=', 'value' => 'secret123']
        );

        DB::connection('radius')->table('radreply')->updateOrInsert(
            ['username' => $username, 'attribute' => 'Session-Timeout'],
            ['op' => ':=', 'value' => '3600']
        );

        DB::connection('radius')->table('radusergroup')->updateOrInsert(
            ['username' => $username],
            ['groupname' => 'plan_1', 'priority' => 1]
        );
    }

    public function test_expired_hotspot_access_is_marked_expired_and_radius_revoked(): void
    {
        $username = 'hs_exp_'.uniqid();
        $this->seedRadiusCredentials($username);

        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'HST-EXP01',
            'name' => 'Expired User',
            'phone' => '254711999001',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'plan_id' => $this->plan->id,
            'username' => $username,
            'msisdn' => '254711999001',
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => Carbon::now()->subHours(2),
            'expires_at' => Carbon::now()->subHour(), // Due 1 hour ago
        ]);

        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('expired', $access->status);

        // Assert FreeRADIUS credentials were wiped
        $this->assertDatabaseMissing('radcheck', ['username' => $username], 'radius');
        $this->assertDatabaseMissing('radreply', ['username' => $username], 'radius');
        $this->assertDatabaseMissing('radusergroup', ['username' => $username], 'radius');
    }

    public function test_unexpired_hotspot_access_remains_active_and_radius_intact(): void
    {
        $username = 'hs_act_'.uniqid();
        $this->seedRadiusCredentials($username);

        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'HST-ACT01',
            'name' => 'Active User',
            'phone' => '254711999002',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'plan_id' => $this->plan->id,
            'username' => $username,
            'msisdn' => '254711999002',
            'access_type' => 'voucher',
            'status' => 'active',
            'starts_at' => Carbon::now()->subMinutes(10),
            'expires_at' => Carbon::now()->addMinutes(50), // 50 mins in future
        ]);

        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('active', $access->status);

        // Assert FreeRADIUS credentials remain untouched
        $this->assertDatabaseHas('radcheck', ['username' => $username], 'radius');
        $this->assertDatabaseHas('radreply', ['username' => $username], 'radius');
        $this->assertDatabaseHas('radusergroup', ['username' => $username], 'radius');
    }

    public function test_perpetual_access_without_expiry_remains_active(): void
    {
        $username = 'hs_perp_'.uniqid();
        $this->seedRadiusCredentials($username);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'username' => $username,
            'access_type' => 'manual',
            'status' => 'active',
            'starts_at' => Carbon::now()->subDays(5),
            'expires_at' => null, // No expiration
        ]);

        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('active', $access->status);
        $this->assertDatabaseHas('radcheck', ['username' => $username], 'radius');
    }

    public function test_reconcile_expiry_is_idempotent_across_multiple_runs(): void
    {
        $username = 'hs_idem_'.uniqid();
        $this->seedRadiusCredentials($username);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'username' => $username,
            'access_type' => 'voucher',
            'status' => 'active',
            'starts_at' => Carbon::now()->subHours(2),
            'expires_at' => Carbon::now()->subMinutes(30),
        ]);

        // First run expires the record
        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('expired', $access->status);
        $this->assertDatabaseMissing('radcheck', ['username' => $username], 'radius');

        // Second run re-evaluates without error and leaves status as expired
        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('expired', $access->status);
    }

    public function test_radius_failure_flags_pending_revocation_and_subsequent_run_retries_successfully(): void
    {
        $username = 'hs_retry_'.uniqid();
        $this->testRadiusUsernames[] = $username;

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'username' => $username,
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => Carbon::now()->subHours(3),
            'expires_at' => Carbon::now()->subHours(2),
        ]);

        // Mock HotspotRadiusSyncService to simulate a temporary RADIUS failure on first run
        $syncMock = $this->mock(HotspotRadiusSyncService::class);
        $syncMock->shouldReceive('deactivateAccess')
            ->once()
            ->andReturnUsing(function ($access) {
                // Simulate failure and record metadata
                $access->meta = json_encode([
                    'radius_revocation_pending' => true,
                    'revocation_error' => 'Connection timeout to FreeRADIUS 3306',
                ]);
                $access->save();

                return false;
            });

        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('expired', $access->status);
        $meta = json_decode($access->meta, true);
        $this->assertTrue($meta['radius_revocation_pending'] ?? false);
        $this->assertStringContainsString('Connection timeout', $meta['revocation_error'] ?? '');

        // Second run: RADIUS is healthy; real service runs and clears failure flags
        $this->app->forgetInstance(HotspotRadiusSyncService::class);

        $this->seedRadiusCredentials($username);

        $this->artisan('hotspot:reconcile')
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('expired', $access->status);
        $metaAfter = json_decode($access->meta, true);
        $this->assertArrayNotHasKey('radius_revocation_pending', $metaAfter ?: []);
        $this->assertDatabaseMissing('radcheck', ['username' => $username], 'radius');
    }

    public function test_tenant_scoping_only_expires_target_tenant(): void
    {
        $otherTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Other Tenant ISP',
            'slug' => 'other-tenant-'.uniqid(),
            'status' => 'active',
        ]);

        $usernameA = 'hs_tenA_'.uniqid();
        $usernameB = 'hs_tenB_'.uniqid();
        $this->seedRadiusCredentials($usernameA);
        $this->seedRadiusCredentials($usernameB);

        $accessA = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => $usernameA,
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => Carbon::now()->subHours(2),
            'expires_at' => Carbon::now()->subMinutes(10),
        ]);

        $accessB = HotspotAccess::create([
            'tenant_id' => $otherTenant->id,
            'username' => $usernameB,
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => Carbon::now()->subHours(2),
            'expires_at' => Carbon::now()->subMinutes(10),
        ]);

        // Run reconcile scoped exclusively to tenant A
        $this->artisan('hotspot:reconcile', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);

        $accessA->refresh();
        $accessB->refresh();

        $this->assertSame('expired', $accessA->status);
        $this->assertSame('active', $accessB->status); // Untouched

        $this->assertDatabaseMissing('radcheck', ['username' => $usernameA], 'radius');
        $this->assertDatabaseHas('radcheck', ['username' => $usernameB], 'radius');
    }

    public function test_dry_run_option_simulates_without_persisting_changes(): void
    {
        $username = 'hs_dry_'.uniqid();
        $this->seedRadiusCredentials($username);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => $username,
            'access_type' => 'voucher',
            'status' => 'active',
            'starts_at' => Carbon::now()->subHours(2),
            'expires_at' => Carbon::now()->subMinutes(20),
        ]);

        $this->artisan('hotspot:reconcile', ['--dry-run' => true])
            ->assertExitCode(0);

        $access->refresh();
        $this->assertSame('active', $access->status);
        $this->assertDatabaseHas('radcheck', ['username' => $username], 'radius');
    }
}
