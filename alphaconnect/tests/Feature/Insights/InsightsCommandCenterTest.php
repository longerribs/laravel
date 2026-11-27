<?php

namespace Tests\Feature\Insights;

use App\Models\Customer;
use App\Models\InsightsTarget;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InsightsCommandCenterTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid'           => 'tenant-insights-test',
            'name'           => 'AlphaConnect Insights ISP',
            'slug'           => 'alphaconnect-insights-isp',
            'account_number' => 'INS-001',
            'status'         => 'active',
            'timezone'       => 'Africa/Nairobi',
            'currency'       => 'KES',
        ]);

        $this->user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id'   => $this->user->id,
            'role'      => 'admin',
            'status'    => 'active',
        ]);
    }

    #[Test]
    public function it_renders_insights_dashboard_page_with_full_contract_payload(): void
    {
        $response = $this->actingAs($this->user)->get(route('insights.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Insights/Index')
            ->has('kpiSummary')
            ->has('targets')
            ->has('paymentTrends')
            ->has('topPackages')
            ->has('topCustomers')
            ->has('revenueMix')
            ->has('paymentMethods')
            ->has('subscribersBreakdown')
            ->has('networkTelemetry')
            ->has('routerPerformance')
            ->has('routersList')
            ->has('filters')
            ->has('tenant')
            ->where('filters.period', 'monthly')
            ->where('filters.service', 'all')
        );
    }

    #[Test]
    public function it_returns_json_contract_when_requested_via_api(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson(route('insights.index', ['period' => 'weekly', 'service' => 'hotspot']));

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'kpiSummary',
            'targets' => ['revenue', 'subscribers'],
            'paymentTrends' => ['current', 'previous', 'growth_delta'],
            'topPackages',
            'topCustomers',
            'revenueMix',
            'paymentMethods',
            'subscribersBreakdown',
            'networkTelemetry',
            'routerPerformance',
            'routersList',
            'filters',
            'tenant',
        ]);
    }

    #[Test]
    public function it_persists_monthly_targets_for_tenant(): void
    {
        $payload = [
            'year' => 2026,
            'month' => 10,
            'target_revenue' => 500000.00,
            'target_subscribers' => 150,
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('insights.targets.store'), $payload);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertDatabaseHas('tenant_insights_targets', [
            'tenant_id' => $this->tenant->id,
            'year' => 2026,
            'month' => 10,
            'target_revenue' => 500000.00,
            'target_subscribers' => 150,
        ]);
    }

    #[Test]
    public function it_streams_csv_export_properly(): void
    {
        $response = $this->actingAs($this->user)
            ->get(route('insights.export', ['period' => 'monthly']));

        $response->assertOk();
        $this->assertStringStartsWith('text/csv', strtolower($response->headers->get('content-type')));
        $this->assertStringContainsString('attachment; filename=insights-', $response->headers->get('content-disposition'));
    }

    #[Test]
    public function it_maintains_retention_route_completely_untouched(): void
    {
        $response = $this->actingAs($this->user)->get(route('analytics.retention'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Analytics/Index')
            ->has('retentionData')
        );
    }

    #[Test]
    public function it_isolates_targets_between_tenants(): void
    {
        // Tenant A
        InsightsTarget::create([
            'tenant_id' => $this->tenant->id,
            'year' => 2026,
            'month' => 10,
            'target_revenue' => 100000,
            'target_subscribers' => 50,
        ]);

        // Tenant B
        $tenantB = Tenant::create([
            'uuid'           => 'tenant-b-insights',
            'name'           => 'Tenant B ISP',
            'slug'           => 'tenant-b-isp',
            'account_number' => 'INS-002',
            'status'         => 'active',
        ]);
        $userB = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenantB->id,
            'user_id'   => $userB->id,
            'role'      => 'admin',
            'status'    => 'active',
        ]);

        $responseB = $this->actingAs($userB)->getJson(route('insights.index'));
        $responseB->assertOk();

        // Tenant B should not see Tenant A's target (default 0 for unconfigured)
        $targetB = $responseB->json('targets.revenue.target');
        $this->assertEquals(0, $targetB);

        // Verify Tenant A sees their configured target
        $responseA = $this->actingAs($this->user)->getJson(route('insights.index'));
        $responseA->assertOk();
        $this->assertEquals(100000, $responseA->json('targets.revenue.target'));
    }

    #[Test]
    public function it_filters_by_all_duration_periods_successfully(): void
    {
        $durations = ['daily', 'weekly', 'monthly', 'yearly', 'last_year'];

        foreach ($durations as $duration) {
            $response = $this->actingAs($this->user)
                ->getJson(route('insights.index', ['period' => $duration]));

            $response->assertOk();
            $this->assertEquals($duration, $response->json('filters.period'));
            $this->assertIsArray($response->json('paymentTrends.current'));
        }
    }

    #[Test]
    public function it_filters_by_custom_date_range_successfully(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('insights.index', [
            'period' => 'custom',
            'start_date' => '2026-08-01',
            'end_date' => '2026-08-25',
        ]));

        $response->assertOk();
        $this->assertEquals('custom', $response->json('filters.period'));
        $this->assertEquals('2026-08-01', $response->json('filters.start_date'));
        $this->assertEquals('2026-08-25', $response->json('filters.end_date'));
        $this->assertIsArray($response->json('paymentTrends.current'));
    }

    #[Test]
    public function it_filters_by_service_types_successfully(): void
    {
        // PPPoE Customer
        Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'PPPoE Client 1',
            'username' => 'pppoe_user_1',
            'phone' => '0700000001',
            'connection_type' => 'pppoe',
            'status' => 'active',
            'account_number' => 'ACC-PPPOE-1',
        ]);

        // Hotspot Customer
        Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Hotspot Client 1',
            'username' => 'hotspot_user_1',
            'phone' => '0700000002',
            'connection_type' => 'hotspot',
            'status' => 'active',
            'account_number' => 'ACC-HOTSPOT-1',
        ]);

        // 1. All services
        $resAll = $this->actingAs($this->user)->getJson(route('insights.index', ['service' => 'all']));
        $resAll->assertOk();
        $this->assertEquals('all', $resAll->json('filters.service'));
        $this->assertEquals(2, $resAll->json('kpiSummary.total_subscribers'));

        // 2. PPPoE service only
        $resPppoe = $this->actingAs($this->user)->getJson(route('insights.index', ['service' => 'pppoe']));
        $resPppoe->assertOk();
        $this->assertEquals('pppoe', $resPppoe->json('filters.service'));
        $this->assertEquals(1, $resPppoe->json('kpiSummary.total_subscribers'));

        // 3. Hotspot service only
        $resHotspot = $this->actingAs($this->user)->getJson(route('insights.index', ['service' => 'hotspot']));
        $resHotspot->assertOk();
        $this->assertEquals('hotspot', $resHotspot->json('filters.service'));
        $this->assertEquals(1, $resHotspot->json('kpiSummary.total_subscribers'));
    }

    #[Test]
    public function it_filters_modal_packages_and_customers_endpoints_with_service(): void
    {
        $pkgRes = $this->actingAs($this->user)->getJson(route('insights.top-packages', ['service' => 'pppoe']));
        $pkgRes->assertOk();
        $this->assertTrue($pkgRes->json('success'));
        $this->assertIsArray($pkgRes->json('packages'));

        $custRes = $this->actingAs($this->user)->getJson(route('insights.top-customers', ['service' => 'hotspot']));
        $custRes->assertOk();
        $this->assertTrue($custRes->json('success'));
        $this->assertIsArray($custRes->json('customers'));
    }
}
