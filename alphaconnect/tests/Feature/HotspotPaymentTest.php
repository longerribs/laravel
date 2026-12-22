<?php

namespace Tests\Feature;

use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TransActionKe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HotspotPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected Plan $plan;
    protected HotspotSite $site;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            '*oauth/v1/generate*' => Http::response(['access_token' => 'test_token', 'expires_in' => '3599'], 200),
            '*stkpushquery*' => Http::response([
                'ResponseCode' => '0',
                'ResultCode' => '0',
                'ResultDesc' => 'The service request is processed successfully.',
            ], 200),
        ]);

        $this->tenant = Tenant::create([
            'uuid' => 'tenant-test-1',
            'name' => 'AlphaTest ISP',
            'slug' => 'alphatest',
            'status' => 'active',
        ]);

        $this->plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '24HR Unlimited Pass',
            'access_type' => 'hotspot',
            'price' => 50.00,
            'duration_hours' => 24,
            'mikrotik_rate_limit' => '10M/10M',
            'status' => 'active',
            'is_public' => true,
            'is_hotspot_visible' => true,
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'site_code' => 'MOLO01',
            'name' => 'Molo Hotspot Site',
            'status' => 'active',
        ]);
    }

    public function test_it_initiates_stk_push_successfully(): void
    {
        Http::fake([
            '*oauth/v1/generate*' => Http::response([
                'access_token' => 'mock_token_12345',
                'expires_in' => '3599',
            ], 200),
            '*mpesa/stkpush/v1/processrequest' => Http::response([
                'MerchantRequestID' => 'MR-12345',
                'CheckoutRequestID' => 'ws_CO_03092026_TEST123',
                'ResponseCode' => '0',
                'ResponseDescription' => 'Success. Request accepted for processing',
                'CustomerMessage' => 'Success. Request accepted for processing',
            ], 200),
        ]);

        $response = $this->postJson(route('hotspot.payment.initiate'), [
            'plan_id' => $this->plan->id,
            'msisdn' => '0712345678',
            'site_code' => $this->site->site_code,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'checkout_request_id' => 'ws_CO_03092026_TEST123',
            'status' => 'pending',
        ]);

        Http::assertSent(function (\Illuminate\Http\Client\Request $request): bool {
            return str_contains($request->url(), 'mpesa/stkpush/v1/processrequest')
                && $request['TransactionType'] === 'CustomerBuyGoodsOnline'
                && $request['BusinessShortCode'] === config('services.mpesa.business_shortcode')
                && $request['BusinessShortCode'] === config('services.mpesa.shortcode')
                && $request['PartyB'] === config('services.mpesa.till_number');
        });

        $this->assertDatabaseHas('trans_actions_ke', [
            'checkout_request_id' => 'ws_CO_03092026_TEST123',
            'msisdn' => '254712345678',
            'trans_amount' => '50.00',
            'status' => 'pending',
        ]);
    }

    public function test_it_marks_transaction_failed_when_stk_initiation_fails(): void
    {
        Http::fake([
            '*oauth/v1/generate*' => Http::response([
                'access_token' => 'mock_token_12345',
            ], 200),
            '*mpesa/stkpush/v1/processrequest' => Http::response([
                'ResponseCode' => '1',
                'ResponseDescription' => 'Invalid Shortcode',
                'errorMessage' => 'Invalid Shortcode',
            ], 400),
        ]);

        $response = $this->postJson(route('hotspot.payment.initiate'), [
            'plan_id' => $this->plan->id,
            'msisdn' => '0712345678',
            'site_code' => $this->site->site_code,
        ]);

        $response->assertStatus(400);

        $this->assertDatabaseHas('trans_actions_ke', [
            'msisdn' => '254712345678',
            'status' => 'failed',
        ]);
    }

    public function test_it_rejects_plan_from_another_tenant(): void
    {
        $otherTenant = Tenant::create([
            'uuid' => 'tenant-other-99',
            'name' => 'Other ISP',
            'slug' => 'other-isp',
            'status' => 'active',
        ]);

        $foreignPlan = Plan::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign Plan',
            'access_type' => 'hotspot',
            'price' => 100.00,
            'status' => 'active',
        ]);

        $response = $this->postJson(route('hotspot.payment.initiate'), [
            'plan_id' => $foreignPlan->id,
            'msisdn' => '0712345678',
            'site_code' => $this->site->site_code,
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
    }

    public function test_it_processes_daraja_callback_and_activates_access(): void
    {
        $transaction = TransActionKe::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->plan->id,
            'site_id' => $this->site->id,
            'transaction_type' => 'mpesa_stk',
            'trans_id' => 'TX-TEST-001',
            'checkout_request_id' => 'ws_CO_03092026_CALLBACK_TEST',
            'trans_amount' => 50.00,
            'msisdn' => '254712345678',
            'status' => 'pending',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'site_id' => $this->site->id,
            'plan_id' => $this->plan->id,
            'transaction_id' => $transaction->id,
            'msisdn' => '254712345678',
            'access_type' => 'mpesa',
            'status' => 'pending',
        ]);

        $transaction->hotspot_access_id = $access->id;
        $transaction->save();

        $callbackPayload = [
            'Body' => [
                'stkCallback' => [
                    'MerchantRequestID' => 'MR-TEST-99',
                    'CheckoutRequestID' => 'ws_CO_03092026_CALLBACK_TEST',
                    'ResultCode' => 0,
                    'ResultDesc' => 'The service was accepted successfully',
                    'CallbackMetadata' => [
                        'Item' => [
                            ['Name' => 'Amount', 'Value' => 50.00],
                            ['Name' => 'MpesaReceiptNumber', 'Value' => 'QWE1234567'],
                            ['Name' => 'TransactionDate', 'Value' => 20260903120000],
                            ['Name' => 'PhoneNumber', 'Value' => 254712345678],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->postJson(route('payment.callback.mpesa'), $callbackPayload);

        $response->assertStatus(200);
        $response->assertJson(['ResultCode' => 0]);

        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'mpesa_receipt_number' => 'QWE1234567',
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('payments', [
            'transaction_id' => $transaction->id,
            'mpesa_receipt_number' => 'QWE1234567',
            'status' => 'completed',
        ]);
    }

    public function test_it_rejects_callback_with_insufficient_amount(): void
    {
        $transaction = TransActionKe::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->plan->id,
            'transaction_type' => 'mpesa_stk',
            'trans_id' => 'TX-TEST-UNDERPAID',
            'checkout_request_id' => 'ws_CO_UNDERPAID_123',
            'trans_amount' => 50.00,
            'msisdn' => '254712345678',
            'status' => 'pending',
        ]);

        $callbackPayload = [
            'Body' => [
                'stkCallback' => [
                    'CheckoutRequestID' => 'ws_CO_UNDERPAID_123',
                    'ResultCode' => 0,
                    'ResultDesc' => 'Success',
                    'CallbackMetadata' => [
                        'Item' => [
                            ['Name' => 'Amount', 'Value' => 1.00], // Expected 50, sent 1
                            ['Name' => 'MpesaReceiptNumber', 'Value' => 'FAKE12345'],
                            ['Name' => 'PhoneNumber', 'Value' => 254712345678],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->postJson(route('payment.callback.mpesa'), $callbackPayload);

        $response->assertStatus(200);

        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'failed',
        ]);

        $this->assertDatabaseMissing('payments', [
            'transaction_id' => $transaction->id,
            'status' => 'completed',
        ]);
    }

    public function test_it_rejects_duplicate_receipt_number(): void
    {
        $customer = \App\Models\Customer::create([
            'tenant_id' => $this->tenant->id,
            'phone' => '254712345678',
            'account_number' => 'HST-DUP001',
            'name' => 'Duplicate Receipt Customer',
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);

        Payment::create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'amount' => 50.00,
            'mpesa_receipt_number' => 'DUPLICATE123',
            'transaction_ref' => 'REF-001',
            'status' => 'completed',
        ]);

        $transaction = TransActionKe::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->plan->id,
            'transaction_type' => 'mpesa_stk',
            'trans_id' => 'TX-TEST-DUP',
            'checkout_request_id' => 'ws_CO_DUP_123',
            'trans_amount' => 50.00,
            'msisdn' => '254712345678',
            'status' => 'pending',
        ]);

        $callbackPayload = [
            'Body' => [
                'stkCallback' => [
                    'CheckoutRequestID' => 'ws_CO_DUP_123',
                    'ResultCode' => 0,
                    'CallbackMetadata' => [
                        'Item' => [
                            ['Name' => 'Amount', 'Value' => 50.00],
                            ['Name' => 'MpesaReceiptNumber', 'Value' => 'DUPLICATE123'],
                            ['Name' => 'PhoneNumber', 'Value' => 254712345678],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->postJson(route('payment.callback.mpesa'), $callbackPayload);
        $response->assertStatus(200);

        $this->assertDatabaseHas('trans_actions_ke', [
            'id' => $transaction->id,
            'status' => 'failed',
        ]);
    }

    public function test_it_snapshots_cumulative_policy_on_stk_initiation(): void
    {
        config()->set('hotspot.cumulative_packages_enabled', true);

        $plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Pay Cumulative 1Hr',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'price' => 50,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'duration_hours' => 1,
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        Http::fake([
            '*oauth/v1/generate*' => Http::response([
                'access_token' => 'mock_token_12345',
                'expires_in' => '3599',
            ], 200),
            '*mpesa/stkpush/v1/processrequest' => Http::response([
                'MerchantRequestID' => 'MR-CUM-123',
                'CheckoutRequestID' => 'ws_CO_CUM_123',
                'ResponseCode' => '0',
                'ResponseDescription' => 'Success. Request accepted for processing',
                'CustomerMessage' => 'Success. Request accepted for processing',
            ], 200),
        ]);

        $response = $this->postJson(route('hotspot.payment.initiate'), [
            'site_code' => $this->site->site_code,
            'plan_id' => $plan->id,
            'msisdn' => '0712345679',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('hotspot_accesses', [
            'tenant_id' => $this->tenant->id,
            'plan_id' => $plan->id,
            'time_policy' => 'cumulative',
            'quota_seconds' => 3600,
            'used_seconds' => 0,
            'validity_seconds' => 86400,
            'shared_users' => 1,
        ]);

        $access = HotspotAccess::where('plan_id', $plan->id)->firstOrFail();
        $this->assertSame('hotspot_access_'.$access->id, $access->username);
    }

    public function test_cumulative_stk_purchase_is_rejected_while_sales_gate_is_disabled(): void
    {
        config()->set('hotspot.cumulative_packages_enabled', false);

        $plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Gate Disabled Cumulative',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'price' => 50,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $this->postJson(route('hotspot.payment.initiate'), [
            'site_code' => $this->site->site_code,
            'plan_id' => $plan->id,
            'msisdn' => '0712345679',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Cumulative Hotspot packages are not available at this location yet.');

        $this->assertSame(0, TransActionKe::where('plan_id', $plan->id)->count());
        $this->assertSame(0, HotspotAccess::where('plan_id', $plan->id)->count());
    }
}
