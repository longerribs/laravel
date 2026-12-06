<?php

namespace Tests\Feature;

use App\Exceptions\InvoiceSettlementConflictException;
use App\Models\AiTenantMonthlyUsage;
use App\Models\PlatformInvoice;
use App\Models\PlatformInvoiceItem;
use App\Models\PlatformLicensePayment;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\AiMeteredBillingService;
use App\Services\Licensing\FxRateService;
use App\Services\Licensing\PlatformLicensingService;
use App\Services\Payments\DarajaClient;
use App\Services\Sms\TalkSasaSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ElaraFiveDayAiSettlementTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantWithUser(array $tenantAttributes = [], array $licenseAttributes = []): array
    {
        $tenant = Tenant::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'name' => 'Five Day Settlement ISP',
            'slug' => 'five-day-'.uniqid(),
            'status' => 'active',
            'currency' => 'KES',
            'phone' => '254712345678',
            'ai_free_tier_credits' => 0,
            'ai_monthly_budget_ceiling_kes' => 5000.00,
            'ai_pricing_multiplier' => 1.0000,
            'ai_metered_billing_enabled' => true,
        ], $tenantAttributes));

        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $license = TenantLicense::create(array_merge([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'trial_starts_at' => now()->subDays(40),
            'trial_ends_at' => now()->subDays(26),
            'current_period_starts_at' => now()->subDays(27),
            'current_period_ends_at' => now()->addDays(3),
            'auto_renew' => true,
        ], $licenseAttributes));

        return [$tenant, $user, $license];
    }

    private function mockLicensingDependencies(?DarajaClient $darajaMock = null): void
    {
        $fxMock = $this->createMock(FxRateService::class);
        $fxMock->method('getUsdToKesRate')->willReturn([
            'rate' => 130.00,
            'provider' => 'TestFX',
            'timestamp' => now(),
            'is_fallback' => false,
        ]);
        $this->app->instance(FxRateService::class, $fxMock);

        $smsMock = $this->createMock(TalkSasaSmsService::class);
        $smsMock->method('sendSms')->willReturn(['success' => true, 'message' => 'OK']);
        $this->app->instance(TalkSasaSmsService::class, $smsMock);

        if ($darajaMock) {
            $this->app->instance(DarajaClient::class, $darajaMock);
        }
    }

    public function test_quote_detects_post_snapshot_usage_and_stale_quote_returns_409_without_sending_stk(): void
    {
        $darajaMock = $this->createMock(DarajaClient::class);
        $darajaMock->expects($this->never())->method('initiateStkPush');
        $this->mockLicensingDependencies($darajaMock);

        [$tenant, $user] = $this->createTenantWithUser();

        $usage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 5,
            'prompt_tokens' => 5000,
            'completion_tokens' => 1000,
            'total_tokens' => 6000,
            'total_cost_usd' => 0.15,
            'total_cost_kes' => 20.00,
        ]);

        /** @var PlatformLicensingService $service */
        $service = app(PlatformLicensingService::class);
        $service->processDailyBillingCycles();

        $invoice = PlatformInvoice::where('tenant_id', $tenant->id)->firstOrFail();
        $initialTotal = (float) $invoice->total_amount_kes;

        // Simulate 5-day post-snapshot AI usage
        $usage->update([
            'metered_queries_count' => 10,
            'prompt_tokens' => 10000,
            'completion_tokens' => 2500,
            'total_tokens' => 12500,
            'total_cost_usd' => 0.92,
            'total_cost_kes' => 120.00,
            'is_invoiced' => false,
        ]);

        $quoteResponse = $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->postJson(route('platform.invoices.ai_quote', $invoice->id));

        $quoteResponse->assertOk()
            ->assertJsonPath('ai_true_up_kes', 100);
        $this->assertEquals($initialTotal + 100, (float) $quoteResponse->json('new_total_kes'));

        // Invoice itself is not mutated by quote
        $this->assertEquals($initialTotal, (float) $invoice->fresh()->total_amount_kes);

        // Attempt to pay with stale quote total
        $payResponse = $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->postJson(route('platform.invoices.pay', $invoice->id), [
                'payment_method' => 'mpesa',
                'phone_number' => '0712345678',
                'quoted_total_kes' => $initialTotal,
            ]);

        $payResponse->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'amount_changed');
        $this->assertEquals($initialTotal + 100, (float) $payResponse->json('quote.new_total_kes'));

        $this->assertDatabaseCount('platform_license_payments', 0);
    }

    public function test_fresh_quote_settles_true_up_sends_stk_and_callback_completes_renewal_and_pdf(): void
    {
        $darajaMock = $this->createMock(DarajaClient::class);
        $darajaMock->expects($this->once())
            ->method('initiateStkPush')
            ->with(
                '254712345678',
                $this->callback(fn ($amount) => round((float) $amount, 2) === 640.00),
                $this->anything(),
                $this->anything(),
                $this->anything()
            )
            ->willReturn([
                'success' => true,
                'checkout_request_id' => 'ws_CO_FIVE_DAY_001',
                'merchant_request_id' => 'mr_FIVE_DAY_001',
                'customer_message' => 'Enter PIN',
            ]);
        $this->mockLicensingDependencies($darajaMock);

        [$tenant, $user] = $this->createTenantWithUser();

        $usage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 5,
            'prompt_tokens' => 5000,
            'completion_tokens' => 1000,
            'total_tokens' => 6000,
            'total_cost_usd' => 0.15,
            'total_cost_kes' => 20.00,
        ]);

        /** @var PlatformLicensingService $service */
        $service = app(PlatformLicensingService::class);
        $invoice = $service->generateUpcomingInvoice($tenant);
        // 4 USD * 130 = 520 + 20 AI = 540
        $this->assertEquals(540.00, (float) $invoice->total_amount_kes);

        // Additional usage = +100 KES -> 640 total
        $usage->update([
            'metered_queries_count' => 12,
            'total_tokens' => 14000,
            'total_cost_usd' => 0.92,
            'total_cost_kes' => 120.00,
            'is_invoiced' => false,
        ]);

        $quote = $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->postJson(route('platform.invoices.ai_quote', $invoice->id))
            ->assertOk()
            ->json();

        $this->assertEquals(640.00, (float) $quote['new_total_kes']);

        $payResponse = $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->postJson(route('platform.invoices.pay', $invoice->id), [
                'payment_method' => 'mpesa',
                'phone_number' => '0712345678',
                'quoted_total_kes' => $quote['quoted_total_kes'],
            ]);

        $payResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('amount_kes', 640);

        // Duplicate pay while STK is pending must return 409 payment_already_pending
        $this->actingAs($user)
            ->postJson(route('platform.invoices.pay', $invoice->id), [
                'payment_method' => 'mpesa',
                'phone_number' => '0712345678',
                'quoted_total_kes' => 640.00,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'payment_already_pending');

        // Settlement while STK is pending must be refused
        $this->expectException(InvoiceSettlementConflictException::class);
        try {
            $service->settleAiUsageForInvoice($invoice->fresh(), $tenant);
        } finally {
            // Complete via M-Pesa callback
            $handled = $service->handleMpesaCallback([
                'CheckoutRequestID' => 'ws_CO_FIVE_DAY_001',
                'MerchantRequestID' => 'mr_FIVE_DAY_001',
                'ResultCode' => 0,
                'ResultDesc' => 'Success',
                'CallbackMetadata' => [
                    'Item' => [
                        ['Name' => 'MpesaReceiptNumber', 'Value' => 'QWE1234567'],
                        ['Name' => 'Amount', 'Value' => 640],
                        ['Name' => 'TransactionDate', 'Value' => now()->format('YmdHis')],
                    ],
                ],
            ]);

            $this->assertTrue($handled);
            $this->assertSame('complete', $invoice->fresh()->status);
            $this->assertSame('active', $tenant->license->fresh()->status);

            // PDF reflects true-up line and refreshed total
            $pdf = $this->actingAs($user)
                ->withSession(['active_tenant_id' => $tenant->id])
                ->get(route('platform.invoices.pdf', $invoice->id));
            $pdf->assertOk();
            $pdf->assertSee('640.00');
            $pdf->assertSee('ELARA AI usage true-up');
        }
    }

    public function test_cancelled_invoice_ai_items_are_excluded_and_paid_invoices_are_immutable(): void
    {
        $this->mockLicensingDependencies();
        [$tenant] = $this->createTenantWithUser();

        $usage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 10,
            'total_tokens' => 10000,
            'total_cost_usd' => 0.40,
            'total_cost_kes' => 50.00,
        ]);

        $cancelledInvoice = PlatformInvoice::create([
            'tenant_id' => $tenant->id,
            'invoice_number' => 'ALN-CANCELLED-01',
            'invoice_kind' => PlatformInvoice::KIND_LICENSE_RENEWAL,
            'billing_cycle_start' => now()->subDays(30)->toDateString(),
            'billing_cycle_end' => now()->toDateString(),
            'invoice_date' => now()->subDays(35)->toDateString(),
            'due_date' => now()->subDays(30)->toDateString(),
            'base_amount_usd' => 4.00,
            'exchange_rate' => 130.00,
            'total_amount_kes' => 570.00,
            'ai_metered_amount_kes' => 50.00,
            'status' => 'cancelled',
        ]);

        PlatformInvoiceItem::create([
            'platform_invoice_id' => $cancelledInvoice->id,
            'service_type' => 'elara_ai',
            'description' => 'Cancelled AI item',
            'currency' => 'KES',
            'base_amount' => 0.40,
            'exchange_rate' => 130.00,
            'amount_kes' => 50.00,
            'ai_tenant_monthly_usage_id' => $usage->id,
            'metadata' => ['month_key' => $usage->month_key],
        ]);

        /** @var PlatformLicensingService $service */
        $service = app(PlatformLicensingService::class);
        $freshInvoice = $service->generateUpcomingInvoice($tenant);

        // Cancelled invoice's 50 KES must NOT be treated as collected
        $this->assertEquals(50.00, (float) $freshInvoice->ai_metered_amount_kes);
        $this->assertEquals(570.00, (float) $freshInvoice->total_amount_kes);

        // Settle once, verify rerun is idempotent
        $settled1 = $service->settleAiUsageForInvoice($freshInvoice, $tenant);
        $settled2 = $service->settleAiUsageForInvoice($settled1, $tenant);
        $this->assertEquals(570.00, (float) $settled2->total_amount_kes);

        // Complete the invoice and confirm settlement refuses mutation
        $service->processLicensePayment($settled2, 'demo');
        $this->expectException(InvoiceSettlementConflictException::class);
        $service->settleAiUsageForInvoice($settled2->fresh(), $tenant);
    }

    public function test_zero_value_legacy_ai_item_does_not_block_true_up(): void
    {
        $this->mockLicensingDependencies();
        [$tenant] = $this->createTenantWithUser();

        $usage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 10,
            'total_tokens' => 10000,
            'total_cost_usd' => 0.40,
            'total_cost_kes' => 50.00,
        ]);

        $legacyInvoice = PlatformInvoice::create([
            'tenant_id' => $tenant->id,
            'invoice_number' => 'ALN-LEGACY-ZERO-01',
            'invoice_kind' => PlatformInvoice::KIND_LICENSE_RENEWAL,
            'billing_cycle_start' => now()->subDays(60)->toDateString(),
            'billing_cycle_end' => now()->subDays(30)->toDateString(),
            'invoice_date' => now()->subDays(65)->toDateString(),
            'due_date' => now()->subDays(60)->toDateString(),
            'base_amount_usd' => 4.00,
            'exchange_rate' => 130.00,
            'total_amount_kes' => 520.00,
            'ai_metered_amount_kes' => 0.00,
            'status' => 'complete',
        ]);

        // Legacy free-tier marker: zero amount, no month_key, no usage link.
        PlatformInvoiceItem::create([
            'platform_invoice_id' => $legacyInvoice->id,
            'service_type' => 'elara_ai',
            'description' => 'ELARA AI Copilot (Free Tier: 0/20 Credits Used)',
            'currency' => 'KES',
            'base_amount' => 0.00,
            'exchange_rate' => 1.0000,
            'amount_kes' => 0.00,
            'ai_tenant_monthly_usage_id' => null,
            'metadata' => ['is_free_tier' => true],
        ]);

        /** @var PlatformLicensingService $service */
        $service = app(PlatformLicensingService::class);
        $invoice = $service->generateUpcomingInvoice($tenant);
        $this->assertNotNull($invoice);

        // The zero-value legacy marker must not suppress the real 50 KES allocation.
        $this->assertEquals(50.00, (float) $invoice->ai_metered_amount_kes);
        $this->assertEquals($usage->id, $invoice->items()->where('service_type', 'elara_ai')->firstOrFail()->ai_tenant_monthly_usage_id);
    }

    public function test_expiry_finalizer_creates_ai_only_invoice_for_churned_tenant_and_blocks_ai_routes(): void
    {
        $this->mockLicensingDependencies();
        [$tenant, $user, $license] = $this->createTenantWithUser([], [
            'status' => 'active',
            'current_period_starts_at' => now()->subDays(31),
            'current_period_ends_at' => now()->subDay(),
        ]);

        AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 8,
            'total_tokens' => 8000,
            'total_cost_usd' => 0.60,
            'total_cost_kes' => 78.00,
        ]);

        /** @var PlatformLicensingService $service */
        $service = app(PlatformLicensingService::class);
        $result = $service->processDailyBillingCycles();

        $this->assertSame(1, $result['licenses_expired']);
        $this->assertSame(1, $result['ai_finalized']);
        $this->assertSame('expired', $license->fresh()->status);

        $finalInvoice = PlatformInvoice::where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(PlatformInvoice::KIND_AI_FINAL_SETTLEMENT, $finalInvoice->invoice_kind);
        $this->assertEquals(0.00, (float) $finalInvoice->base_amount_usd);
        $this->assertEquals(78.00, (float) $finalInvoice->total_amount_kes);

        // Rerun is idempotent (no duplicate invoice)
        $service->processDailyBillingCycles();
        $this->assertSame(1, PlatformInvoice::where('tenant_id', $tenant->id)->count());

        // Paying the AI-only settlement invoice does NOT renew the commercial 30-day license
        $service->processLicensePayment($finalInvoice, 'demo');
        $this->assertSame('complete', $finalInvoice->fresh()->status);
        $this->assertSame('expired', $license->fresh()->status);

        // Expired license blocks ELARA AI routes and reserve()
        session(['active_tenant_id' => $tenant->id]);
        $this->actingAs($user, 'web')
            ->postJson('/api/ai/chat', ['message' => 'Hello after expiry'])
            ->assertStatus(403)
            ->assertJsonPath('error', 'license_expired');

        /** @var AiMeteredBillingService $aiBilling */
        $aiBilling = app(AiMeteredBillingService::class);
        $this->assertNull($aiBilling->reserve($tenant, $user->id));
    }

    public function test_backfill_command_reports_dry_run_and_applies_finalization(): void
    {
        $this->mockLicensingDependencies();
        [$tenant] = $this->createTenantWithUser([], [
            'status' => 'expired',
            'current_period_starts_at' => now()->subDays(35),
            'current_period_ends_at' => now()->subDays(5),
        ]);

        AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 6,
            'total_tokens' => 6000,
            'total_cost_usd' => 0.35,
            'total_cost_kes' => 45.50,
        ]);

        $this->artisan('ai:finalize-expired-usage')
            ->assertExitCode(0);
        $this->assertDatabaseCount('platform_invoices', 0);

        $this->artisan('ai:finalize-expired-usage --apply')
            ->assertExitCode(0);

        $this->assertDatabaseHas('platform_invoices', [
            'tenant_id' => $tenant->id,
            'invoice_kind' => PlatformInvoice::KIND_AI_FINAL_SETTLEMENT,
            'total_amount_kes' => 45.50,
            'status' => 'pending',
        ]);
    }

    public function test_expired_tenant_visiting_portal_supersedes_ai_only_invoice_with_combined_renewal(): void
    {
        $this->mockLicensingDependencies();
        [$tenant, $user, $license] = $this->createTenantWithUser([], [
            'status' => 'active',
            'current_period_starts_at' => now()->subDays(31),
            'current_period_ends_at' => now()->subDay(),
        ]);

        AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 8,
            'total_tokens' => 8000,
            'total_cost_usd' => 0.60,
            'total_cost_kes' => 78.00,
        ]);

        /** @var PlatformLicensingService $service */
        $service = app(PlatformLicensingService::class);
        $service->processDailyBillingCycles();

        $aiOnlyInvoice = PlatformInvoice::where('tenant_id', $tenant->id)
            ->where('invoice_kind', PlatformInvoice::KIND_AI_FINAL_SETTLEMENT)
            ->firstOrFail();

        // Tenant visits billing portal to renew
        $this->actingAs($user)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get(route('billing.index'))
            ->assertOk();

        $this->assertSame('cancelled', $aiOnlyInvoice->fresh()->status);

        $renewalInvoice = PlatformInvoice::where('tenant_id', $tenant->id)
            ->where('invoice_kind', PlatformInvoice::KIND_LICENSE_RENEWAL)
            ->where('status', 'pending')
            ->firstOrFail();

        // 4 USD * 130 = 520 base + 78 AI = 598 KES
        $this->assertEquals(598.00, (float) $renewalInvoice->total_amount_kes);
        $this->assertEquals(78.00, (float) $renewalInvoice->ai_metered_amount_kes);

        // Single demo payment restores active license
        $service->processLicensePayment($renewalInvoice, 'demo');
        $this->assertSame('active', $license->fresh()->status);
    }

    public function test_ai_billing_commands_are_scheduled_with_expected_cadence(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());

        $finalizeEvent = $events->first(fn ($event) => str_contains((string) $event->command, 'ai:finalize-expired-usage --apply'));
        $reconcileEvent = $events->first(fn ($event) => str_contains((string) $event->command, 'ai:reconcile-invoice-allocations --apply'));

        $this->assertNotNull($finalizeEvent);
        $this->assertSame('30 6 * * *', $finalizeEvent->expression);
        $this->assertTrue($finalizeEvent->withoutOverlapping);

        $this->assertNotNull($reconcileEvent);
        $this->assertSame('45 6 * * 0', $reconcileEvent->expression);
        $this->assertTrue($reconcileEvent->withoutOverlapping);
    }

    public function test_ai_billing_log_channel_formats_errors_in_red_ansi(): void
    {
        $handlers = \Illuminate\Support\Facades\Log::channel('platform_licensing_ai_billing')->getLogger()->getHandlers();
        $this->assertNotEmpty($handlers);

        if ($handlers[0] instanceof \Monolog\Handler\RotatingFileHandler) {
            $expectedMonthSuffix = 'platform-licensing-ai-billing-'.now()->format('Y-m').'.log';
            $this->assertStringEndsWith($expectedMonthSuffix, $handlers[0]->getUrl());
        }

        $formatter = $handlers[0]->getFormatter();
        $errorRecord = new \Monolog\LogRecord(
            datetime: new \DateTimeImmutable(),
            channel: 'platform_licensing_ai_billing',
            level: \Monolog\Level::Error,
            message: 'Simulated AI billing error'
        );
        $infoRecord = new \Monolog\LogRecord(
            datetime: new \DateTimeImmutable(),
            channel: 'ai_billing',
            level: \Monolog\Level::Info,
            message: 'Simulated AI billing info'
        );

        $formattedError = $formatter->format($errorRecord);
        $formattedInfo = $formatter->format($infoRecord);

        $this->assertStringStartsWith("\033[31m", $formattedError);
        $this->assertStringContainsString("\033[0m", $formattedError);
        $this->assertStringNotContainsString("\033[31m", $formattedInfo);
    }
}
