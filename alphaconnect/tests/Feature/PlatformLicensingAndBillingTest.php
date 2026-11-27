<?php

namespace Tests\Feature;

use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\Licensing\FxRateService;
use App\Services\Licensing\PlatformLicensingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $licensingService = app(PlatformLicensingService::class);
        $invoice = $licensingService->generateUpcomingInvoice($this->tenant);

        $responsePdf = $this->get(route('platform.invoices.pdf', $invoice->id));
        $responsePdf->assertStatus(200);
        $responsePdf->assertSee($invoice->invoice_number);
        $responsePdf->assertSee('Carrier-Grade ISP Infrastructure');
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
