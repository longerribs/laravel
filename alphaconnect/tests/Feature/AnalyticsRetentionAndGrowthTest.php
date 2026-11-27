<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\TransActionKe;
use App\Models\User;
use App\Services\Analytics\AnalyticsIdentityHelper;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AnalyticsRetentionAndGrowthTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        AnalyticsIdentityHelper::clearCache();

        $this->tenant = Tenant::create([
            'uuid'           => 'tenant-analytics-test',
            'name'           => 'AlphaConnect Analytics ISP',
            'slug'           => 'alphaconnect-analytics-isp',
            'account_number' => 'ANL-001',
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
    public function it_renders_analytics_dashboard_successfully_with_contract_payload(): void
    {
        $response = $this->actingAs($this->user)->get(route('analytics.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Analytics/Index')
            ->has('retentionData')
            ->has('growthData')
            ->has('churnData')
            ->has('activityData')
            ->has('filters')
            ->has('tenantInfo')
            ->where('filters.service', 'hotspot')
            ->where('filters.period', 'monthly')
        );
    }

    #[Test]
    public function it_returns_json_when_requested_by_api(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson(route('analytics.index', ['service' => 'pppoe', 'period' => 'weekly']));

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'retentionData' => ['service', 'period', 'series', 'summary'],
            'growthData'    => ['service', 'period', 'series', 'summary'],
            'churnData'     => ['service', 'period', 'series', 'summary'],
            'activityData'  => ['service', 'period', 'series', 'summary'],
            'filters',
            'tenant',
        ]);
    }

    #[Test]
    public function it_returns_null_retention_rate_when_starting_cohort_is_zero(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('analytics.index'));

        $response->assertOk();
        $data = $response->json('retentionData');

        $this->assertNotEmpty($data['series']);
        foreach ($data['series'] as $point) {
            if ($point['starting_cohort_count'] === 0) {
                $this->assertNull($point['retention_rate'], 'Zero denominator must yield null retention rate');
                $this->assertEquals('unavailable_no_cohort', $point['status']);
            }
        }
    }

    #[Test]
    public function it_calculates_hotspot_retention_and_deduplicates_repeated_purchases(): void
    {
        // Step 1: In September 2026, Customer A buys twice, Customer B buys once
        Carbon::setTestNow('2026-09-15 10:00:00');

        $customerA = '254711000001';
        $customerB = '254711000002';

        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $customerA,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-09-05 10:00:00',
        ]);
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $customerA,
            'trans_amount' => 100.00,
            'status'       => 'completed',
            'trans_time'   => '2026-09-15 14:00:00',
        ]);
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $customerB,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-09-20 09:00:00',
        ]);

        // Step 2: In October 2026, Customer A returns, Customer B does not return
        Carbon::setTestNow('2026-10-12 12:00:00');
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $customerA,
            'trans_amount' => 200.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-02 11:00:00',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $series = $response->json('retentionData.series');

        // Locate October 2026 point (cohort is September 2026)
        $octPoint = collect($series)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertNotNull($octPoint, 'October point must exist in monthly series');
        $this->assertEquals(2, $octPoint['starting_cohort_count'], 'Starting cohort must be 2 distinct customers (A and B), deduplicated');
        $this->assertEquals(1, $octPoint['retained_count'], 'Only Customer A returned in October');
        $this->assertEquals(50.0, $octPoint['retention_rate'], 'Retention rate must be exactly (1 / 2) * 100 = 50.0%');

        Carbon::setTestNow();
    }

    #[Test]
    public function it_calculates_pppoe_subscriber_retention_correctly(): void
    {
        Carbon::setTestNow('2026-09-01 10:00:00');

        $plan = Plan::create([
            'tenant_id'           => $this->tenant->id,
            'name'                => 'Fiber Home 10M',
            'price'               => 2500.00,
            'billing_cycle'       => 'monthly',
            'speed_download_mbps' => 10,
            'speed_upload_mbps'   => 10,
            'status'              => 'active',
        ]);

        // Customer 1: Active subscriber at start of October (covers Nov 1), still active at end
        $cust1 = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-001',
            'name'            => 'Alice PPPoE',
            'phone'           => '254700000001',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $cust1->id,
            'plan_id'     => $plan->id,
            'status'      => 'active',
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-11-01 00:00:00',
        ]);

        // Customer 2: Active subscriber at start of October (covers Oct 5), but expired on Oct 5
        $cust2 = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-002',
            'name'            => 'Bob PPPoE',
            'phone'           => '254700000002',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $cust2->id,
            'plan_id'     => $plan->id,
            'status'      => 'active',
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-05 00:00:00',
        ]);

        // Move to October 12
        Carbon::setTestNow('2026-10-12 12:00:00');
        $cust2->status = 'terminated';
        $cust2->save();

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'pppoe',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $series = $response->json('retentionData.series');

        $octPoint = collect($series)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));
        $this->assertNotNull($octPoint);
        $this->assertEquals(2, $octPoint['starting_cohort_count']);
        $this->assertEquals(1, $octPoint['retained_count']);
        $this->assertEquals(50.0, $octPoint['retention_rate']);

        Carbon::setTestNow();
    }

    #[Test]
    public function it_discards_anonymous_transaction_ids_from_customer_identity_cohorts(): void
    {
        Carbon::setTestNow('2026-10-12 12:00:00');

        // Create an anonymous captive portal transaction lacking both customer_id and phone
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'customer_id'  => null,
            'msisdn'       => null,
            'trans_id'     => 'TXN_ANONYMOUS_SESSION_999',
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-02 11:00:00',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $growthSeries = $response->json('growthData.series');
        $octPoint = collect($growthSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertEquals(0, $octPoint['new_acquisitions'], 'Anonymous transaction IDs must NOT be personified as new customer acquisitions');
        $this->assertEquals(0, $octPoint['closing_population'], 'Anonymous transaction IDs must NOT inflate active customer base');

        Carbon::setTestNow();
    }

    #[Test]
    public function it_normalizes_phone_numbers_across_varied_formats(): void
    {
        Carbon::setTestNow('2026-10-12 12:00:00');

        // Buyer purchases using 0711000001 and then 254711000001
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => '0711000001',
            'trans_amount' => 100.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-02 10:00:00',
        ]);
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => '254711000001',
            'trans_amount' => 100.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-05 14:00:00',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $activitySeries = $response->json('activityData.series');
        $octPoint = collect($activitySeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertEquals(1, $octPoint['active_count'], 'Variations of the same phone number must normalize to 1 unique customer');

        Carbon::setTestNow();
    }

    #[Test]
    public function it_reconciles_pppoe_growth_independently_without_forced_remainders(): void
    {
        Carbon::setTestNow('2026-09-01 10:00:00');

        $plan = Plan::create([
            'tenant_id'           => $this->tenant->id,
            'name'                => 'Fiber Home 30M',
            'price'               => 4000.00,
            'billing_cycle'       => 'monthly',
            'speed_download_mbps' => 30,
            'speed_upload_mbps'   => 30,
            'status'              => 'active',
        ]);

        // Customer A: Active in September, active across October
        $custA = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'REC-001',
            'name'            => 'Customer A',
            'phone'           => '254710000001',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $custA->id,
            'plan_id'     => $plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-11-01 00:00:00',
            'status'      => 'active',
        ]);

        // Move to October: Customer B joins as a new acquisition
        Carbon::setTestNow('2026-10-05 10:00:00');
        $custB = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'REC-002',
            'name'            => 'Customer B',
            'phone'           => '254710000002',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $custB->id,
            'plan_id'     => $plan->id,
            'starts_at'   => '2026-10-05 00:00:00',
            'expires_at'  => '2026-11-05 00:00:00',
            'status'      => 'active',
        ]);

        Carbon::setTestNow('2026-10-15 12:00:00');

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'pppoe',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $growthSeries = $response->json('growthData.series');
        $octPoint = collect($growthSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertNotNull($octPoint);
        $this->assertEquals(1, $octPoint['opening_population'], 'Opening active base = 1 (Customer A)');
        $this->assertEquals(2, $octPoint['closing_population'], 'Closing active base = 2 (Customer A + B)');
        $this->assertEquals(1, $octPoint['new_acquisitions'], 'New acquisitions = 1 (Customer B)');
        $this->assertEquals(0, $octPoint['churned_count'], 'Churned = 0');
        $this->assertTrue($octPoint['reconciliation']['is_reconciled'], 'Independent reconciliation must balance');
        $this->assertEquals(0, $octPoint['reconciliation']['unaccounted_variance'], 'Unaccounted variance must be 0');

        Carbon::setTestNow();
    }

    #[Test]
    public function it_enforces_strict_tenant_isolation_in_analytics(): void
    {
        Carbon::setTestNow('2026-10-12 12:00:00');

        $otherTenant = Tenant::create([
            'uuid'           => 'tenant-other-test',
            'name'           => 'Other ISP',
            'slug'           => 'other-isp',
            'account_number' => 'OTH-999',
            'status'         => 'active',
        ]);

        // Create transaction under other tenant
        TransActionKe::create([
            'tenant_id'    => $otherTenant->id,
            'msisdn'       => '254799999999',
            'trans_amount' => 500.00,
            'status'       => 'completed',
            'created_at'   => '2026-10-02 11:00:00',
        ]);

        // Query analytics as user of $this->tenant
        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $growthSeries = $response->json('growthData.series');

        $octPoint = collect($growthSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));
        $this->assertEquals(0, $octPoint['opening_population'], 'Other tenant data must not leak into opening population');
        $this->assertEquals(0, $octPoint['new_acquisitions'], 'Other tenant data must not leak into new acquisitions');

        Carbon::setTestNow();
    }
}
