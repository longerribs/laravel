<?php

namespace Tests\Feature;

use App\Models\SmsTopupTransaction;
use App\Models\SmsWallet;
use App\Models\SmsWalletLedger;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Models\TenantUser;
use App\Models\User;
use App\Modules\Outreach\Services\SmsPricingService;
use App\Modules\Outreach\Services\SmsWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmsTopupSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const NGROK_BASE_URL = 'https://dab1-197-248-140-205.ngrok-free.app';

    protected Tenant $tenant;
    protected Tenant $otherTenant;
    protected User $tenantUser;
    protected User $superAdmin;
    protected TenantApiKey $apiKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test ISP One',
            'slug' => 'test-isp-one-' . uniqid(),
            'status' => 'active',
        ]);

        $this->otherTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test ISP Two',
            'slug' => 'test-isp-two-' . uniqid(),
            'status' => 'active',
        ]);

        $this->tenantUser = User::create([
            'name' => 'Tenant Admin',
            'email' => 'tenant_' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'is_super_admin' => false,
        ]);

        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->tenantUser->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->superAdmin = User::create([
            'name' => 'Platform Operator',
            'email' => 'operator_' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->is_super_admin = true;
        $this->superAdmin->save();

        $this->apiKey = TenantApiKey::create([
            'tenant_id' => $this->tenant->id,
            'key_name' => 'Tenant Key',
            'api_key' => 'apk_live_' . Str::random(32),
            'status' => 'active',
        ]);

        config([
            'services.mpesa.consumer_key' => 'test_key',
            'services.mpesa.consumer_secret' => 'test_secret',
            'services.mpesa.shortcode' => '3547551',
            'services.mpesa.business_shortcode' => '3547551',
            'services.mpesa.passkey' => 'test_passkey',
            'services.mpesa.sms_topup_callback_url' => self::NGROK_BASE_URL . '/laravel/alphaconnect/public/api/outreach/topup/callback',
        ]);
    }

    private function createPendingTopup(float $amount = 100.0, string $checkoutId = 'ws_CO_TEST_001', ?Tenant $tenant = null): SmsTopupTransaction
    {
        return SmsTopupTransaction::create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'phone' => '254711486334',
            'amount' => $amount,
            'status' => 'pending',
            'checkout_request_id' => $checkoutId,
            'merchant_request_id' => 'MR_TEST_001',
            'markup_type' => 'percentage',
            'markup_value' => 25.00,
        ]);
    }

    private function stkCallbackPayload(string $checkoutId, ?float $amount, ?string $receipt, int $resultCode = 0): array
    {
        $items = [];
        if ($amount !== null) {
            $items[] = ['Name' => 'Amount', 'Value' => $amount];
        }
        if ($receipt !== null) {
            $items[] = ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt];
        }
        $items[] = ['Name' => 'PhoneNumber', 'Value' => 254711486334];
        $items[] = ['Name' => 'TransactionDate', 'Value' => now('Africa/Nairobi')->format('YmdHis')];

        return [
            'Body' => [
                'stkCallback' => [
                    'MerchantRequestID' => 'MR_TEST_001',
                    'CheckoutRequestID' => $checkoutId,
                    'ResultCode' => $resultCode,
                    'ResultDesc' => $resultCode === 0 ? 'The service request is processed successfully.' : 'Cancelled by user',
                    'CallbackMetadata' => ['Item' => $items],
                ],
            ],
        ];
    }

    private function fakeDarajaQuery(string $resultCode = '0'): void
    {
        Http::fake([
            '*oauth/v1/generate*' => Http::response(['access_token' => 'mock_token'], 200),
            '*stkpushquery*' => Http::response([
                'ResponseCode' => '0',
                'ResultCode' => $resultCode,
                'ResultDesc' => $resultCode === '0' ? 'The service request is processed successfully.' : 'Request cancelled by user',
            ], 200),
            '*stkpush/v1/processrequest*' => Http::response([
                'ResponseCode' => '0',
                'CheckoutRequestID' => 'ws_CO_NGROK_001',
                'MerchantRequestID' => 'MR_NGROK_001',
                'CustomerMessage' => 'Success',
            ], 200),
        ]);
    }

    public function test_initiate_stk_push_uses_configured_ngrok_callback_url_with_secret(): void
    {
        config(['services.mpesa.sms_topup_callback_secret' => 'sec_test_123']);
        $this->fakeDarajaQuery();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey->api_key,
        ])->postJson('/api/outreach/topup', [
            'amount' => 100,
            'phone' => '0711486334',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        Http::assertSent(function (HttpRequest $request): bool {
            if (! str_contains($request->url(), 'stkpush/v1/processrequest')) {
                return false;
            }

            return $request['CallBackURL'] === self::NGROK_BASE_URL . '/laravel/alphaconnect/public/api/outreach/topup/callback?k=sec_test_123';
        });
    }

    public function test_forged_callback_with_mismatched_amount_is_rejected_and_credits_nothing(): void
    {
        $this->fakeDarajaQuery('0');
        $txn = $this->createPendingTopup(20.00, 'ws_CO_MISMATCH_1');

        $this->postJson('/api/outreach/topup/callback', $this->stkCallbackPayload('ws_CO_MISMATCH_1', 1000.00, 'QHJ7MISMATCH1'))
            ->assertOk();

        $txn->refresh();
        $this->assertSame('failed', $txn->status);
        $this->assertSame(20.00, (float) $txn->amount);
        $this->assertSame(1000.00, (float) $txn->provider_amount);
        $this->assertSame(0.0, (float) $txn->units_credited);
        $this->assertSame(0.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_forged_callback_with_huge_amount_is_rejected(): void
    {
        $this->fakeDarajaQuery('0');
        $txn = $this->createPendingTopup(20.00, 'ws_CO_HUGE_1');

        $this->postJson('/api/outreach/topup/callback', $this->stkCallbackPayload('ws_CO_HUGE_1', 1000000.00, 'QHJ7HUGE0001'))
            ->assertOk();

        $txn->refresh();
        $this->assertSame('failed', $txn->status);
        $this->assertSame(20.00, (float) $txn->amount);
        $this->assertSame(0.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_callback_with_missing_mpesa_receipt_is_rejected(): void
    {
        $this->fakeDarajaQuery('0');
        $txn = $this->createPendingTopup(100.00, 'ws_CO_NORECEIPT_1');

        $this->postJson('/api/outreach/topup/callback', $this->stkCallbackPayload('ws_CO_NORECEIPT_1', 100.00, null))
            ->assertOk();

        $txn->refresh();
        $this->assertSame('failed', $txn->status);
        $this->assertNull($txn->mpesa_receipt_number);
        $this->assertSame(0.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_replayed_completed_callback_does_not_double_credit(): void
    {
        $this->fakeDarajaQuery('0');
        $txn = $this->createPendingTopup(100.00, 'ws_CO_REPLAY_1');
        $payload = $this->stkCallbackPayload('ws_CO_REPLAY_1', 100.00, 'QHJ7REPLAY01');

        $this->postJson('/api/outreach/topup/callback', $payload)->assertOk();
        $this->postJson('/api/outreach/topup/callback', $payload)->assertOk();

        $expectedUnits = app(SmsPricingService::class)->calculateTopupUnits($this->tenant->id, 100.00);
        $balance = app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units'];

        $this->assertSame($expectedUnits, $balance);
        $this->assertSame(1, SmsWalletLedger::where('tenant_id', $this->tenant->id)->where('entry_type', 'credit')->count());
        $this->assertSame('completed', $txn->fresh()->status);
    }

    public function test_callback_rejected_when_stk_query_reports_failed(): void
    {
        $this->fakeDarajaQuery('1032');
        $txn = $this->createPendingTopup(100.00, 'ws_CO_QUERYFAIL_1');

        $this->postJson('/api/outreach/topup/callback', $this->stkCallbackPayload('ws_CO_QUERYFAIL_1', 100.00, 'QHJ7QFAIL001'))
            ->assertOk();

        $txn->refresh();
        $this->assertSame('failed', $txn->status);
        $this->assertSame(0.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_valid_callback_with_verified_stk_query_credits_exact_requested_units_once(): void
    {
        $this->fakeDarajaQuery('0');
        $txn = $this->createPendingTopup(100.00, 'ws_CO_VALID_1');

        $this->postJson('/api/outreach/topup/callback', $this->stkCallbackPayload('ws_CO_VALID_1', 100.00, 'QHJ7VALID001'))
            ->assertOk()
            ->assertJson(['ResultCode' => 0]);

        $expectedUnits = app(SmsPricingService::class)->calculateTopupUnits($this->tenant->id, 100.00);
        $txn->refresh();

        $this->assertSame('completed', $txn->status);
        $this->assertSame(100.00, (float) $txn->amount);
        $this->assertSame(100.00, (float) $txn->provider_amount);
        $this->assertSame($expectedUnits, (float) $txn->units_credited);
        $this->assertSame('QHJ7VALID001', $txn->mpesa_receipt_number);
        $this->assertNotNull($txn->callback_source_ip);
        $this->assertSame($expectedUnits, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_forged_callback_via_payment_callback_mpesa_fallback_is_also_rejected(): void
    {
        $this->fakeDarajaQuery('0');
        $txn = $this->createPendingTopup(20.00, 'ws_CO_FALLBACK_1');

        $this->postJson('/payment/callback/mpesa', $this->stkCallbackPayload('ws_CO_FALLBACK_1', 50000.00, 'QHJ7FALLBACK'))
            ->assertOk();

        $txn->refresh();
        $this->assertSame('failed', $txn->status);
        $this->assertSame(0.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_tenant_user_and_api_key_cannot_call_award_endpoint(): void
    {
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey->api_key,
        ])->postJson('/api/outreach/award', [
            'tenant_id' => $this->tenant->id,
            'units' => 1000,
        ])->assertStatus(401);

        $this->actingAs($this->tenantUser)
            ->postJson('/api/outreach/award', [
                'tenant_id' => $this->tenant->id,
                'units' => 1000,
            ])
            ->assertStatus(403);

        $this->actingAs($this->superAdmin)
            ->postJson('/api/outreach/award', [
                'tenant_id' => $this->tenant->id,
                'units' => 50,
                'reason' => 'Operator grant',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame(50.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }

    public function test_callback_middleware_rejects_invalid_secret_or_non_allowlisted_ip_with_403(): void
    {
        config([
            'services.mpesa.sms_topup_callback_secret' => 'topup_secret_xyz',
            'services.mpesa.callback_ips' => ['196.201.214.200'],
        ]);

        $payload = $this->stkCallbackPayload('ws_CO_MW_1', 100.00, 'QHJ7MW000001');

        // Wrong IP (127.0.0.1)
        $this->postJson('/api/outreach/topup/callback?k=topup_secret_xyz', $payload)
            ->assertStatus(403);

        // Allowlisted IP, missing secret
        $this->withServerVariables(['REMOTE_ADDR' => '196.201.214.200'])
            ->postJson('/api/outreach/topup/callback', $payload)
            ->assertStatus(403);

        // Allowlisted IP, wrong secret
        $this->withServerVariables(['REMOTE_ADDR' => '196.201.214.200'])
            ->postJson('/api/outreach/topup/callback?k=wrong_secret', $payload)
            ->assertStatus(403);
    }

    public function test_topup_status_is_tenant_scoped(): void
    {
        $this->createPendingTopup(100.00, 'ws_CO_OTHER_TENANT_1', $this->otherTenant);

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey->api_key,
        ])->getJson('/api/outreach/topup/status?checkout_request_id=ws_CO_OTHER_TENANT_1')
            ->assertOk()
            ->assertJson([
                'success' => false,
                'status' => 'not_found',
            ]);
    }

    public function test_transient_stk_query_error_keeps_transaction_pending_and_settles_on_poll_recovery(): void
    {
        $queryCalls = 0;
        Http::fake([
            '*oauth/v1/generate*' => Http::response(['access_token' => 'mock_token'], 200),
            '*stkpushquery*' => function () use (&$queryCalls) {
                $queryCalls++;
                if ($queryCalls === 1) {
                    throw new \RuntimeException('cURL timeout');
                }

                return Http::response([
                    'ResponseCode' => '0',
                    'ResultCode' => '0',
                    'ResultDesc' => 'The service request is processed successfully.',
                ], 200);
            },
        ]);

        $txn = $this->createPendingTopup(100.00, 'ws_CO_TRANSIENT_1');

        $this->postJson('/api/outreach/topup/callback', $this->stkCallbackPayload('ws_CO_TRANSIENT_1', 100.00, 'QHJ7TRANS001'))
            ->assertOk();

        $txn->refresh();
        $this->assertSame('pending', $txn->status);
        $this->assertNotNull($txn->callback_payload);
        $this->assertSame(0.0, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);

        $expectedUnits = app(SmsPricingService::class)->calculateTopupUnits($this->tenant->id, 100.00);

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey->api_key,
        ])->getJson('/api/outreach/topup/status?checkout_request_id=ws_CO_TRANSIENT_1')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'completed',
                'units_credited' => $expectedUnits,
                'mpesa_receipt_number' => 'QHJ7TRANS001',
            ]);

        $this->assertSame($expectedUnits, app(SmsWalletService::class)->getBalance($this->tenant->id)['balance_units']);
    }
}

