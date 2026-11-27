<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Tenant;
use App\Services\Hotspot\AccessActivationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StableHotspotIdentityTest extends TestCase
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
            'name' => 'Stable Identity ISP',
            'slug' => 'identity-isp-'.uniqid(),
            'status' => 'active',
        ]);

        $this->router = Router::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Gateway-Identity',
            'management_ip' => '192.168.88.1',
            'status' => 'online',
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'name' => 'Campus Hotspot',
            'site_code' => 'CAMPUS-'.uniqid(),
            'hotspot_server_name' => 'hotspot1',
            'status' => 'active',
        ]);

        $this->plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '2 Hour Student Pass',
            'service_type' => 'hotspot',
            'price' => 30.00,
            'duration_hours' => 2,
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

    public function test_simple_memorable_username_is_generated_on_customer_creation(): void
    {
        // 1. With human name
        $username1 = Customer::generateSimpleUsername('Alice Mumbi', '254711998877', $this->tenant->id);
        $this->assertSame('alice_8877', $username1);

        Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'HST-001',
            'username' => $username1,
            'name' => 'Alice Mumbi',
            'phone' => '254711998877',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        // 2. Collision handling in same tenant
        $username2 = Customer::generateSimpleUsername('Alice Wanjiku', '254722998877', $this->tenant->id);
        $this->assertSame('alice_8877_1', $username2);

        // 3. Generic name fallback
        $username3 = Customer::generateSimpleUsername('Hotspot User 5544', '254700115544', $this->tenant->id);
        $this->assertSame('user_5544', $username3);
    }

    public function test_dual_key_quick_connect_authenticates_via_phone_and_via_username(): void
    {
        $phone = '254712345678';
        $username = 'alice_5678';
        $this->testRadiusUsernames[] = $username;

        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'HST-ALICE99',
            'username' => $username,
            'name' => 'Alice Test',
            'phone' => $phone,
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
            'msisdn' => $phone,
            'access_type' => 'mpesa',
            'status' => 'active',
            'starts_at' => Carbon::now()->subMinutes(10),
            'expires_at' => Carbon::now()->addHours(2), // Active
        ]);

        // Key 1: Reconnect via standard local phone format (0712345678)
        $responsePhone = $this->postJson(route('hotspot.quick_connect'), [
            'phone_or_account' => '0712345678',
            'site_code' => $this->site->site_code,
        ]);
        $responsePhone->assertOk();
        $responsePhone->assertJson([
            'success' => true,
        ]);

        // Key 2: Reconnect via Simple Username ('alice_5678')
        $responseUsername = $this->postJson(route('hotspot.quick_connect'), [
            'phone_or_account' => 'alice_5678',
            'site_code' => $this->site->site_code,
        ]);
        $responseUsername->assertOk();
        $responseUsername->assertJson([
            'success' => true,
        ]);

        // Key 3: Reconnect via Account Number ('HST-ALICE99')
        $responseAccount = $this->postJson(route('hotspot.quick_connect'), [
            'phone_or_account' => 'HST-ALICE99',
            'site_code' => $this->site->site_code,
        ]);
        $responseAccount->assertOk();
        $responseAccount->assertJson([
            'success' => true,
        ]);
    }

    public function test_hotspot_access_and_freeradius_use_stable_username_across_multiple_purchases(): void
    {
        $phone = '254799001122';
        $username = 'brian_1122';
        $this->testRadiusUsernames[] = $username;

        $customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'HST-BRIAN11',
            'username' => $username,
            'name' => 'Brian Omondi',
            'phone' => $phone,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $activationService = app(AccessActivationService::class);

        // Purchase #1
        $access1 = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'plan_id' => $this->plan->id,
            'username' => $customer->username,
            'msisdn' => $phone,
            'access_type' => 'mpesa',
            'status' => 'pending',
            'starts_at' => Carbon::now(),
            'expires_at' => Carbon::now()->addHours(1),
        ]);

        $activationService->activate($access1);
        $access1->refresh();

        $this->assertSame($username, $access1->username);
        $this->assertDatabaseHas('radcheck', ['username' => $username], 'radius');

        // Set Purchase #1 past its expiration timestamp
        $access1->status = 'active';
        $access1->expires_at = Carbon::now()->subMinute();
        $access1->save();

        // Expire command revokes FreeRADIUS and marks status as expired
        $this->artisan('hotspot:reconcile')->assertExitCode(0);
        $access1->refresh();
        $this->assertSame('expired', $access1->status);
        $this->assertDatabaseMissing('radcheck', ['username' => $username], 'radius');

        // Purchase #2 for the SAME customer
        $access2 = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'plan_id' => $this->plan->id,
            'username' => $customer->username, // Same stable username
            'msisdn' => $phone,
            'access_type' => 'mpesa',
            'status' => 'pending',
            'starts_at' => Carbon::now(),
            'expires_at' => Carbon::now()->addHours(2),
        ]);

        $activationService->activate($access2);
        $access2->refresh();

        // Must reuse the exact same stable username in both DB and FreeRADIUS
        $this->assertSame($username, $access2->username);
        $this->assertSame($access1->username, $access2->username);
        $this->assertDatabaseHas('radcheck', ['username' => $username], 'radius');
    }

    public function test_tenant_scoping_prevents_username_cross_tenant_collision(): void
    {
        $tenant2 = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Second ISP',
            'slug' => 'second-isp-'.uniqid(),
            'status' => 'active',
        ]);

        // Same username in two different tenants
        $customerA = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'HST-AAA01',
            'username' => 'simon_9900',
            'name' => 'Simon Tenant A',
            'phone' => '254700009900',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $customerB = Customer::create([
            'tenant_id' => $tenant2->id,
            'account_number' => 'HST-BBB01',
            'username' => 'simon_9900',
            'name' => 'Simon Tenant B',
            'phone' => '254711119900',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $this->assertSame('simon_9900', $customerA->username);
        $this->assertSame('simon_9900', $customerB->username);
        $this->assertNotSame($customerA->tenant_id, $customerB->tenant_id);
    }
}
