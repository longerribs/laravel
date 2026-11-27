<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TransActionKe;
use App\Models\User;
use App\Modules\Customers\Repositories\CustomerRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SubscriberProfileOverhaulTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Tenant $tenant;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->tenant = Tenant::create([
            'uuid'           => 'tenant-sub-overhaul',
            'name'           => 'AlphaConnect Test ISP',
            'slug'           => 'alphaconnect-test-isp',
            'account_number' => 'ACCT-TST-001',
            'email'          => 'test@alphaconnect.io',
            'phone'          => '+254700000001',
            'status'         => 'active',
            'timezone'       => 'Africa/Nairobi',
            'currency'       => 'KES',
        ]);

        $plan = Plan::create([
            'tenant_id'            => $this->tenant->id,
            'name'                 => 'Home Ultra Fiber',
            'access_type'          => 'pppoe',
            'speed_download_mbps'  => 20,
            'speed_upload_mbps'    => 20,
            'price'                => 2500,
            'billing_cycle'        => 'monthly',
            'duration_hours'       => 720,
            'status'               => 'active',
            'is_hotspot_visible'   => false,
        ]);

        $this->customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'name'            => 'Alice Kiprono',
            'phone'           => '254712345678',
            'email'           => 'alice@example.com',
            'account_number'  => 'ALPH-1001',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
    }

    #[Test]
    public function it_loads_subscriber_index_with_a_selected_subscriber(): void
    {
        $response = $this->actingAs($this->user)
            ->get(route('subscribers.index', ['user' => $this->customer->id]));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) =>
            $page->component('Customers/Index')
                ->has('selectedSubscriber')
                ->where('selectedSubscriber.id', $this->customer->id)
                ->where('selectedSubscriber.name', 'Alice Kiprono')
        );
    }

    #[Test]
    public function hotspot_profile_classifies_lifecycle_cadence_and_inactivity_from_completed_purchases(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-15 12:00:00', 'Africa/Nairobi'));
        try {
            $hotspotCustomer = $this->makeHotspotCustomer();
            $this->createHotspotPurchase($hotspotCustomer, '2026-05-01 12:00:00');
            $this->createHotspotPurchase($hotspotCustomer, '2026-05-20 12:00:00');
            $this->createHotspotPurchase($hotspotCustomer, '2026-08-01 12:00:00');
            $this->createHotspotPurchase($hotspotCustomer, '2026-10-01 12:00:00', 'failed');

            $profile = app(CustomerRepository::class)->findWithFullProfile($hotspotCustomer->id);
            $behavior = $profile->hotspot_purchase_behavior;

            $this->assertSame(3, $behavior['purchase_count']);
            $this->assertSame('reactivated', $behavior['lifecycle']);
            $this->assertSame('occasional', $behavior['cadence']);
            $this->assertTrue($behavior['at_risk']);
            $this->assertSame(60, $behavior['inactivity_threshold_days']);
            $this->assertSame('missed', $behavior['first_to_second_purchase']['7_days']['status']);
            $this->assertSame('converted', $behavior['first_to_second_purchase']['30_days']['status']);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function frequent_hotspot_customer_uses_personalized_inactivity_threshold(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-15 12:00:00', 'Africa/Nairobi'));
        try {
            $hotspotCustomer = $this->makeHotspotCustomer();
            $this->createHotspotPurchase($hotspotCustomer, '2026-09-10 12:00:00');
            $this->createHotspotPurchase($hotspotCustomer, '2026-09-17 12:00:00');
            $this->createHotspotPurchase($hotspotCustomer, '2026-09-24 12:00:00');
            $this->createHotspotPurchase($hotspotCustomer, '2026-10-01 12:00:00');

            $profile = app(CustomerRepository::class)->findWithFullProfile($hotspotCustomer->id);
            $behavior = $profile->hotspot_purchase_behavior;

            $this->assertSame(4, $behavior['purchase_count']);
            $this->assertSame('frequent', $behavior['cadence']);
            $this->assertSame(14, $behavior['inactivity_threshold_days']);
            $this->assertFalse($behavior['at_risk']);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function no_history_and_non_hotspot_profiles_do_not_receive_a_hotspot_behavior_label(): void
    {
        $hotspotCustomer = $this->makeHotspotCustomer();
        $profile = app(CustomerRepository::class)->findWithFullProfile($hotspotCustomer->id);
        $this->assertSame('unknown', $profile->hotspot_purchase_behavior['lifecycle']);
        $this->assertSame(0, $profile->hotspot_purchase_behavior['purchase_count']);

        $pppoeProfile = app(CustomerRepository::class)->findWithFullProfile($this->customer->id);
        $this->assertNull($pppoeProfile->hotspot_purchase_behavior);
    }

    #[Test]
    public function it_persists_a_customer_note_to_the_database(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson(route('customers.notes.store', $this->customer), [
                'note' => 'Customer requested speed upgrade for home office.',
            ]);

        $response->assertStatus(200)
                 ->assertJsonPath('success', true);

        $this->assertDatabaseHas('customer_notes', [
            'customer_id' => $this->customer->id,
            'note'        => 'Customer requested speed upgrade for home office.',
        ]);
    }

    #[Test]
    public function it_dispatches_an_sms_and_records_it(): void
    {
        // Fake outbound HTTP to TalkSasa so the test is offline-safe
        Http::fake([
            '*talksasa*' => Http::response(['status' => 'success', 'message' => 'Sent'], 200),
            '*'          => Http::response(['status' => 'success'], 200),
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('customers.sms.send', $this->customer), [
                'message' => 'Dear Alice, your subscription renewal is due in 3 days.',
            ]);

        $response->assertStatus(200)
                 ->assertJsonPath('success', true);

        $this->assertDatabaseHas('sms_requests', [
            'customer_id' => $this->customer->id,
            'recipient'   => '254712345678',
            'message'     => 'Dear Alice, your subscription renewal is due in 3 days.',
        ]);
    }

    private function makeHotspotCustomer(): Customer
    {
        return Customer::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Hotspot Customer',
            'phone' => '0712345678',
            'account_number' => 'HST-1001',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
    }

    private function createHotspotPurchase(Customer $customer, string $date, string $status = 'completed'): void
    {
        static $transactionNumber = 0;
        $transactionNumber++;

        TransActionKe::create([
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->id,
            'transaction_type' => 'mpesa_stk',
            'trans_id' => 'PROFILE-BEHAVIOR-' . $transactionNumber,
            'trans_amount' => 50,
            'msisdn' => '254712345678',
            'trans_time' => $date,
            'created_at' => $date,
            'updated_at' => $date,
            'status' => $status,
        ]);
    }
}

