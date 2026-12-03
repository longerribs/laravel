<?php

namespace Tests\Feature;

use App\Models\PlatformInvoice;
use App\Models\PlatformLicensePayment;
use App\Models\AiTenantMonthlyUsage;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\Licensing\FxRateService;
use App\Services\Licensing\PlatformLicensingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlatformLicensingAndBillingTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::first() ?? Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'AlphaConnect Test Tenant',
            'slug' => 'alphaconnect-test',
            'status' => 'active',
            'phone' => '254712345678',
            'currency' => 'KES',
        ]);

        $this->user = User::firstOrCreate(
            ['email' => 'admin-test@alphaconnect.co.ke'],
            [
                'name' => 'Admin Test',
                'password' => bcrypt('password'),
            ]
        );

        TenantUser::firstOrCreate(
            ['tenant_id' => $this->tenant->id, 'user_id' => $this->user->id],
            ['role' => 'owner', 'status' => 'active']
        );
    }

    public function test_tenant_license_initializes_with_14_day_trial(): void
    {
        TenantLicense::where('tenant_id', $this->tenant->id)->delete();

        $licensingService = app(PlatformLicensingService::class);
        $license = $licensingService->getOrInitLicense($this->tenant);

        $this->assertInstanceOf(TenantLicense::class, $license);
        $this->assertEquals('trial', $license->status);
        $this->assertTrue($license->isTrialActive());
        $this->assertFalse($license->isExpired());
        $this->assertGreaterThanOrEqual(13, $license->daysRemainingInTrial());
    }

    public function test_fx_rate_service_returns_valid_rate(): void
    {
        $fxService = app(FxRateService::class);
        $fxData = $fxService->getUsdToKesRate();

        $this->assertIsArray($fxData);
        $this->assertArrayHasKey('rate', $fxData);
        $this->assertGreaterThan(50, $fxData['rate']);
    }

    public function test_generates_invoice_with_frozen_historical_fx_and_line_items(): void
    {
        $licensingService = app(PlatformLicensingService::class);
        $invoice = $licensingService->generateUpcomingInvoice($this->tenant);

        $this->assertInstanceOf(PlatformInvoice::class, $invoice);
        $this->assertEquals('pending', $invoice->status);
        $this->assertEquals(4.00, (float) $invoice->base_amount_usd);
        $this->assertGreaterThan(0, (float) $invoice->exchange_rate);
        $this->assertGreaterThan(0, (float) $invoice->total_amount_kes);

        // Verify line items
        $this->assertGreaterThanOrEqual(1, $invoice->items()->count());
        $licenseItem = $invoice->items()->where('service_type', 'license')->first();
        $this->assertNotNull($licenseItem);
        $this->assertEquals('USD', $licenseItem->currency);
    }

    public function test_database_rejects_duplicate_tenant_billing_cycles(): void
    {
        $invoice = app(PlatformLicensingService::class)->generateUpcomingInvoice($this->tenant);
        $duplicate = $invoice->replicate();
        $duplicate->invoice_number = 'ALN-INV-DUP-'.Str::upper(Str::random(8));

        $this->expectException(QueryException::class);
        $duplicate->save();
    }

    public function test_free_trial_lead_invoice_starts_after_trial_ends(): void
    {
        $licensingService = app(PlatformLicensingService::class);
        $license = $licensingService->getOrInitLicense($this->tenant);

        // Set trial to end in 3 days (within 5-day lead window)
        $trialEnd = Carbon::now()->addDays(3);
        $license->update([
            'status' => 'trial',
            'trial_starts_at' => Carbon::now()->subDays(11),
            'trial_ends_at' => $trialEnd,
            'current_period_starts_at' => Carbon::now()->subDays(11),
            'current_period_ends_at' => $trialEnd,
        ]);
        $this->tenant = $this->tenant->fresh();

        // Clear existing test invoices
        PlatformInvoice::where('tenant_id', $this->tenant->id)->delete();

        $invoice = $licensingService->generateUpcomingInvoice($this->tenant);

        $this->assertInstanceOf(PlatformInvoice::class, $invoice);
        $this->assertEquals('pending', $invoice->status);
        $this->assertEquals($trialEnd->toDateString(), $invoice->due_date->toDateString());
        $this->assertEquals($trialEnd->toDateString(), $invoice->billing_cycle_start->toDateString());
        $this->assertEquals($trialEnd->copy()->addDays(30)->toDateString(), $invoice->billing_cycle_end->toDateString());
    }

    public function test_strict_expiry_anchor_rule_on_payment(): void
    {
        $licensingService = app(PlatformLicensingService::class);
        $license = $licensingService->getOrInitLicense($this->tenant);

        // Set fixed current expiry
        $fixedExpiry = Carbon::now()->addDays(2);
        $license->update([
            'status' => 'active',
            'current_period_ends_at' => $fixedExpiry,
        ]);

        $invoice = $licensingService->generateUpcomingInvoice($this->tenant);

        // Process payment
        $payment = $licensingService->processLicensePayment($invoice, 'demo', [
            'transaction_ref' => 'TEST-REF-'.uniqid(),
        ]);

        $this->assertEquals('completed', $payment->status);

        $freshInvoice = $invoice->fresh();
        $this->assertEquals('complete', $freshInvoice->status);
        $this->assertNotNull($freshInvoice->paid_at);

        $freshLicense = $license->fresh();
        $this->assertEquals('active', $freshLicense->status);

        // Expected next expiry = previous fixedExpiry + 30 days
        $expectedExpiry = (clone $fixedExpiry)->addDays(30);
        $this->assertEquals($expectedExpiry->toDateString(), $freshLicense->current_period_ends_at->toDateString());
    }

    public function test_pending_invoice_snapshot_is_not_changed_by_billing_page_repair(): void
    {
        $invoice = app(PlatformLicensingService::class)->generateUpcomingInvoice($this->tenant);
        $invoice->items()->where('service_type', 'elara_ai')->delete();
        $amountBefore = (float) $invoice->fresh()->total_amount_kes;

        $this->actingAs($this->user)->get(route('billing.index'))->assertOk();

        $this->assertDatabaseMissing('platform_invoice_items', [
            'platform_invoice_id' => $invoice->id,
            'service_type' => 'elara_ai',
        ]);
        $this->assertEquals($amountBefore, (float) $invoice->fresh()->total_amount_kes);
    }

    public function test_platform_billing_and_invoices_routes_are_accessible(): void
    {
        $this->actingAs($this->user);

        $responseBilling = $this->get(route('billing.index'));
        $responseBilling->assertStatus(200);

        $responseInvoices = $this->get(route('platform.invoices.index'));
        $responseInvoices->assertStatus(200);
    }

    public function test_subscriber_payments_route_is_accessible(): void
    {
        $this->actingAs($this->user);

        $responsePayments = $this->get(route('payments.index'));
        $responsePayments->assertStatus(200);
    }

    public function test_invoice_pdf_download_renders_html_with_details(): void
    {
        $this->actingAs($this->user);

        AiTenantMonthlyUsage::create([
            'tenant_id' => $this->tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 3,
            'prompt_tokens' => 1200,
            'completion_tokens' => 300,
            'total_tokens' => 1500,
            'total_cost_usd' => 0.02,
            'total_cost_kes' => 2.60,
        ]);

        $licensingService = app(PlatformLicensingService::class);
        $invoice = $licensingService->generateUpcomingInvoice($this->tenant);

        $responsePdf = $this->get(route('platform.invoices.pdf', $invoice->id));
        $responsePdf->assertStatus(200);
        $responsePdf->assertSee($invoice->invoice_number);
        $responsePdf->assertSee('Carrier-Grade ISP Infrastructure');
        $responsePdf->assertSee('Usage month: '.now()->format('Y-m'));
        $responsePdf->assertSee('Allocated: 1,500 tokens across 3 requests');
    }

    public function test_mpesa_underpayment_does_not_settle_platform_invoice(): void
    {
        Cache::put('fx_rate_usd_kes', [
            'rate' => 130.00,
            'provider' => 'TestFallback',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ], 3600);
        $invoice = app(PlatformLicensingService::class)->generateUpcomingInvoice($this->tenant);
        $expectedAmount = (int) round((float) $invoice->total_amount_kes);
        $payment = PlatformLicensePayment::create([
            'tenant_id' => $this->tenant->id,
            'platform_invoice_id' => $invoice->id,
            'amount_kes' => $invoice->total_amount_kes,
            'payment_method' => 'mpesa',
            'transaction_ref' => 'LIC-STK-UNDERPAY',
            'phone_number' => $this->tenant->phone,
            'checkout_request_id' => 'CHECKOUT-UNDERPAY',
            'status' => 'pending',
        ]);

        app(PlatformLicensingService::class)->handleMpesaCallback([
            'CheckoutRequestID' => $payment->checkout_request_id,
            'ResultCode' => 0,
            'ResultDesc' => 'Success',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'RCPTUNDER'],
                ['Name' => 'Amount', 'Value' => $expectedAmount - 1],
            ]],
        ]);

        $this->assertEquals('failed', $payment->fresh()->status);
        $this->assertStringContainsString('amount mismatch', strtolower($payment->fresh()->provider_result_desc));
        $this->assertEquals('pending', $invoice->fresh()->status);
        $this->assertEquals('trial', TenantLicense::where('tenant_id', $this->tenant->id)->first()->status);
    }

    public function test_mpesa_payment_settles_when_callback_matches_rounded_stk_amount(): void
    {
        Cache::put('fx_rate_usd_kes', [
            'rate' => 130.00,
            'provider' => 'TestFallback',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ], 3600);
        $invoice = app(PlatformLicensingService::class)->generateUpcomingInvoice($this->tenant);
        $requestedAmount = (int) round((float) $invoice->total_amount_kes);
        $payment = PlatformLicensePayment::create([
            'tenant_id' => $this->tenant->id,
            'platform_invoice_id' => $invoice->id,
            'amount_kes' => $invoice->total_amount_kes,
            'payment_method' => 'mpesa',
            'transaction_ref' => 'LIC-STK-EXACT',
            'phone_number' => $this->tenant->phone,
            'checkout_request_id' => 'CHECKOUT-EXACT',
            'status' => 'pending',
        ]);

        app(PlatformLicensingService::class)->handleMpesaCallback([
            'CheckoutRequestID' => $payment->checkout_request_id,
            'ResultCode' => 0,
            'ResultDesc' => 'Success',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'RCPTEXACT'],
                ['Name' => 'Amount', 'Value' => $requestedAmount],
            ]],
        ]);

        $this->assertEquals('completed', $payment->fresh()->status);
        $this->assertEquals('complete', $invoice->fresh()->status);
        $this->assertEquals('active', TenantLicense::where('tenant_id', $this->tenant->id)->first()->status);
    }

    public function test_expired_license_shows_gated_dashboard(): void
    {
        $this->actingAs($this->user);

        $licensingService = app(PlatformLicensingService::class);
        $license = $licensingService->getOrInitLicense($this->tenant);

        // Mark license as expired
        $license->update([
            'status' => 'expired',
            'current_period_ends_at' => now()->subDay(),
        ]);

        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);

        // Check Inertia prop licenseState.is_expired = true
        $page = $response->viewData('page');
        $this->assertTrue($page['props']['licenseState']['is_expired']);
    }

    public function test_expired_license_blocks_access_to_operational_routes(): void
    {
        $this->actingAs($this->user);

        $licensingService = app(PlatformLicensingService::class);
        $license = $licensingService->getOrInitLicense($this->tenant);

        // Mark license as expired
        $license->update([
            'status' => 'expired',
            'current_period_ends_at' => now()->subDay(),
        ]);

        // Attempting to visit customers / routers should redirect to dashboard
        $response = $this->get(route('customers.index'));
        $response->assertRedirect(route('dashboard'));

        $responseRouters = $this->get(route('routers.index'));
        $responseRouters->assertRedirect(route('dashboard'));

        // Attempting JSON request returns 403 Forbidden
        $responseJson = $this->getJson(route('customers.index'));
        $responseJson->assertStatus(403);
        $responseJson->assertJsonFragment(['error' => 'license_expired']);
    }
}
