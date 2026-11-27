<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\Plan;
use App\Models\SmsRequest;
use App\Models\SmsWalletLedger;
use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Jobs\ProcessSmsDlrJob;
use App\Services\Hotspot\AccessExpiryService;
use App\Services\Hotspot\HotspotExpirySmsService;
use App\Services\Radius\HotspotRadiusSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HotspotExpirySmsTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PHONE = '0711486334';
    private const NORMALIZED_PHONE = '254711486334';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.talksasa.api_key' => 'expiry-test-provider-key']);
    }

    protected function createBaseTenant(string $slug = 'expiry-tenant'): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Expiry Test Tenant',
            'slug' => $slug . '-' . uniqid(),
            'account_number' => 'TEN-' . strtoupper(substr(uniqid(), 0, 6)),
            'email' => $slug . '@example.test',
            'phone' => self::TEST_PHONE,
            'status' => 'active',
        ]);
    }

    protected function createWallet(Tenant $tenant, float $balance = 10.0): SmsWallet
    {
        return SmsWallet::create([
            'tenant_id' => $tenant->id,
            'balance_units' => $balance,
            'reserved_units' => 0,
        ]);
    }

    public function test_hotspot_expiry_sms_uses_real_sms_pipeline_for_phone_0711486334(): void
    {
        if (! filter_var((string) env('RUN_LIVE_SMS_TESTS', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->markTestSkipped('Set RUN_LIVE_SMS_TESTS=true to send a live SMS.');
        }

        $apiKey = env('TALKSASA_API_KEY');
        $this->assertNotEmpty($apiKey, 'TALKSASA_API_KEY is required for the live SMS test.');
        config(['services.talksasa.api_key' => $apiKey]);

        $tenant = $this->createBaseTenant('pipeline');
        $this->createWallet($tenant, 10.0);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-1001',
            'username' => 'user_1234',
            'name' => 'Test User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'user_1234',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertTrue($service->notify($access));

        $smsRequest = SmsRequest::where('customer_id', $customer->id)->firstOrFail();
        $wallet = SmsWallet::where('tenant_id', $tenant->id)->firstOrFail();

        $this->assertSame(self::NORMALIZED_PHONE, $smsRequest->recipient);
        $this->assertSame('accepted', $smsRequest->status);
        $this->assertSame('sent_to_provider', $smsRequest->delivery_status);
        $this->assertNotEmpty($smsRequest->provider_message_id);
        $this->assertSame($smsRequest->id, $access->fresh()->sms_expiry_sms_request_id);
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);
        $this->assertSame(0.0, (float) $wallet->reserved_units);
        $this->assertEquals(10.0 - (float) $smsRequest->estimated_cost, (float) $wallet->balance_units);
        $this->assertSame(1, SmsWalletLedger::where('tenant_id', $tenant->id)->where('entry_type', 'reserved')->count());
        $this->assertSame(1, SmsWalletLedger::where('tenant_id', $tenant->id)->where('entry_type', 'debit')->count());
        $this->assertSame(0, SmsWalletLedger::where('tenant_id', $tenant->id)->where('entry_type', 'refund')->count());
    }

    public function test_expiry_reconcile_transitions_status_revokes_access_and_records_sms_for_phone_0711486334(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-expiry-lifecycle-0711486334'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('lifecycle');
        $this->createWallet($tenant, 10.0);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-LIFECYCLE',
            'username' => 'lifecycle_user',
            'name' => 'Lifecycle User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'lifecycle_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'active',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $radiusSync = \Mockery::mock(HotspotRadiusSyncService::class);
        $radiusSync->shouldReceive('deactivateAccess')->once()->withArgs(
            fn (HotspotAccess $expiredAccess) => $expiredAccess->is($access) && $expiredAccess->status === 'expired'
        )->andReturn(true);

        $expiryService = new AccessExpiryService($radiusSync, null, app(HotspotExpirySmsService::class));
        $stats = $expiryService->expireDueAccesses(['tenant_id' => $tenant->id]);

        $this->assertSame('expired', $access->fresh()->status);
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);
        $this->assertSame(1, $stats['expired']);
        $this->assertSame(1, $stats['revoked']);
        $this->assertSame('accepted', SmsRequest::where('customer_id', $customer->id)->sole()->status);
        Http::assertSent(fn ($request) => ($request->data()['recipient'] ?? null) === self::NORMALIZED_PHONE);
    }

    public function test_cancelled_access_with_past_expiry_does_not_send_an_expiry_sms(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-cancelled-expiry'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('cancelled');
        $this->createWallet($tenant, 10.0);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-CANCELLED',
            'username' => 'cancelled_user',
            'name' => 'Cancelled User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'cancelled_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'cancelled',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $result = app(HotspotExpirySmsService::class)->notify($access);

        $this->assertFalse($result);
        $this->assertSame(0, SmsRequest::where('customer_id', $customer->id)->count());
        $this->assertNull($access->fresh()->sms_expiry_notified_at);
        Http::assertNothingSent();
    }

    public function test_expiry_marker_is_released_if_sms_fails_after_all_provider_retries(): void
    {
        Http::fake([
            '*talksasa*' => Http::sequence()
                ->push(['status' => 'queued'], 202)
                ->push(['status' => 'error', 'message' => 'temporary failure'], 500)
                ->push(['status' => 'error', 'message' => 'temporary failure'], 500)
                ->push(['status' => 'success', 'data' => ['queue_uid' => 'ts-expiry-retry-success']], 200),
        ]);

        $tenant = $this->createBaseTenant('retry-exhaustion');
        $this->createWallet($tenant, 10.0);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-RETRY',
            'username' => 'retry_user',
            'name' => 'Retry User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'retry_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $this->assertTrue(app(HotspotExpirySmsService::class)->notify($access));
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);

        $smsRequest = SmsRequest::where('customer_id', $customer->id)->sole();
        app(\App\Modules\Outreach\Services\SmsSendService::class)->processPendingSmsRequests(1);
        app(\App\Modules\Outreach\Services\SmsSendService::class)->processPendingSmsRequests(1);

        $this->assertSame('failed', $smsRequest->fresh()->status);
        $this->assertNull($access->fresh()->sms_expiry_notified_at);

        $radiusSync = \Mockery::mock(HotspotRadiusSyncService::class);
        $radiusSync->shouldReceive('deactivateAccess')->once()->andReturn(true);
        $expiryService = new AccessExpiryService($radiusSync, null, app(HotspotExpirySmsService::class));
        $expiryService->expireDueAccesses(['tenant_id' => $tenant->id]);

        $this->assertSame(2, SmsRequest::where('customer_id', $customer->id)->count());
        $this->assertSame('accepted', SmsRequest::where('customer_id', $customer->id)->latest('id')->firstOrFail()->status);
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);
    }

    public function test_failed_delivery_receipt_releases_the_linked_expiry_notification_marker(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-expiry-dlr-failure'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('dlr-failure');
        $this->createWallet($tenant, 10.0);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-DLR',
            'username' => 'dlr_user',
            'name' => 'DLR User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'dlr_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $this->assertTrue(app(HotspotExpirySmsService::class)->notify($access));
        $smsRequest = SmsRequest::where('customer_id', $customer->id)->sole();
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);

        (new ProcessSmsDlrJob([
            'provider_message_id' => $smsRequest->provider_message_id,
            'status' => 'failed',
            'message' => 'Undeliverable test message',
        ]))->handle();

        $this->assertSame('failed', $smsRequest->fresh()->status);
        $this->assertNull($access->fresh()->sms_expiry_notified_at);
    }

    public function test_hotspot_expiry_sms_is_idempotent_on_retry_for_phone_0711486334(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-expiry-repeat'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('repeat');
        $this->createWallet($tenant, 10.0);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-1002',
            'username' => 'user_4567',
            'name' => 'Repeat User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'user_4567',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);

        $this->assertTrue($service->notify($access));
        $this->assertFalse($service->notify($access->fresh()));
        $this->assertSame(1, SmsRequest::where('customer_id', $customer->id)->count());
        Http::assertSentCount(1);
    }

    public function test_hotspot_expiry_sms_guards_against_premature_expiry_for_phone_0711486334(): void
    {
        Http::fake();

        $tenant = $this->createBaseTenant('premature');
        $this->createWallet($tenant, 10.0);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-PREM',
            'username' => 'premature_user',
            'name' => 'Premature User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        // Access session is active and valid for the next 2 hours
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'premature_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'active',
            'expires_at' => Carbon::now()->addHours(2),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertFalse($service->notify($access));

        // Ensure no SMS was sent, no SMS request was created, and wallet balance was NOT charged
        $this->assertNull($access->fresh()->sms_expiry_notified_at);
        $this->assertSame(0, SmsRequest::where('customer_id', $customer->id)->count());
        $wallet = SmsWallet::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(10.0, (float) $wallet->balance_units);
        Http::assertNothingSent();
    }

    public function test_hotspot_expiry_sms_falls_back_to_access_msisdn_when_customer_phone_is_garbage_for_phone_0711486334(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-fallback-0711486334'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('fallback');
        $this->createWallet($tenant, 10.0);

        // Customer has a garbage placeholder phone string
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-FALLBACK',
            'username' => 'fallback_user',
            'name' => 'Fallback User',
            'phone' => 'N/A',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        // But the access record has the real phone number 0711486334
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'fallback_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinutes(10),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertTrue($service->notify($access));

        $smsRequest = SmsRequest::where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame(self::NORMALIZED_PHONE, $smsRequest->recipient);
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);
        Http::assertSent(fn ($request) => str_contains($request->data()['recipient'] ?? '', self::NORMALIZED_PHONE));
    }

    public function test_hotspot_expiry_sms_works_for_unregistered_guest_with_phone_0711486334(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-guest-0711486334'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('guest');
        $this->createWallet($tenant, 10.0);

        // Access has no linked customer (guest voucher session)
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => null,
            'username' => 'guest_voucher_99',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinutes(5),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertTrue($service->notify($access));

        $smsRequest = SmsRequest::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
        $this->assertSame(self::NORMALIZED_PHONE, $smsRequest->recipient);
        $this->assertNull($smsRequest->customer_id);
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);
    }

    public function test_hotspot_expiry_sms_marks_notified_on_async_pending_status_to_prevent_cron_runaway_loop_for_phone_0711486334(): void
    {
        // Provider simulates asynchronous processing or temporary queue delay where status is 'pending'
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'queued',
                'message' => 'Message queued for carrier dispatch',
            ], 202),
        ]);

        $tenant = $this->createBaseTenant('async');
        $this->createWallet($tenant, 10.0);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-ASYNC',
            'username' => 'async_user',
            'name' => 'Async User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'async_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinutes(15),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertTrue($service->notify($access));

        // sms_expiry_notified_at MUST be set to prevent repeated cron loops blasting duplicate SMS
        $this->assertNotNull($access->fresh()->sms_expiry_notified_at);

        // Immediate retry must return false and NOT make another provider call
        $this->assertFalse($service->notify($access->fresh()));
        Http::assertSentCount(1);
    }

    public function test_hotspot_expiry_sms_prevents_concurrent_double_dispatch_for_phone_0711486334(): void
    {
        Http::fake();

        $tenant = $this->createBaseTenant('concurrent');
        $this->createWallet($tenant, 10.0);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-CONC',
            'username' => 'conc_user',
            'name' => 'Concurrent User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'conc_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinutes(5),
            'meta' => json_encode([]),
        ]);

        // Simulate an in-flight cache lock already held on this access ID by another worker
        $lockKey = "hotspot_expiry_sms:lock:{$access->id}";
        $activeLock = Cache::lock($lockKey, 30);
        $this->assertTrue($activeLock->get());

        try {
            $service = app(HotspotExpirySmsService::class);
            // Concurrent execution must be rejected gracefully without sending duplicate SMS
            $this->assertFalse($service->notify($access));
            $this->assertNull($access->fresh()->sms_expiry_notified_at);
            Http::assertNothingSent();
        } finally {
            $activeLock->release();
        }
    }

    public function test_hotspot_expiry_sms_fails_gracefully_when_sms_wallet_has_zero_balance_for_phone_0711486334(): void
    {
        Http::fake();

        $tenant = $this->createBaseTenant('empty-wallet');
        $this->createWallet($tenant, 0.0); // Zero balance

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-EMPTY',
            'username' => 'empty_wallet_user',
            'name' => 'Empty Wallet User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'empty_wallet_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinutes(5),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertFalse($service->notify($access));

        // Crucial: notification flag must remain null so future retry can succeed once wallet is funded
        $this->assertNull($access->fresh()->sms_expiry_notified_at);
        $this->assertSame(0, SmsRequest::where('customer_id', $customer->id)->count());
        Http::assertNothingSent();
    }

    public function test_hotspot_expiry_sms_sanitizes_malicious_newlines_and_truncates_long_names_for_phone_0711486334(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-sanitize-0711486334'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('sanitize');
        $this->createWallet($tenant, 10.0);

        // Name with newlines, carriage returns, tabs, and 80+ chars (within DB column limit) to test sanitization and truncation
        $maliciousName = "John Doe\r\n\tVictim\r\n" . str_repeat('Padding', 10);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-SAN',
            'username' => 'san_user',
            'name' => $maliciousName,
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'san_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertTrue($service->notify($access));

        $smsRequest = SmsRequest::where('customer_id', $customer->id)->firstOrFail();
        // Assert no newlines or carriage returns leaked into message
        $this->assertStringNotContainsString("\r", $smsRequest->message);
        $this->assertStringNotContainsString("\n", $smsRequest->message);
        // Name must be sanitized and truncated to 30 characters
        $this->assertStringContainsString('Hi John Doe Victim PaddingPadding! Your Hotspot hotspot session expired.', $smsRequest->message);
    }

    public function test_hotspot_expiry_sms_resolves_tenant_id_from_customer_fallback_when_access_tenant_id_is_null_for_phone_0711486334(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'ts-tenant-fallback-0711486334'],
            ], 200),
        ]);

        $tenant = $this->createBaseTenant('tenant-fallback');
        $this->createWallet($tenant, 10.0);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'HST-TF',
            'username' => 'tf_user',
            'name' => 'Tenant Fallback User',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        // Access record is missing tenant_id (null)
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => 'tf_user',
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => Carbon::now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        // Explicitly simulate missing access->tenant_id
        $access->tenant_id = null;

        $service = app(HotspotExpirySmsService::class);
        $this->assertTrue($service->notify($access));

        $smsRequest = SmsRequest::where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame($tenant->id, $smsRequest->tenant_id);
    }

    public function test_hotspot_expiry_sms_skips_unpersisted_access_model(): void
    {
        Http::fake();

        $access = new HotspotAccess([
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
        ]);

        $service = app(HotspotExpirySmsService::class);
        $this->assertFalse($service->notify($access));
        Http::assertNothingSent();
    }
}
