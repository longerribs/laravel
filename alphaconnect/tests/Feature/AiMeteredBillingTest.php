<?php

namespace Tests\Feature;

use App\Models\AiMessage;
use App\Models\AiTenantMonthlyUsage;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AI\GeminiProvider;
use App\Services\Licensing\PlatformLicensingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

        $usage = AiTenantMonthlyUsage::where('tenant_id', $tenant->id)->first();
        $this->assertEquals(1, $usage->metered_queries_count);
        $this->assertEquals(1200, $usage->total_tokens);
        $this->assertGreaterThan(0.00, (float) $usage->total_cost_usd);
        $this->assertGreaterThan(0.00, (float) $usage->total_cost_kes);
        $this->assertEqualsWithDelta(0.0008, (float) $usage->total_cost_usd, 0.000001);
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
}
