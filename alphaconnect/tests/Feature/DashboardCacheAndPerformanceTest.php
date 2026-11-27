<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\Dashboard\DashboardCacheService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardCacheAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(DashboardCacheService::class)->clearAll();
    }

    protected function tearDown(): void
    {
        app(DashboardCacheService::class)->clearAll();
        parent::tearDown();
    }

    private function createTenantWithUserAndCustomer(): array
    {
        $tenant = Tenant::create([
            'uuid' => 'tenant-perf-' . uniqid(),
            'name' => 'Performance Test ISP',
            'slug' => 'perf-test-' . uniqid(),
            'account_number' => 'ACC-PERF-' . uniqid(),
            'email' => 'admin+' . uniqid() . '@perfisp.test',
            'phone' => '+254700' . rand(100000, 999999),
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        $user = User::factory()->create();

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Subscriber ' . uniqid(),
            'phone' => '+254711' . rand(100000, 999999),
            'account_number' => 'ACC-SUB-' . uniqid(),
            'status' => 'active',
            'connection_type' => 'pppoe',
        ]);

        return [$tenant, $user, $customer];
    }

    #[Test]
    public function it_creates_json_cache_snapshot_on_first_dashboard_visit(): void
    {
        [$tenant, $user, $customer] = $this->createTenantWithUserAndCustomer();

        Payment::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'amount' => 2500.00,
            'status' => 'completed',
            'payment_method' => 'mpesa',
            'transaction_ref' => 'TXN-PERF-01',
            'created_at' => Carbon::now(),
        ]);

        $cacheService = app(DashboardCacheService::class);
        $cacheFile = $cacheService->getCacheFilePath($tenant->id, 'active');

        // File should not exist before request
        $this->assertFileDoesNotExist($cacheFile);

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();

        // Snapshot file must now exist
        $this->assertFileExists($cacheFile);

        $cachedData = $cacheService->get($tenant->id, 'active');
        $this->assertNotNull($cachedData);
        $this->assertEquals(2500.0, (float) $cachedData['stats']['monthly_revenue']);
        $this->assertEquals(1, $cachedData['stats']['active_customers']);
    }

    #[Test]
    public function it_invalidates_cache_when_payment_is_saved(): void
    {
        [$tenant, $user, $customer] = $this->createTenantWithUserAndCustomer();

        $cacheService = app(DashboardCacheService::class);
        $cacheFile = $cacheService->getCacheFilePath($tenant->id, 'active');

        $this->actingAs($user)->get(route('dashboard'));
        $this->assertFileExists($cacheFile);

        // Record a new payment
        Payment::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'amount' => 5000.00,
            'status' => 'completed',
            'payment_method' => 'mpesa',
            'transaction_ref' => 'TXN-NEW-02',
            'created_at' => Carbon::now(),
        ]);

        // Observer should have purged the snapshot
        $this->assertFileDoesNotExist($cacheFile);

        // Next visit rebuilds with updated revenue
        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();
        $this->assertFileExists($cacheFile);

        $cachedData = $cacheService->get($tenant->id, 'active');
        $this->assertEquals(5000.0, (float) $cachedData['stats']['monthly_revenue']);
    }

    #[Test]
    public function it_isolates_cache_between_different_tenants(): void
    {
        [$tenantA, $userA, $customerA] = $this->createTenantWithUserAndCustomer();
        [$tenantB, $userB, $customerB] = $this->createTenantWithUserAndCustomer();

        $cacheService = app(DashboardCacheService::class);

        Payment::create([
            'tenant_id' => $tenantA->id,
            'customer_id' => $customerA->id,
            'amount' => 1000.00,
            'status' => 'completed',
            'payment_method' => 'mpesa',
            'transaction_ref' => 'TXN-A-01',
            'created_at' => Carbon::now(),
        ]);

        Payment::create([
            'tenant_id' => $tenantB->id,
            'customer_id' => $customerB->id,
            'amount' => 9000.00,
            'status' => 'completed',
            'payment_method' => 'mpesa',
            'transaction_ref' => 'TXN-B-01',
            'created_at' => Carbon::now(),
        ]);

        $this->actingAs($userA)->get(route('dashboard'));
        $this->actingAs($userB)->get(route('dashboard'));

        $cacheA = $cacheService->get($tenantA->id, 'active');
        $cacheB = $cacheService->get($tenantB->id, 'active');

        $this->assertEquals(1000.0, (float) $cacheA['stats']['monthly_revenue']);
        $this->assertEquals(9000.0, (float) $cacheB['stats']['monthly_revenue']);

        // Invalidate A does not affect B
        $cacheService->invalidateTenant($tenantA->id);
        $this->assertNull($cacheService->get($tenantA->id, 'active'));
        $this->assertNotNull($cacheService->get($tenantB->id, 'active'));
    }
}
