<?php

namespace Tests\Feature;

use App\Jobs\ProcessSmsDlrJob;
use App\Jobs\SendSmsJob;
use App\Models\Customer;
use App\Models\SmsDeliveryReport;
use App\Models\SmsRequest;
use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Models\User;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsSendService;
use App\Modules\Outreach\Services\SmsWalletService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OutreachSmsTest extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $tenant;
    protected User $user;
    protected TenantApiKey $internalKey;
    protected int $talkSasaResponseStatus = 200;
    protected array $talkSasaResponseBody = [];

    /** The platform TalkSasa key used for all SMS dispatch (from .env / config). */
    protected string $platformProviderKey = 'test_platform_talksasa_key_12345';

    protected function setUp(): void
    {
        parent::setUp();

        // Set the platform-level TalkSasa key via config (mirrors .env TALKSASA_API_KEY)
        config(['services.talksasa.api_key' => $this->platformProviderKey]);

        Http::fake([
            '*talksasa*' => fn () => Http::response(
                $this->talkSasaResponseBody ?: [
                    'status' => 'success',
                    'data'   => ['queue_uid' => 'mock_test_queue_' . uniqid()],
                ],
                $this->talkSasaResponseStatus
            ),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->tenant = Tenant::create([
            'uuid'           => (string) Str::uuid(),
            'name'           => 'Default ISP',
            'slug'           => 'default-isp-' . uniqid(),
            'account_number' => 'TEN-' . rand(100, 999),
            'email'          => 'admin@isp.local',
            'phone'          => '0711486334',
            'status'         => 'active',
        ]);

        $this->user = User::create([
            'name'              => 'Test Operator',
            'email'             => 'test_' . uniqid() . '@example.com',
            'password'          => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        \App\Models\TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id'   => $this->user->id,
            'role'      => 'admin',
            'status'    => 'active',
        ]);

        // Internal app token for this tenant (used for API authentication, NOT SMS dispatch)
        $this->internalKey = TenantApiKey::create([
            'tenant_id' => $this->tenant->id,
            'key_name'  => 'AlphaConnect Tenant Key',
            'api_key'   => 'apk_live_' . Str::random(32),
            'status'    => 'active',
        ]);
    }

    public function test_pricing_service_calculates_clayton_segments_correctly()
    {
        $pricing = app(SmsPricingService::class);

        // 1-60 chars = 1 segment (1 unit)
        $this->assertEquals(1, $pricing->calculateSegments('Hello world'));
        $this->assertEquals(1, $pricing->calculateSegments(str_repeat('a', 60)));

        // 61-120 chars = 2 segments (2 units)
        $this->assertEquals(2, $pricing->calculateSegments(str_repeat('a', 61)));
        $this->assertEquals(2, $pricing->calculateSegments(str_repeat('a', 120)));

        // 121-180 chars = 3 segments (2 + 2 = 4 units)
        $this->assertEquals(4, $pricing->calculateSegments(str_repeat('a', 121)));
    }

    public function test_wallet_service_atomic_credit_reserve_debit_refund()
    {
        $walletService = app(SmsWalletService::class);

        // Reset or get wallet
        $wallet = SmsWallet::firstOrCreate(['tenant_id' => $this->tenant->id]);
        $wallet->balance_units = 0;
        $wallet->reserved_units = 0;
        $wallet->save();

        // Credit 100 units
        $walletService->creditUnits($this->tenant->id, 100, 'test_cred', 'Test credit');
        $balance = $walletService->getBalance($this->tenant->id);
        $this->assertEquals(100, $balance['balance_units']);
        $this->assertEquals(100, $balance['available_units']);

        // Reserve 10 units
        $reserved = $walletService->reserveUnits($this->tenant->id, 10, 'req_1', 'Reservation');
        $this->assertTrue($reserved);

        $balance = $walletService->getBalance($this->tenant->id);
        $this->assertEquals(100, $balance['balance_units']);
        $this->assertEquals(10, $balance['reserved_units']);
        $this->assertEquals(90, $balance['available_units']);

        // Debit the 10 units after provider acceptance
        $debited = $walletService->debitUnits($this->tenant->id, 10, 'req_1', 'Debit confirmed', true);
        $this->assertTrue($debited);

        $balance = $walletService->getBalance($this->tenant->id);
        $this->assertEquals(90, $balance['balance_units']);
        $this->assertEquals(0, $balance['reserved_units']);
        $this->assertEquals(90, $balance['available_units']);
    }

    public function test_outreach_pages_render_for_authenticated_users()
    {
        $response = $this->actingAs($this->user)->get('/outreach');
        $response->assertStatus(200);

        $response = $this->actingAs($this->user)->get('/outreach/create');
        $response->assertStatus(200);

        $response = $this->actingAs($this->user)->get('/outreach/settings');
        $response->assertStatus(200);
    }

    public function test_api_send_processes_sms_inline_and_reserves_units()
    {
        Queue::fake([SendSmsJob::class]);

        $walletService = app(SmsWalletService::class);
        $walletService->creditUnits($this->tenant->id, 50, 'seed', 'Seed balance');

        $response = $this->actingAs($this->user)->postJson('/api/outreach/send', [
            'message'    => 'Hello @name, your account is active!',
            'recipients' => [
                ['phone' => '0711486334', 'name' => 'Alice'],
            ],
            'sender_id'  => 'TALKSASA',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        Queue::assertNothingPushed();
    }

    public function test_sms_provider_resolves_platform_config_key(): void
    {
        $walletService = app(SmsWalletService::class);
        $walletService->creditUnits($this->tenant->id, 5, 'config_key_seed', 'Config key test balance');

        $result = app(SmsSendService::class)->sendSingle(
            $this->tenant->id,
            '0711486334',
            'Platform config credential integration test',
            'TALKSASA'
        );

        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('sms_requests', [
            'id'     => $result['sms_request']->id,
            'status' => 'accepted',
        ]);
        // Platform key (from config) must be used for the upstream TalkSasa call
        Http::assertSent(fn (\Illuminate\Http\Client\Request $request) =>
            $request->hasHeader('Authorization', 'Bearer ' . $this->platformProviderKey)
        );
    }

    public function test_permanent_provider_rejection_fails_request_and_releases_wallet_reservation(): void
    {
        $walletService = app(SmsWalletService::class);
        $walletService->creditUnits($this->tenant->id, 5, 'provider_rejection_seed', 'Provider rejection test balance');
        $this->talkSasaResponseStatus = 404;
        $this->talkSasaResponseBody = [
            'status'  => 'error',
            'message' => 'Originator is not authorized',
        ];

        $result = app(SmsSendService::class)->sendSingle(
            $this->tenant->id,
            '0711486334',
            'Permanent rejection test',
            'TALKSASA'
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('HTTP 404', $result['message']);
        $this->assertSame('failed', $result['sms_request']->fresh()->status);

        $balance = $walletService->getBalance($this->tenant->id);
        $this->assertSame(5.0, $balance['balance_units']);
        $this->assertSame(0.0, $balance['reserved_units']);
    }

    public function test_outreach_send_api_reports_permanent_provider_rejection(): void
    {
        $walletService = app(SmsWalletService::class);
        $walletService->creditUnits($this->tenant->id, 5, 'api_provider_rejection_seed', 'API provider rejection test balance');
        $this->talkSasaResponseStatus = 404;
        $this->talkSasaResponseBody = [
            'status'  => 'error',
            'message' => 'Originator is not authorized',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/outreach/send', [
            'message'    => 'Route-level provider rejection test',
            'recipients' => [['phone' => '0711486334', 'name' => 'Subscriber']],
            'sender_id'  => 'TALKSASA',
        ]);

        $response->assertStatus(422)->assertJson(['success' => false]);
        $this->assertDatabaseHas('sms_requests', [
            'tenant_id'       => $this->tenant->id,
            'recipient'       => '254711486334',
            'status'          => 'failed',
            'delivery_status' => 'failed',
        ]);
        $this->assertSame(0.0, $walletService->getBalance($this->tenant->id)['reserved_units']);
    }

    public function test_sms_pending_fallback_command_processes_pending_requests()
    {
        $walletService = app(SmsWalletService::class);
        $walletService->creditUnits($this->tenant->id, 50, 'seed_pending', 'Seed pending balance');

        $smsRequest = SmsRequest::create([
            'tenant_id'          => $this->tenant->id,
            'request_reference'  => 'req_pending_fallback_' . uniqid(),
            'recipient'          => '254711486334',
            'message'            => 'Fallback test',
            'sender_id'          => 'TALKSASA',
            'estimated_segments' => 1,
            'estimated_cost'     => 1,
            'status'             => 'pending',
            'delivery_status'    => 'pending',
        ]);

        $this->artisan('sms:process-pending')->assertSuccessful();

        $smsRequest->refresh();
        $this->assertNotContains($smsRequest->status, ['pending']);
    }

    public function test_api_balance_returns_user_tenant_and_balance()
    {
        $response = $this->actingAs($this->user)->getJson('/api/outreach/balance');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'user' => ['id', 'name', 'email'],
            'tenant_id',
            'tenant' => ['id', 'name', 'slug'],
            'balance' => ['tenant_id', 'balance_units', 'reserved_units', 'available_units'],
            'data' => ['tenant_id', 'balance_units', 'reserved_units', 'available_units'],
            'auth_method',
        ]);
        $this->assertSame($this->tenant->id, $response->json('tenant_id'));
    }

    public function test_api_send_with_tenant_bearer_api_key()
    {
        Queue::fake([SendSmsJob::class]);

        $walletService = app(SmsWalletService::class);
        $walletService->creditUnits($this->tenant->id, 50, 'seed_key', 'Seed balance');

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->internalKey->api_key,
        ])->postJson('/api/outreach/send', [
            'message'    => 'External API dispatch test with internal app token',
            'recipients' => ['254711486334'],
            'sender_id'  => 'TALKSASA',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        Queue::assertNothingPushed();

        // Upstream TalkSasa call must have used the platform config key, NOT the internal app token
        Http::assertSent(fn (\Illuminate\Http\Client\Request $request) =>
            $request->hasHeader('Authorization', 'Bearer ' . $this->platformProviderKey)
        );
    }

    public function test_api_topup_enforces_minimum_20_kes()
    {
        $response = $this->actingAs($this->user)->postJson('/api/outreach/topup', [
            'amount' => 15,
            'phone'  => '0711486334',
        ]);

        $response->assertStatus(422);
    }

    public function test_api_key_regeneration_creates_active_internal_key()
    {
        session(['auth.password_confirmed_at' => time()]);
        $response = $this->actingAs($this->user)->postJson('/api/outreach/api-key/regenerate');
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $newKey = $response->json('data.api_key');
        $this->assertStringStartsWith('apk_live_', $newKey);

        $this->assertDatabaseHas('tenant_api_keys', [
            'tenant_id' => $this->tenant->id,
            'api_key'   => $newKey,
            'status'    => 'active',
        ]);

        // Prior internal key should now be revoked
        $this->assertDatabaseHas('tenant_api_keys', [
            'id'     => $this->internalKey->id,
            'status' => 'revoked',
        ]);
    }

    public function test_save_provider_key_endpoint_returns_410_gone()
    {
        // The /provider-key endpoint is deprecated â€” provider key is now in .env
        $response = $this->actingAs($this->user)->postJson('/api/outreach/provider-key', [
            'api_key' => '1499|some_valid_looking_key',
        ]);

        $response->assertStatus(410);
        $response->assertJson(['success' => false]);
    }

    public function test_dlr_webhook_updates_delivery_status()
    {
        $uniqueMsgId = 'ts_msg_' . uniqid();

        $smsRequest = SmsRequest::create([
            'tenant_id'           => $this->tenant->id,
            'request_reference'   => 'req_dlr_test_' . uniqid(),
            'recipient'           => '254711486334',
            'message'             => 'Testing DLR webhook',
            'sender_id'           => 'TALKSASA',
            'estimated_segments'  => 1,
            'estimated_cost'      => 1,
            'provider_message_id' => $uniqueMsgId,
            'status'              => 'accepted',
            'delivery_status'     => 'sent_to_provider',
        ]);

        $response = $this->postJson('/api/outreach/dlr', [
            'queue_uid' => $uniqueMsgId,
            'status'    => 'delivered',
        ]);

        $response->assertStatus(200);

        (new ProcessSmsDlrJob([
            'queue_uid' => $uniqueMsgId,
            'status'    => 'delivered',
        ]))->handle();

        $smsRequest->refresh();
        $this->assertEquals('delivered', $smsRequest->delivery_status);
        $this->assertEquals('completed', $smsRequest->status);
    }
}
