<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\SmsRequest;
use App\Models\SmsSetting;
use App\Models\SmsWallet;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Modules\Outreach\Services\SmsWalletService;
use App\Services\Analytics\CustomerChurnService;
use App\Services\Analytics\DateWindowHelper;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PppoeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected User $user;
    protected Plan $plan;
    protected int $talkSasaStatus = 200;
    protected array $talkSasaBody = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Platform TalkSasa key is managed via config (TALKSASA_API_KEY in .env), not per-tenant DB rows.
        config(['services.talksasa.api_key' => 'test-pppoe-platform-talksasa-key']);

        Http::fake([
            '*talksasa*' => fn () => Http::response(
                $this->talkSasaBody ?: [
                    'status' => 'success',
                    'data'   => ['queue_uid' => 'mock_uid_' . uniqid()],
                ],
                $this->talkSasaStatus
            ),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->tenant = Tenant::first() ?: Tenant::create([
            'uuid'           => (string) Str::uuid(),
            'name'           => 'Test ISP Life',
            'slug'           => 'test-isp-life-' . uniqid(),
            'account_number' => 'TEN-' . rand(100, 999),
            'email'          => 'admin@isplife.local',
            'phone'          => '0711486334',
            'status'         => 'active',
        ]);

        $this->user = User::first() ?: User::create([
            'name'      => 'Lifecycle Tester',
            'email'     => 'lifecycle_' . uniqid() . '@example.com',
            'password'  => bcrypt('password'),
            'tenant_id' => $this->tenant->id,
        ]);

        $this->plan = Plan::create([
            'tenant_id'           => $this->tenant->id,
            'name'                => 'Fiber Home 15M',
            'price'               => 2500.00,
            'billing_cycle'       => 'monthly',
            'speed_download_mbps' => 15,
            'speed_upload_mbps'   => 15,
            'status'              => 'active',
        ]);

        // Fund SMS wallet for testing
        $walletService = app(SmsWalletService::class);
        $wallet = SmsWallet::firstOrCreate(['tenant_id' => $this->tenant->id]);
        $wallet->balance_units = 100;
        $wallet->reserved_units = 0;
        $wallet->save();

        SmsSetting::updateOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'default_sender_id'               => 'TALKSASA',
                'auto_notify_subscription_expiry' => true,
                'settings'                        => [
                    'pppoe_grace_days'            => 7,
                    'pppoe_churn_days'            => 90,
                    'reminder_days_before_expiry' => [5, 3, 1],
                ],
            ]
        );
    }

    public function test_pppoe_lifecycle_grace_period_and_expiry_sms(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-001',
            'name'            => 'Grace Subscriber',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);

        $sub = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'active',
            'starts_at'   => '2026-09-15 00:00:00',
            'expires_at'  => '2026-10-15 08:00:00', // Expired 2 hours ago today
        ]);

        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])
            ->assertSuccessful();

        $sub->refresh();
        $customer->refresh();

        $this->assertEquals('expired', $sub->status);
        $this->assertNotNull($sub->grace_ends_at);
        $this->assertEquals('2026-10-22 08:00:00', $sub->grace_ends_at->toDateTimeString());
        $this->assertEquals('2027-01-13 08:00:00', $sub->churn_eligible_at->toDateTimeString());
        $this->assertTrue($sub->lifecycle_sms_sent['grace'] ?? false);
        $this->assertEquals('active', $customer->status, 'Customer remains active during grace period');

        // Verify SMS was created for test number 0711486334
        $sms = SmsRequest::where('customer_id', $customer->id)->latest()->first();
        $this->assertNotNull($sms);
        $this->assertEquals('254711486334', $sms->recipient);
        $this->assertStringContainsString('grace period', strtolower($sms->message));

        Carbon::setTestNow();
    }

    public function test_pppoe_lifecycle_customer_filter_only_processes_selected_subscriber(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $target = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-TARGET',
            'name'            => 'Target Subscriber',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        $other = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-OTHER',
            'name'            => 'Other Subscriber',
            'phone'           => '0711000000',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);

        foreach ([$target, $other] as $customer) {
            Subscription::create([
                'tenant_id'   => $this->tenant->id,
                'customer_id' => $customer->id,
                'plan_id'     => $this->plan->id,
                'status'      => 'active',
                'starts_at'   => '2026-09-15 00:00:00',
                'expires_at'  => '2026-10-15 08:00:00',
            ]);
        }

        $this->artisan('pppoe:lifecycle-tick', [
            '--tenant'   => $this->tenant->id,
            '--customer' => $target->id,
        ])->assertSuccessful();

        $this->assertDatabaseHas('sms_requests', [
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $target->id,
            'recipient'   => '254711486334',
        ]);
        $this->assertDatabaseMissing('sms_requests', [
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $other->id,
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'customer_id' => $target->id,
            'status'      => 'expired',
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'customer_id' => $other->id,
            'status'      => 'active',
        ]);

        Carbon::setTestNow();
    }

    public function test_pppoe_lifecycle_customer_filter_requires_tenant(): void
    {
        $this->artisan('pppoe:lifecycle-tick', ['--customer' => 123])
            ->assertFailed();
    }

    public function test_pppoe_lifecycle_dry_run_does_not_create_sms_settings(): void
    {
        SmsSetting::where('tenant_id', $this->tenant->id)->delete();

        $this->artisan('pppoe:lifecycle-tick', [
            '--tenant'   => $this->tenant->id,
            '--customer' => 999999,
            '--dry-run'  => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing('sms_settings', ['tenant_id' => $this->tenant->id]);
    }

    public function test_provider_rejection_does_not_mark_lifecycle_sms_as_sent(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');
        // Platform TalkSasa key is set via config in setUp(); no per-tenant DB row needed.
        $this->talkSasaStatus = 500;
        $this->talkSasaBody = ['status' => 'error', 'message' => 'rejected'];

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-REJECTED-SMS',
            'name'            => 'Rejected SMS Subscriber',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        $subscription = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'active',
            'starts_at'   => '2026-09-15 00:00:00',
            'expires_at'  => '2026-10-20 10:00:00',
        ]);

        $this->artisan('pppoe:lifecycle-tick', [
            '--tenant'   => $this->tenant->id,
            '--customer' => $customer->id,
        ])->assertSuccessful();

        $subscription->refresh();
        $sms = SmsRequest::where('customer_id', $customer->id)->latest()->first();
        $this->assertNotNull($sms);
        $this->assertSame('pending', $sms->status);
        $this->assertEmpty($subscription->lifecycle_sms_sent['d_minus_5'] ?? null);

        Carbon::setTestNow();
    }

    public function test_pppoe_lifecycle_advances_to_suspension_at_day_8(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-002',
            'name'            => 'Suspended Subscriber',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);

        $sub = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'expired',
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-07 00:00:00', // Expired 8 days ago
            'lifecycle_sms_sent' => ['grace' => true],
        ]);

        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])
            ->assertSuccessful();

        $sub->refresh();
        $customer->refresh();

        $this->assertEquals('suspended', $customer->status);
        $this->assertNotNull($sub->suspended_at);
        $this->assertTrue($sub->lifecycle_sms_sent['suspended'] ?? false);

        $sms = SmsRequest::where('customer_id', $customer->id)->where('message', 'like', '%suspended%')->first();
        $this->assertNotNull($sms);
        $this->assertEquals('254711486334', $sms->recipient);

        Carbon::setTestNow();
    }

    public function test_pppoe_lifecycle_advances_to_dormant_at_day_31(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-003',
            'name'            => 'Dormant Subscriber',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'suspended',
        ]);

        $sub = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'expired',
            'starts_at'   => '2026-08-10 00:00:00',
            'expires_at'  => '2026-09-10 00:00:00', // Expired 35 days ago
            'lifecycle_sms_sent' => ['grace' => true, 'suspended' => true],
        ]);

        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])
            ->assertSuccessful();

        $sub->refresh();
        $customer->refresh();

        $this->assertNotNull($customer->dormant_since);
        $this->assertTrue($sub->lifecycle_sms_sent['dormant_warning'] ?? false);

        $sms = SmsRequest::where('customer_id', $customer->id)->where('message', 'like', '%dormant%')->first();
        $this->assertNotNull($sms);
        $this->assertEquals('254711486334', $sms->recipient);

        Carbon::setTestNow();
    }

    public function test_pppoe_lifecycle_sms_is_idempotent(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-004',
            'name'            => 'Idempotent Subscriber',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);

        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'active',
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-07 00:00:00', // Expired 8 days ago
        ]);

        // First tick: sends suspension SMS
        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])->assertSuccessful();
        $countFirst = SmsRequest::where('customer_id', $customer->id)->count();
        $this->assertGreaterThan(0, $countFirst);

        // Second tick: should NOT send any additional SMS
        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])->assertSuccessful();
        $countSecond = SmsRequest::where('customer_id', $customer->id)->count();
        $this->assertEquals($countFirst, $countSecond, 'Lifecycle tick must be idempotent and not send duplicates');

        Carbon::setTestNow();
    }

    public function test_pppoe_lifecycle_respects_auto_notify_toggle(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $smsSetting = SmsSetting::where('tenant_id', $this->tenant->id)->first();
        $smsSetting->auto_notify_subscription_expiry = false;
        $smsSetting->save();

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-005',
            'name'            => 'No Notify Sub',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);

        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'expired',
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-07 00:00:00',
        ]);

        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])->assertSuccessful();

        $customer->refresh();
        $this->assertEquals('suspended', $customer->status, 'State transition occurs even when SMS notification is toggled off');

        $smsCount = SmsRequest::where('customer_id', $customer->id)->count();
        $this->assertEquals(0, $smsCount, 'No SMS sent when auto_notify_subscription_expiry is false');

        Carbon::setTestNow();
    }

    public function test_active_customer_receives_pre_expiry_reminder_sms(): void
    {
        Carbon::setTestNow('2026-10-15 10:00:00');

        $customer = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'ALP-TST-006',
            'name'            => 'Expiring Soon Sub',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);

        $sub = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id'     => $this->plan->id,
            'status'      => 'active',
            'starts_at'   => '2026-09-18 00:00:00',
            'expires_at'  => '2026-10-18 10:00:00', // Exactly 3 days left
        ]);

        $this->artisan('pppoe:lifecycle-tick', ['--tenant' => $this->tenant->id])->assertSuccessful();

        $sub->refresh();
        $this->assertTrue($sub->lifecycle_sms_sent['d_minus_3'] ?? false);

        $sms = SmsRequest::where('customer_id', $customer->id)->first();
        $this->assertNotNull($sms);
        $this->assertEquals('254711486334', $sms->recipient);
        $this->assertStringContainsString('3 days left', $sms->message);

        Carbon::setTestNow();
    }

    public function test_customer_churn_service_distinguishes_at_risk_from_90_day_churn(): void
    {
        // 1. Establish cohort in September
        Carbon::setTestNow('2026-09-01 10:00:00');

        // Customer At-Risk: active on Oct 1, expires Oct 10 (21 days post-expiry at wEnd, within 90 days)
        $custAtRisk = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'PP-RISK-01',
            'name'            => 'At Risk User',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $custAtRisk->id,
            'plan_id'     => $this->plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-10 00:00:00',
            'status'      => 'active',
        ]);

        // Customer Retained: active on Oct 1, covered through Nov 10
        $custRetained = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'PP-RET-01',
            'name'            => 'Retained User',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $custRetained->id,
            'plan_id'     => $this->plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-11-10 00:00:00',
            'status'      => 'active',
        ]);

        // Customer Terminated: active on Oct 1, terminates explicitly on Oct 5
        $custTerminated = Customer::create([
            'tenant_id'       => $this->tenant->id,
            'account_number'  => 'PP-TERM-01',
            'name'            => 'Terminated User',
            'phone'           => '0711486334',
            'connection_type' => 'pppoe',
            'status'          => 'active',
        ]);
        $subTerminated = Subscription::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $custTerminated->id,
            'plan_id'     => $this->plan->id,
            'starts_at'   => '2026-09-01 00:00:00',
            'expires_at'  => '2026-10-01 00:00:00',
            'status'      => 'active',
        ]);

        // Move clock to October 5: Customer Terminated explicitly terminates
        Carbon::setTestNow('2026-10-05 10:00:00');
        $custTerminated->status = 'terminated';
        $custTerminated->save();

        // Observation period end: October 31, 2026
        Carbon::setTestNow('2026-10-31 23:59:59');

        $churnService = app(CustomerChurnService::class);
        $data = $churnService->getChurnData(
            $this->tenant,
            'pppoe',
            'monthly',
            '2026-10-01',
            '2026-10-31'
        );

        $octPoint = collect($data['series'])->first(fn ($s) => str_contains($s['label'], 'Oct 2026'));

        $this->assertNotNull($octPoint);
        $this->assertEquals(3, $octPoint['starting_cohort_count']);
        // Only custTerminated is confirmed churned (1)
        $this->assertEquals(1, $octPoint['churned_count']);
        // custAtRisk is at-risk (expired 21 days ago, < 90 days)
        $this->assertEquals(1, $octPoint['at_risk_count']);

        Carbon::setTestNow();
    }
}
