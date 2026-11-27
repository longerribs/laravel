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

class AnalyticsChurnAndActivityTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        AnalyticsIdentityHelper::clearCache();

        $this->tenant = Tenant::create([
            'uuid'           => 'tenant-analytics-churn-test',
            'name'           => 'AlphaConnect Churn ISP',
            'slug'           => 'alphaconnect-churn-isp',
            'account_number' => 'CHN-001',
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
    public function it_returns_null_churn_rate_when_starting_cohort_is_empty(): void
    {
        Carbon::setTestNow('2026-10-12 12:00:00');

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $churnSeries = $response->json('churnData.series');

        $this->assertNotEmpty($churnSeries);
        foreach ($churnSeries as $point) {
            if ($point['starting_cohort_count'] === 0) {
                $this->assertNull($point['churn_rate']);
                $this->assertEquals('unavailable_no_cohort', $point['status']);
            }
        }

        Carbon::setTestNow();
    }

    #[Test]
    public function it_calculates_hotspot_churn_based_on_60_day_inactivity_threshold(): void
    {
        // Scenario:
        // Evaluation period: October 2026 (2026-10-01 to 2026-10-31)
        // 60-day threshold before period start: August 2, 2026 to October 1, 2026
        //
        // Customer A: bought on 2026-08-10 (between 60d before wStart and 60d before wEnd).
        // 60 days inactivity reached on 2026-10-09 (within October 2026).
        // Customer A does NOT buy in October -> CHURNED in October!
        //
        // Customer B: bought on 2026-08-10.
        // Customer B returns and buys on 2026-10-05 (within October 2026) -> NOT churned!
        //
        // Customer C: bought on 2026-09-25 (within 60d before wStart).
        // 60 days inactivity is NOT reached until late November 2026 -> NOT churned in October!

        $phoneA = '254711100001';
        $phoneB = '254711100002';
        $phoneC = '254711100003';

        // August 10 purchases
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $phoneA,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-08-10 10:00:00',
        ]);
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $phoneB,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-08-10 11:00:00',
        ]);

        // September 25 purchase
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $phoneC,
            'trans_amount' => 100.00,
            'status'       => 'completed',
            'trans_time'   => '2026-09-25 14:00:00',
        ]);

        // October 5 return purchase for Customer B
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $phoneB,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-05 09:00:00',
        ]);

        Carbon::setTestNow('2026-10-12 12:00:00');

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $churnSeries = $response->json('churnData.series');

        $octPoint = collect($churnSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertNotNull($octPoint);
        // All 3 customers (A, B, C) had a purchase in the 60 days preceding Oct 1 (starting cohort = 3)
        $this->assertEquals(3, $octPoint['starting_cohort_count']);
        // Only Customer A exceeded 60 days inactivity in October without purchasing (churned = 1)
        $this->assertEquals(1, $octPoint['churned_count']);
        // Churn rate: 1 / 3 * 100 = 33.3%
        $this->assertEquals(33.3, $octPoint['churn_rate']);

        Carbon::setTestNow();
    }

    #[Test]
    public function it_calculates_pppoe_churn_distinguishing_cancellations_from_grace_periods(): void
    {
        Carbon::setTestNow('2026-09-01 10:00:00');

        $plan = Plan::create([
            'tenant_id'           => $this->tenant->id,
            'name'                => 'Fiber Home 20M',
            'price'               => 3000.00,
            'billing_cycle'       => 'monthly',
            'speed_download_mbps' => 20,
            'speed_upload_mbps'   => 20,
            'status'              => 'active',
        ]);

        // Customer 1: Active in September, active at Oct 1, confirmed terminated in October (Churned)
        $cust1 = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'CHN-PP-001',
            'name'            => 'Sub Terminated',
            'phone'           => '254700000001',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $cust1->id,
            'plan_id'     => $plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-01 00:00:00',
            'status'      => 'active',
        ]);

        // Customer 2: Active in September, active at Oct 1, still active with valid subscription (Retained)
        $cust2 = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'CHN-PP-002',
            'name'            => 'Sub Retained',
            'phone'           => '254700000002',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $cust2->id,
            'plan_id'     => $plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-11-01 00:00:00',
            'status'      => 'active',
        ]);

        // Customer 3: Active in September, active at Oct 1, subscription covers Nov 1 (Retained)
        $cust3 = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'CHN-PP-003',
            'name'            => 'Sub Valid',
            'phone'           => '254700000003',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $cust3->id,
            'plan_id'     => $plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-11-01 00:00:00',
            'status'      => 'active',
        ]);

        // Move clock to October 10: Customer 1 terminates
        Carbon::setTestNow('2026-10-10 10:00:00');
        $cust1->status = 'terminated';
        $cust1->save();

        // Advance to October 15 for analytics evaluation
        Carbon::setTestNow('2026-10-15 12:00:00');

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'pppoe',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $churnSeries = $response->json('churnData.series');

        $octPoint = collect($churnSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertNotNull($octPoint);
        // All 3 customers active or with service covering Oct 1
        $this->assertEquals(3, $octPoint['starting_cohort_count']);
        // Only Customer 1 confirmed terminated/cancelled (churned = 1)
        $this->assertEquals(1, $octPoint['churned_count']);
        // Churn rate: 1 / 3 * 100 = 33.3%
        $this->assertEquals(33.3, $octPoint['churn_rate']);

        Carbon::setTestNow();
    }

    #[Test]
    public function it_ensures_pppoe_churn_is_immune_to_irrelevant_updated_at_touches(): void
    {
        Carbon::setTestNow('2026-08-01 10:00:00');

        $plan = Plan::create([
            'tenant_id'           => $this->tenant->id,
            'name'                => 'Fiber Home 50M',
            'price'               => 5000.00,
            'billing_cycle'       => 'monthly',
            'speed_download_mbps' => 50,
            'speed_upload_mbps'   => 50,
            'status'              => 'active',
        ]);

        // Customer terminated way back in August
        $custOld = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'CHN-OLD-001',
            'name'            => 'Terminated in August',
            'phone'           => '254700000999',
            'connection_type' => 'pppoe',
            'status'          => 'terminated',
            'created_at'      => '2026-08-01 00:00:00',
        ]);

        // Customer active in October
        $custActive = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'CHN-OCT-001',
            'name'            => 'Active Oct Customer',
            'phone'           => '254700000888',
            'connection_type' => 'pppoe',
            'status'          => 'active',
            'created_at'      => '2026-09-01 00:00:00',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $custActive->id,
            'plan_id'     => $plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-11-01 00:00:00',
            'status'      => 'active',
        ]);

        // In October, an administrator edits old customer's phone or address, causing updated_at to be October
        Carbon::setTestNow('2026-10-12 12:00:00');
        $custOld->phone = '254700000998';
        $custOld->save(); // touches updated_at to 2026-10-12!

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'pppoe',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $churnSeries = $response->json('churnData.series');
        $octPoint = collect($churnSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertEquals(0, $octPoint['churned_count'], 'Editing an old terminated account in October must NOT retroactively trigger October churn');

        Carbon::setTestNow();
    }

    #[Test]
    public function it_calculates_customer_activity_breakdown_with_mutual_exclusivity(): void
    {
        // Period: October 2026 (2026-10-01 to 2026-10-31)
        Carbon::setTestNow('2026-10-20 12:00:00');

        $newCustomer = '254722000001';
        $returningCustomer = '254722000002';
        $reactivatedCustomer = '254722000003';

        // 1. Returning customer purchased in September (< 60 days ago) and purchases again in October
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $returningCustomer,
            'trans_amount' => 100.00,
            'status'       => 'completed',
            'trans_time'   => '2026-09-15 10:00:00',
        ]);
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $returningCustomer,
            'trans_amount' => 100.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-05 10:00:00',
        ]);

        // 2. Reactivated customer purchased in May 2026 (> 60 days gap) and purchases again in October
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $reactivatedCustomer,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-05-10 10:00:00',
        ]);
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $reactivatedCustomer,
            'trans_amount' => 50.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-08 11:00:00',
        ]);

        // 3. New customer purchases for the first time in history in October
        TransActionKe::create([
            'tenant_id'    => $this->tenant->id,
            'msisdn'       => $newCustomer,
            'trans_amount' => 200.00,
            'status'       => 'completed',
            'trans_time'   => '2026-10-12 15:00:00',
        ]);

        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $activitySeries = $response->json('activityData.series');

        $octPoint = collect($activitySeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertNotNull($octPoint);
        $this->assertEquals(3, $octPoint['active_count'], 'Total unique active buyers in October = 3');
        $this->assertEquals(1, $octPoint['new_count'], '1 first-time buyer');
        $this->assertEquals(1, $octPoint['returning_count'], '1 buyer active within <= 60 days');
        $this->assertEquals(1, $octPoint['reactivated_count'], '1 buyer returning after > 60 days gap');
        $this->assertTrue($octPoint['breakdown_reconciled'], 'Active count must equal New + Returning + Reactivated');

        Carbon::setTestNow();
    }

    #[Test]
    public function it_enforces_strict_tenant_isolation_on_churn_and_activity(): void
    {
        Carbon::setTestNow('2026-10-12 12:00:00');

        $otherTenant = Tenant::create([
            'uuid'           => 'tenant-analytics-other-churn',
            'name'           => 'Other Churn ISP',
            'slug'           => 'other-churn-isp',
            'account_number' => 'CHN-002',
            'status'         => 'active',
            'timezone'       => 'Africa/Nairobi',
            'currency'       => 'KES',
        ]);

        // Insert high volume transactions for the other tenant
        for ($i = 0; $i < 5; $i++) {
            TransActionKe::create([
                'tenant_id'    => $otherTenant->id,
                'msisdn'       => '25479999900' . $i,
                'trans_amount' => 500.00,
                'status'       => 'completed',
                'trans_time'   => '2026-10-02 10:00:00',
            ]);
        }

        // Authenticated user belongs to $this->tenant, which has 0 transactions
        $response = $this->actingAs($this->user)->getJson(route('analytics.index', [
            'service' => 'hotspot',
            'period'  => 'monthly',
        ]));

        $response->assertOk();
        $activitySeries = $response->json('activityData.series');
        $churnSeries = $response->json('churnData.series');

        $octActivity = collect($activitySeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));
        $octChurn = collect($churnSeries)->first(fn ($item) => str_contains($item['label'], 'Oct 2026'));

        $this->assertEquals(0, $octActivity['active_count'], 'Other tenant records must not bleed into activity counts');
        $this->assertEquals(0, $octChurn['starting_cohort_count'], 'Other tenant records must not bleed into churn cohorts');

        Carbon::setTestNow();
    }
}
