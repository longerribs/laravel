<?php

namespace Tests\Feature;

use App\Models\AiTenantMonthlyUsage;
use App\Models\AiUsageReservation;
use App\Models\PlatformInvoiceItem;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\AiMeteredBillingService;
use App\Services\AI\GeminiProvider;
use App\Services\Licensing\PlatformLicensingService;
use App\Services\Sms\TalkSasaSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiMeteredBillingTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(array $attributes = []): Tenant
    {
        return Tenant::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'name' => 'Metered Test ISP',
            'slug' => 'metered-test-'.uniqid(),
            'status' => 'active',
            'currency' => 'KES',
            'ai_free_tier_credits' => 20,
            'ai_monthly_budget_ceiling_kes' => 2000.00,
            'ai_pricing_multiplier' => 1.0000,
            'ai_metered_billing_enabled' => true,
        ], $attributes));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->method('generate')->willReturn('This is an ELARA test reply.');
        $mockGemini->method('generateWithUsage')->willReturn([
            'text' => 'This is an ELARA test reply.',
            'prompt_tokens' => 1000,
            'completion_tokens' => 200,
            'total_tokens' => 1200,
            'model' => 'gemini-3.5-flash-lite',
            'completed' => true,
            'usage_available' => true,
            'finish_reason' => 'STOP',
            'error' => null,
        ]);

        $this->app->instance(GeminiProvider::class, $mockGemini);
    }

    public function test_new_tenant_chats_under_free_tier_with_zero_cost(): void
    {
        $tenant = $this->createTenant([
            'ai_free_tier_credits' => 20,
            'ai_monthly_budget_ceiling_kes' => 2000.00,
            'ai_pricing_multiplier' => 1.0000,
            'ai_metered_billing_enabled' => true,
        ]);

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $tenant->id]);

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'Hello ELARA, how do vouchers work?',
        ]);

        $response->assertOk();
        $response->assertJsonPath('billing_status.tier', 'free');
        $response->assertJsonPath('billing_status.free_tier.credits_used', 1);
        $response->assertJsonPath('billing_status.free_tier.credits_remaining', 19);

        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 1,
            'metered_queries_count' => 0,
            'total_cost_kes' => 0.00,
        ]);
    }

    public function test_metering_off_chat_uses_visible_tenant_credits_and_blocks_when_exhausted(): void
    {
        $tenant = $this->createTenant([
            'ai_free_tier_credits' => 1,
            'ai_metered_billing_enabled' => false,
        ]);
        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);
        session(['active_tenant_id' => $tenant->id]);

        $firstResponse = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'Use the included tenant credit.',
        ]);

        $firstResponse->assertOk()
            ->assertJsonPath('billing_status.free_tier.credits_used', 1)
            ->assertJsonPath('billing_status.free_tier.credits_remaining', 0)
            ->assertJsonPath('billing_status.metered.enabled', false);

        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 1,
            'metered_queries_count' => 0,
        ]);
        $this->assertDatabaseMissing('ai_monthly_usage', ['user_id' => $user->id]);

        $this->postJson('/api/ai/chat', ['message' => 'Paid usage is disabled.'])
            ->assertStatus(429)
            ->assertJsonPath('billing_status.free_tier.credits_remaining', 0)
            ->assertJsonPath('billing_status.metered.enabled', false);
    }

    public function test_local_fallback_does_not_create_metered_provider_usage(): void
    {
        $tenant = $this->createTenant([
            'ai_free_tier_credits' => 0,
            'ai_metered_billing_enabled' => true,
        ]);
        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);
        session(['active_tenant_id' => $tenant->id]);

        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->method('generateWithUsage')->willReturn([
            'text' => 'Local fallback response.',
            'prompt_tokens' => 20,
            'completion_tokens' => 10,
            'total_tokens' => 30,
            'model' => 'local-fallback',
            'completed' => false,
            'usage_available' => false,
            'finish_reason' => null,
            'error' => 'provider_unconfigured',
        ]);
        $this->app->instance(GeminiProvider::class, $mockGemini);

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'Test fallback billing.',
        ]);

        $response->assertStatus(503);
        $this->assertDatabaseMissing('ai_messages', ['role' => 'assistant']);
        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 0,
            'metered_queries_count' => 0,
            'total_cost_kes' => 0.00,
        ]);
        $this->assertDatabaseHas('ai_usage_reservations', [
            'tenant_id' => $tenant->id,
            'status' => 'released',
        ]);
    }

    public function test_free_tier_warning_triggers_at_80_percent(): void
    {
        $tenant = $this->createTenant([
            'ai_free_tier_credits' => 20,
        ]);

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $tenant->id]);

        // Pre-consume 16 credits (80% of 20)
        AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 16,
            'metered_queries_count' => 0,
            'total_cost_kes' => 0.00,
        ]);

        $response = $this->actingAs($user, 'web')->getJson('/api/ai/billing-status');

        $response->assertOk();
        $response->assertJsonPath('tier', 'free');
        $response->assertJsonPath('free_tier.credits_remaining', 4);
        $response->assertJsonPath('free_tier.warning_80_percent', true);
    }

    public function test_metered_billing_activates_after_free_tier_and_calculates_exact_cost(): void
    {
        Cache::forget('fx_rate_usd_kes');
        Http::fake(['*' => Http::response(['rates' => ['KES' => 130.00]], 200)]);

        $tenant = $this->createTenant([
            'ai_free_tier_credits' => 20,
            'ai_monthly_budget_ceiling_kes' => 2000.00,
            'ai_pricing_multiplier' => 1.0000,
            'ai_metered_billing_enabled' => true,
        ]);

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $tenant->id]);

        // Exhaust free tier (20/20 used)
        AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 20,
            'metered_queries_count' => 0,
            'total_cost_kes' => 0.00,
        ]);

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'Tell me about subscriber lifecycle.',
        ]);

        $response->assertOk();
        $response->assertJsonPath('billing_status.tier', 'metered');
        $response->assertJsonPath('billing_status.metered.queries_count', 1);
        $response->assertJsonPath('billing_status.metered.total_tokens', 1200);
        $response->assertJsonPath('billing_status.metered.total_cost_kes', 0.1);

        $usage = AiTenantMonthlyUsage::where('tenant_id', $tenant->id)->first();
        $this->assertEquals(1, $usage->metered_queries_count);
        $this->assertEquals(1200, $usage->total_tokens);
        $this->assertGreaterThan(0.00, (float) $usage->total_cost_usd);
        $this->assertGreaterThan(0.00, (float) $usage->total_cost_kes);
        $this->assertEqualsWithDelta(0.0008, (float) $usage->total_cost_usd, 0.000001);
        $this->assertEqualsWithDelta(0.10, (float) $usage->total_cost_kes, 0.001);
    }

    public function test_chat_blocked_when_tenant_monthly_budget_ceiling_reached(): void
    {
        $tenant = $this->createTenant([
            'ai_free_tier_credits' => 20,
            'ai_monthly_budget_ceiling_kes' => 100.00,
            'ai_metered_billing_enabled' => true,
        ]);

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $tenant->id]);

        // Exceed budget ceiling
        AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 20,
            'metered_queries_count' => 150,
            'total_cost_kes' => 105.00,
        ]);

        $response = $this->actingAs($user, 'web')->postJson('/api/ai/chat', [
            'message' => 'Can I still send messages?',
        ]);

        $response->assertStatus(429);
        $response->assertJsonPath('billing_status.metered.budget_exceeded', true);
    }

    public function test_tenant_settings_can_be_configured_in_database(): void
    {
        $tenant = $this->createTenant([
            'ai_monthly_budget_ceiling_kes' => 2000.00,
            'ai_pricing_multiplier' => 1.0000,
        ]);

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $tenant->id]);

        $response = $this->actingAs($user, 'web')->patchJson('/api/ai/tenant-settings', [
            'ai_monthly_budget_ceiling_kes' => 3500.00,
            'ai_free_tier_credits' => 50,
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $this->assertEquals(3500.00, (float) $response->json('billing_status.metered.budget_ceiling_kes'));
        $this->assertEquals(1.0, (float) $response->json('billing_status.pricing.multiplier'));
        $this->assertEquals(50, $response->json('billing_status.free_tier.total_credits'));

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'ai_monthly_budget_ceiling_kes' => 3500.00,
            'ai_pricing_multiplier' => 1.0000,
            'ai_free_tier_credits' => 50,
        ]);
    }

    public function test_tenant_viewer_cannot_update_settings(): void
    {
        $tenant = $this->createTenant();
        $member = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $member->id,
            'role' => 'viewer',
            'status' => 'active',
        ]);
        session(['active_tenant_id' => $tenant->id]);

        $this->actingAs($member, 'web')->patchJson('/api/ai/tenant-settings', [
            'ai_free_tier_credits' => 100,
        ])->assertForbidden();

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'ai_free_tier_credits' => 20,
        ]);
    }

    public function test_tenant_admin_cannot_change_pricing_multiplier(): void
    {
        $tenant = $this->createTenant(['ai_pricing_multiplier' => 1.2500]);
        $admin = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $admin->id,
            'role' => 'admin',
            'status' => 'active',
        ]);
        session(['active_tenant_id' => $tenant->id]);

        $this->actingAs($admin, 'web')->patchJson('/api/ai/tenant-settings', [
            'ai_pricing_multiplier' => 2.0000,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['ai_pricing_multiplier']);

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'ai_free_tier_credits' => 20,
            'ai_pricing_multiplier' => 1.2500,
        ]);
    }

    public function test_unbilled_metered_ai_usage_is_appended_to_platform_invoice(): void
    {
        $this->mock(TalkSasaSmsService::class)
            ->shouldReceive('sendSms')
            ->once()
            ->andReturn(['success' => true]);

        Cache::put('fx_rate_usd_kes', [
            'rate' => 130.00,
            'provider' => 'TestFallback',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ], 3600);

        $tenant = $this->createTenant();

        $meteredUsage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 20,
            'metered_queries_count' => 45,
            'prompt_tokens' => 90000,
            'completion_tokens' => 15000,
            'total_tokens' => 105000,
            'total_cost_usd' => 0.0645,
            'total_cost_kes' => 8.39,
            'is_invoiced' => false,
        ]);

        $licensingService = app(PlatformLicensingService::class);
        $invoice = $licensingService->generateUpcomingInvoice($tenant);

        $this->assertInstanceOf(PlatformInvoice::class, $invoice);
        $this->assertEquals(8.39, (float) $invoice->ai_metered_amount_kes);

        $this->assertDatabaseHas('platform_invoice_items', [
            'platform_invoice_id' => $invoice->id,
            'service_type' => 'elara_ai',
            'amount_kes' => 8.39,
            'ai_tenant_monthly_usage_id' => $meteredUsage->id,
        ]);

        $meteredUsage->refresh();
        $this->assertTrue($meteredUsage->is_invoiced);
        $this->assertEquals($invoice->id, $meteredUsage->platform_invoice_id);
    }

    public function test_cumulative_monthly_ai_usage_is_allocated_incrementally_across_invoice_cycles(): void
    {
        Cache::put('fx_rate_usd_kes', [
            'rate' => 130.00,
            'provider' => 'TestFallback',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ], 3600);
        config(['ai.pricing.fallback_exchange_rate' => 130.00]);
        config(['ai.pricing.models' => array_merge(config('ai.pricing.models', []), ['gemini-3.5-flash-lite' => [
            'input_per_million_usd' => 35.462,
            'output_per_million_usd' => 0.0,
        ]])]);

        $tenant = $this->createTenant(['ai_free_tier_credits' => 0]);
        $license = TenantLicense::create([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'current_period_starts_at' => now(),
            'current_period_ends_at' => now()->addDays(10),
            'auto_renew' => true,
        ]);
        $meteredUsage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 0,
            'metered_queries_count' => 45,
            'prompt_tokens' => 90000,
            'completion_tokens' => 15000,
            'total_tokens' => 105000,
            'total_cost_usd' => 0.0645,
            'total_cost_kes' => 8.39,
            'is_invoiced' => false,
        ]);

        $licensingService = app(PlatformLicensingService::class);
        $invoiceA = $licensingService->generateUpcomingInvoice($tenant);
        $this->assertInstanceOf(PlatformInvoice::class, $invoiceA);
        $invoiceA->refresh();
        $invoiceAItems = $invoiceA->items()->get()->toArray();
        $invoiceATotal = (float) $invoiceA->total_amount_kes;
        $invoiceABaseUsd = (float) $invoiceA->base_amount_usd;

        $aiItemA = $invoiceA->items()->where('service_type', 'elara_ai')->firstOrFail();
        $this->assertEquals(8.39, (float) $aiItemA->amount_kes);
        $this->assertEquals(8.39, (float) $invoiceA->ai_metered_amount_kes);
        $this->assertEquals(90000, $aiItemA->metadata['allocated_prompt_tokens']);
        $this->assertEquals(45, $aiItemA->metadata['allocated_queries_count']);
        $this->assertEquals('pending', $invoiceA->status);

        $user = User::factory()->create();
        $reservation = AiUsageReservation::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'month_key' => $meteredUsage->month_key,
            'tier' => 'metered',
            'status' => AiUsageReservation::STATUS_PENDING,
            'reserved_cost_kes' => 10.00,
            'expires_at' => now()->addMinutes(10),
        ]);

        $finalized = app(AiMeteredBillingService::class)->finalize(
            $reservation,
            1000,
            0,
            'gemini-3.5-flash-lite'
        );

        $this->assertEquals(4.61, $finalized['cost_kes']);
        $meteredUsage->refresh();
        $this->assertEquals(13.00, (float) $meteredUsage->total_cost_kes);
        $this->assertFalse($meteredUsage->is_invoiced);
        $this->assertEquals($invoiceA->id, $meteredUsage->platform_invoice_id);

        $licensingService->attachAiLineItem($invoiceA, $tenant);
        $invoiceA->refresh();
        $this->assertEquals($invoiceATotal, (float) $invoiceA->total_amount_kes);
        $this->assertEquals($invoiceABaseUsd, (float) $invoiceA->base_amount_usd);
        $this->assertEquals($invoiceAItems, $invoiceA->items()->get()->toArray());

        $invoiceA->update(['status' => 'complete']);
        $license->update(['current_period_ends_at' => $invoiceA->billing_cycle_end]);

        $invoiceB = $licensingService->generateUpcomingInvoice($tenant->fresh());
        $this->assertInstanceOf(PlatformInvoice::class, $invoiceB);
        $invoiceB->refresh();
        $aiItemB = $invoiceB->items()->where('service_type', 'elara_ai')->firstOrFail();

        $this->assertEquals(4.61, (float) $invoiceB->ai_metered_amount_kes);
        $this->assertEquals(4.61, (float) $aiItemB->amount_kes);
        $this->assertEquals(1000, $aiItemB->metadata['allocated_prompt_tokens']);
        $this->assertEquals(1000, $aiItemB->metadata['allocated_total_tokens']);
        $this->assertEquals(1, $aiItemB->metadata['allocated_queries_count']);
        $this->assertEquals(91000, $aiItemB->metadata['cumulative_prompt_tokens']);
        $this->assertEquals(46, $aiItemB->metadata['cumulative_queries_count']);
        $this->assertEquals(0.099962, $aiItemB->metadata['cumulative_cost_usd']);

        $invoiceA->refresh();
        $this->assertEquals($invoiceATotal, (float) $invoiceA->total_amount_kes);
        $this->assertEquals($invoiceABaseUsd, (float) $invoiceA->base_amount_usd);
        $this->assertCount(count($invoiceAItems), $invoiceA->items()->get());
        $this->assertEquals($invoiceAItems, $invoiceA->items()->get()->toArray());
        $this->assertEquals(13.00, (float) $invoiceA->items()->where('service_type', 'elara_ai')->sum('amount_kes')
            + (float) $invoiceB->items()->where('service_type', 'elara_ai')->sum('amount_kes'));

        $meteredUsage->refresh();
        $this->assertTrue($meteredUsage->is_invoiced);
        $this->assertEquals($invoiceB->id, $meteredUsage->platform_invoice_id);
        $invoiceBTotals = [(float) $invoiceB->total_amount_kes, (float) $invoiceB->base_amount_usd];
        $licensingService->attachAiLineItem($invoiceB, $tenant);
        $invoiceB->refresh();
        $this->assertSame($invoiceBTotals, [(float) $invoiceB->total_amount_kes, (float) $invoiceB->base_amount_usd]);
        $this->assertEquals(1, $invoiceB->items()->where('service_type', 'elara_ai')->count());

        $invoiceB->update(['status' => 'complete']);
        $license->update(['current_period_ends_at' => $invoiceB->billing_cycle_end]);
        $invoiceC = $licensingService->generateUpcomingInvoice($tenant->fresh());
        $this->assertInstanceOf(PlatformInvoice::class, $invoiceC);
        $zeroUsageItem = $invoiceC->items()->where('service_type', 'elara_ai')->firstOrFail();

        $this->assertEquals(0.00, (float) $zeroUsageItem->amount_kes);
        $this->assertStringContainsString('No new metered usage', $zeroUsageItem->description);
        $this->assertFalse($zeroUsageItem->metadata['is_free_tier']);
        $this->assertTrue($zeroUsageItem->metadata['no_new_metered_usage']);
        $licensingService->attachAiLineItem($invoiceC, $tenant);
        $this->assertEquals(1, $invoiceC->items()->where('service_type', 'elara_ai')->count());
    }

    public function test_legacy_ai_invoice_items_are_allocated_by_tenant_and_month_after_pointer_moves(): void
    {
        Cache::put('fx_rate_usd_kes', [
            'rate' => 130.00,
            'provider' => 'TestFallback',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ], 3600);
        config(['ai.pricing.fallback_exchange_rate' => 130.00]);
        config(['ai.pricing.models' => array_merge(config('ai.pricing.models', []), ['gemini-3.5-flash-lite' => [
            'input_per_million_usd' => 35.462,
            'output_per_million_usd' => 0.0,
        ]])]);

        $tenant = $this->createTenant(['ai_free_tier_credits' => 0]);
        $license = TenantLicense::create([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'current_period_starts_at' => now(),
            'current_period_ends_at' => now()->addDays(10),
            'auto_renew' => true,
        ]);
        $meteredUsage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 0,
            'metered_queries_count' => 45,
            'prompt_tokens' => 90000,
            'completion_tokens' => 15000,
            'total_tokens' => 105000,
            'total_cost_usd' => 0.0645,
            'total_cost_kes' => 8.39,
            'is_invoiced' => false,
        ]);
        $otherMonthUsage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->subMonth()->format('Y-m'),
            'free_credits_used' => 0,
            'metered_queries_count' => 1,
            'prompt_tokens' => 10000,
            'completion_tokens' => 0,
            'total_tokens' => 10000,
            'total_cost_usd' => 0.023077,
            'total_cost_kes' => 3.00,
            'is_invoiced' => false,
        ]);

        $licensingService = app(PlatformLicensingService::class);
        $invoiceA = $licensingService->generateUpcomingInvoice($tenant);
        $this->assertInstanceOf(PlatformInvoice::class, $invoiceA);
        $legacyItemA = $invoiceA->items()
            ->where('service_type', 'elara_ai')
            ->where('metadata->month_key', $meteredUsage->month_key)
            ->firstOrFail();
        $legacyItemOtherMonth = $invoiceA->items()
            ->where('service_type', 'elara_ai')
            ->where('metadata->month_key', $otherMonthUsage->month_key)
            ->firstOrFail();
        $legacyItemA->update(['ai_tenant_monthly_usage_id' => null]);
        $legacyItemOtherMonth->update(['ai_tenant_monthly_usage_id' => null]);

        $meteredUsage->update([
            'metered_queries_count' => 46,
            'prompt_tokens' => 91000,
            'total_tokens' => 106000,
            'total_cost_usd' => 0.099962,
            'total_cost_kes' => 13.00,
            'is_invoiced' => false,
        ]);
        $invoiceA->update(['status' => 'complete']);
        $license->update(['current_period_ends_at' => $invoiceA->billing_cycle_end]);

        $invoiceB = $licensingService->generateUpcomingInvoice($tenant->fresh());

        $this->assertInstanceOf(PlatformInvoice::class, $invoiceB);
        $aiItemB = $invoiceB->items()->where('service_type', 'elara_ai')->firstOrFail();
        $this->assertEquals(4.61, (float) $aiItemB->amount_kes);
        $this->assertEquals(1000, $aiItemB->metadata['allocated_prompt_tokens']);
        $this->assertEquals(0.035462, $aiItemB->metadata['allocated_cost_usd']);
        $this->assertEquals(3.00, (float) $legacyItemOtherMonth->amount_kes);
        $this->assertEquals(1, $invoiceB->items()->where('service_type', 'elara_ai')->count());
        $meteredUsage->refresh();
        $this->assertEquals($invoiceB->id, $meteredUsage->platform_invoice_id);

        $meteredUsage->update([
            'metered_queries_count' => 47,
            'prompt_tokens' => 92000,
            'total_tokens' => 107000,
            'total_cost_usd' => 0.135424,
            'total_cost_kes' => 17.61,
            'is_invoiced' => false,
        ]);
        $invoiceB->update(['status' => 'complete']);
        $license->update(['current_period_ends_at' => $invoiceB->billing_cycle_end]);

        $invoiceC = $licensingService->generateUpcomingInvoice($tenant->fresh());

        $this->assertInstanceOf(PlatformInvoice::class, $invoiceC);
        $aiItemC = $invoiceC->items()->where('service_type', 'elara_ai')->firstOrFail();
        $this->assertEquals(4.61, (float) $aiItemC->amount_kes);
        $this->assertEquals(1000, $aiItemC->metadata['allocated_prompt_tokens']);
        $meteredUsage->refresh();
        $this->assertEquals($invoiceC->id, $meteredUsage->platform_invoice_id);
    }

    public function test_legacy_ai_allocation_command_defaults_to_dry_run_and_applies_safe_links(): void
    {
        Cache::put('fx_rate_usd_kes', [
            'rate' => 130.00,
            'provider' => 'TestFallback',
            'timestamp' => now()->toDateTimeString(),
            'is_fallback' => true,
        ], 3600);
        $tenant = $this->createTenant();
        $usage = AiTenantMonthlyUsage::create([
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'metered_queries_count' => 1,
            'total_cost_usd' => 0.01,
            'total_cost_kes' => 1.30,
        ]);
        $invoice = app(PlatformLicensingService::class)->generateUpcomingInvoice($tenant);
        $item = $invoice->items()->where('service_type', 'elara_ai')->firstOrFail();
        $item->update(['ai_tenant_monthly_usage_id' => null]);

        $this->artisan('ai:reconcile-invoice-allocations')
            ->expectsOutputToContain("SAFE item={$item->id}")
            ->assertExitCode(0);
        $this->assertNull($item->fresh()->ai_tenant_monthly_usage_id);

        $this->artisan('ai:reconcile-invoice-allocations', ['--apply' => true])
            ->expectsOutputToContain('Applied safe links: 1 safe')
            ->assertExitCode(0);
        $this->assertEquals($usage->id, $item->fresh()->ai_tenant_monthly_usage_id);
    }
}
