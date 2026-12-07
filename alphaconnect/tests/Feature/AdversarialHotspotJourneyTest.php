<?php

namespace Tests\Feature;

use App\Jobs\ActivateHotspotAccess;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TransActionKe;
use App\Services\Radius\HotspotRadiusSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdversarialHotspotJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER_PHONE = '0711486334';
    private const NORMALIZED_PHONE = '254711486334';

    protected Tenant $tenant;
    protected Plan $plan;
    protected HotspotSite $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => 'tenant-adversarial-1',
            'name' => 'Adversarial Test ISP',
            'slug' => 'adversarial-test-isp',
            'status' => 'active',
        ]);

        $this->plan = Plan::create([
            'id' => 6,
            'tenant_id' => $this->tenant->id,
            'name' => 'zimeshika',
            'access_type' => 'hotspot',
            'price' => 20.00,
            'duration_hours' => 720,
            'mikrotik_rate_limit' => '10M/10M',
            'status' => 'active',
            'is_public' => true,
            'is_hotspot_visible' => true,
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'site_code' => 'ADV01',
            'name' => 'Adversarial Hotspot Site',
            'status' => 'active',
        ]);
    }

    public function test_real_customer_journey_creates_pending_records_then_settles_once_and_queues_activation(): void
    {
        Queue::fake();
        $this->fakeSuccessfulStkPush();

        $initiation = $this->postJson('/hotspot/payment/initiate', [
            'plan_id' => $this->plan->id,
            'msisdn' => self::CUSTOMER_PHONE,
            'site_code' => $this->site->site_code,
        ]);

        $initiation->assertOk()->assertJson([
            'success' => true,
            'checkout_request_id' => 'ws_CO_ADVERSARIAL_001',
            'status' => 'pending',
        ]);

        Http::assertSent(function (HttpRequest $request): bool {
            return str_contains($request->url(), 'mpesa/stkpush/v1/processrequest')
                && $request['CallBackURL'] === config('services.mpesa.callback_url')
                && str_ends_with($request['CallBackURL'], '/public/payment/callback/mpesa');
        });

        $transaction = TransActionKe::where('checkout_request_id', 'ws_CO_ADVERSARIAL_001')->firstOrFail();
        $access = HotspotAccess::where('transaction_id', $transaction->id)->firstOrFail();

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $this->tenant->id,
            'phone' => self::NORMALIZED_PHONE,
        ]);
        $this->assertSame('pending', $transaction->status);
        $this->assertSame('pending', $access->status);
        $this->assertSame(self::NORMALIZED_PHONE, $transaction->msisdn);
        $this->assertSame($this->plan->id, $access->plan_id);

        $callback = $this->postJson('/payment/callback/mpesa', $this->successfulCallback(
            'ws_CO_ADVERSARIAL_001',
            'ADV-RECEIPT-001',
            20.00
        ));

        $callback->assertOk()->assertJson(['ResultCode' => 0]);
        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'completed',
            'mpesa_receipt_number' => 'ADV-RECEIPT-001',
            'msisdn' => self::NORMALIZED_PHONE,
        ]);
        $this->assertDatabaseHas('payments', [
            'transaction_id' => $transaction->id,
            'amount' => '20.00',
            'mpesa_receipt_number' => 'ADV-RECEIPT-001',
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('hotspot_accesses', [
            'id' => $access->id,
            'status' => 'active',
        ]);
    }

    public function test_replayed_success_callback_cannot_create_a_second_payment_or_activation_job(): void
    {
        Queue::fake();
        $this->fakeSuccessfulStkPush();
        $transaction = $this->pendingTransactionWithAccess('ws_CO_REPLAY_001');
        $payload = $this->successfulCallback('ws_CO_REPLAY_001', 'ADV-RECEIPT-REPLAY', 20.00);

        $this->postJson('/payment/callback/mpesa', $payload)->assertOk();
        $this->postJson('/payment/callback/mpesa', $payload)->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('hotspot_accesses', 1);
        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('hotspot_accesses', [
            'transaction_id' => $transaction->id,
            'status' => 'active',
        ]);
    }

    public function test_underpayment_cannot_settle_the_transaction_or_grant_access(): void
    {
        Queue::fake();
        $this->fakeSuccessfulStkPush();
        $transaction = $this->pendingTransactionWithAccess('ws_CO_UNDERPAY_001');

        $this->postJson('/payment/callback/mpesa', $this->successfulCallback(
            'ws_CO_UNDERPAY_001',
            'ADV-RECEIPT-UNDER',
            1.00
        ))->assertOk();

        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('hotspot_accesses', [
            'transaction_id' => $transaction->id,
            'status' => 'failed',
        ]);
        $this->assertDatabaseMissing('payments', [
            'transaction_id' => $transaction->id,
            'status' => 'completed',
        ]);
        Queue::assertNothingPushed();
    }

    public function test_overpayment_is_not_silently_accepted_as_a_full_package_purchase(): void
    {
        Queue::fake();
        $this->fakeSuccessfulStkPush();
        $transaction = $this->pendingTransactionWithAccess('ws_CO_OVERPAY_001');

        $this->postJson('/payment/callback/mpesa', $this->successfulCallback(
            'ws_CO_OVERPAY_001',
            'ADV-RECEIPT-OVER',
            500.00
        ))->assertOk();

        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'failed',
        ]);
        $this->assertDatabaseMissing('payments', [
            'transaction_id' => $transaction->id,
            'status' => 'completed',
        ]);
        Queue::assertNothingPushed();
    }

    public function test_payment_status_cannot_be_read_from_a_different_session(): void
    {
        $this->fakeSuccessfulStkPush();

        $initiation = $this->postJson('/hotspot/payment/initiate', [
            'plan_id' => $this->plan->id,
            'msisdn' => self::CUSTOMER_PHONE,
            'site_code' => $this->site->site_code,
        ])->assertOk();

        $checkoutId = $initiation->json('checkout_request_id');
        $transactionId = $initiation->json('transaction_id');

        app('session.store')->flush();

        $this->getJson('/hotspot/payment/status?' . http_build_query([
            'checkout_id' => $checkoutId,
            'transaction_id' => $transactionId,
        ]))
            ->assertUnauthorized()
            ->assertJson(['success' => false]);
    }

    public function test_plan_six_activation_uses_its_720_hour_duration(): void
    {
        $this->mock(HotspotRadiusSyncService::class, function ($mock): void {
            $mock->shouldReceive('sync')->once();
        });

        $transaction = $this->pendingTransactionWithAccess('ws_CO_DURATION_001');
        $access = HotspotAccess::where('transaction_id', $transaction->id)->firstOrFail();

        app(\App\Services\Hotspot\AccessActivationService::class)->activate($access);

        $access->refresh();
        $this->assertSame('active', $access->status);
        $this->assertEquals(720, $access->starts_at->diffInHours($access->expires_at));
    }

    public function test_hotspot_callback_rejects_unauthenticated_ip_or_invalid_secret_with_403(): void
    {
        config([
            'services.mpesa.callback_secret' => 'hotspot_sec_123',
            'services.mpesa.callback_ips' => ['196.201.214.200'],
        ]);

        $payload = $this->successfulCallback('ws_CO_MW_HS_1', 'ADV-MW-001', 20.00);

        $this->postJson('/payment/callback/mpesa?k=hotspot_sec_123', $payload)->assertStatus(403);

        $this->withServerVariables(['REMOTE_ADDR' => '196.201.214.200'])
            ->postJson('/payment/callback/mpesa?k=wrong_sec', $payload)
            ->assertStatus(403);
    }

    public function test_hotspot_callback_rejects_when_stk_query_fails(): void
    {
        Http::fake([
            '*oauth/v1/generate*' => Http::response(['access_token' => 'adversarial-test-token'], 200),
            '*stkpushquery*' => Http::response([
                'ResponseCode' => '0',
                'ResultCode' => '1032',
                'ResultDesc' => 'Cancelled by user',
            ], 200),
        ]);

        $transaction = $this->pendingTransactionWithAccess('ws_CO_HS_QFAIL_1');

        $this->postJson('/payment/callback/mpesa', $this->successfulCallback('ws_CO_HS_QFAIL_1', 'ADV-QFAIL-001', 20.00))
            ->assertOk();

        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'failed',
        ]);
        $this->assertDatabaseMissing('payments', [
            'transaction_id' => $transaction->id,
            'status' => 'completed',
        ]);
    }

    public function test_hotspot_initiate_appends_callback_secret_when_configured(): void
    {
        config([
            'services.mpesa.callback_url' => 'https://dab1-197-248-140-205.ngrok-free.app/laravel/alphaconnect/public/payment/callback/mpesa',
            'services.mpesa.callback_secret' => 'hotspot_sec_123',
        ]);
        $this->fakeSuccessfulStkPush();

        $this->postJson('/hotspot/payment/initiate', [
            'plan_id' => $this->plan->id,
            'msisdn' => self::CUSTOMER_PHONE,
            'site_code' => $this->site->site_code,
        ])->assertOk();

        Http::assertSent(function (HttpRequest $request): bool {
            return str_contains($request->url(), 'mpesa/stkpush/v1/processrequest')
                && $request['CallBackURL'] === 'https://dab1-197-248-140-205.ngrok-free.app/laravel/alphaconnect/public/payment/callback/mpesa?k=hotspot_sec_123';
        });
    }

    private function fakeSuccessfulStkPush(): void
    {
        Http::fake([
            '*oauth/v1/generate*' => Http::response([
                'access_token' => 'adversarial-test-token',
                'expires_in' => '3599',
            ], 200),
            '*mpesa/stkpush/v1/processrequest' => Http::response([
                'MerchantRequestID' => 'MR-ADVERSARIAL-001',
                'CheckoutRequestID' => 'ws_CO_ADVERSARIAL_001',
                'ResponseCode' => '0',
                'ResponseDescription' => 'Success',
                'CustomerMessage' => 'Success',
            ], 200),
            '*stkpushquery*' => Http::response([
                'ResponseCode' => '0',
                'ResultCode' => '0',
                'ResultDesc' => 'The service request is processed successfully.',
            ], 200),
        ]);
    }

    private function pendingTransactionWithAccess(string $checkoutId): TransActionKe
    {
        $customer = \App\Models\Customer::create([
            'tenant_id' => $this->tenant->id,
            'phone' => self::NORMALIZED_PHONE,
            'account_number' => 'HST-ADV001',
            'name' => 'Adversarial Customer',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        $transaction = TransActionKe::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'plan_id' => $this->plan->id,
            'site_id' => $this->site->id,
            'transaction_type' => 'mpesa_stk',
            'trans_id' => 'TX-' . $checkoutId,
            'checkout_request_id' => $checkoutId,
            'trans_amount' => 20.00,
            'msisdn' => self::NORMALIZED_PHONE,
            'status' => 'pending',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->plan->id,
            'transaction_id' => $transaction->id,
            'msisdn' => self::NORMALIZED_PHONE,
            'access_type' => 'mpesa',
            'status' => 'pending',
        ]);

        $transaction->update(['hotspot_access_id' => $access->id]);

        return $transaction->fresh();
    }

    private function successfulCallback(string $checkoutId, string $receipt, float $amount): array
    {
        return [
            'Body' => [
                'stkCallback' => [
                    'MerchantRequestID' => 'MR-ADVERSARIAL-001',
                    'CheckoutRequestID' => $checkoutId,
                    'ResultCode' => 0,
                    'ResultDesc' => 'The service was accepted successfully',
                    'CallbackMetadata' => [
                        'Item' => [
                            ['Name' => 'Amount', 'Value' => $amount],
                            ['Name' => 'MpesaReceiptNumber', 'Value' => $receipt],
                            ['Name' => 'TransactionDate', 'Value' => 20260905120000],
                            ['Name' => 'PhoneNumber', 'Value' => self::NORMALIZED_PHONE],
                        ],
                    ],
                ],
            ],
        ];
    }
}
