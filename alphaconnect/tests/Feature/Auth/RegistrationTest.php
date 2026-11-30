<?php

namespace Tests\Feature\Auth;

use App\Models\Customer;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\Tenants\TenantWelcomeSmsService;
use Database\Seeders\TenantStarterWorkspaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Auth/Register')
            ->where('registrationRoute', 'register'));
    }

    public function test_new_isp_owner_registration_creates_an_isolated_trial_workspace(): void
    {
        $existingTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Existing ISP',
            'slug' => 'existing-isp',
            'status' => 'trial',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        $response = $this->post('/onboarding/register', [
            'business_name' => 'Fresh ISP',
            'name' => 'Test Owner',
            'email' => 'test@example.com',
            'phone' => '+254700123456',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $tenant = Tenant::where('slug', 'fresh-isp')->firstOrFail();

        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertSame($tenant->id, $user->tenant_id);
        $this->assertDatabaseHas('tenant_licenses', [
            'tenant_id' => $tenant->id,
            'status' => 'trial',
        ]);
        $this->assertDatabaseHas('tenant_onboardings', [
            'tenant_id' => $tenant->id,
            'status' => 'ready',
        ]);
        $this->assertDatabaseHas('domains', [
            'tenant_id' => $tenant->id,
            'domain' => 'fresh-isp.alphaconnect.co.ke',
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('ai_tenant_monthly_usage', [
            'tenant_id' => $tenant->id,
            'month_key' => now()->format('Y-m'),
            'free_credits_used' => 0,
        ]);
        $this->assertEquals(20, $tenant->fresh()->ai_free_tier_credits);
        $this->assertEquals(2000.00, $tenant->fresh()->ai_monthly_budget_ceiling_kes);
        $this->assertTrue((bool) $tenant->fresh()->ai_metered_billing_enabled);
        $this->assertDatabaseHas('sms_wallets', [
            'tenant_id' => $tenant->id,
        ]);
        $this->assertDatabaseHas('sms_wallet_ledger', [
            'tenant_id' => $tenant->id,
            'reference' => 'WELCOME_10_TENANT_'.$tenant->id,
            'units' => 10,
        ]);
        $this->assertDatabaseHas('hotspot_sites', [
            'tenant_id' => $tenant->id,
            'site_code' => 'TEN'.$tenant->id.'-PREVIEW',
            'portal_mode' => 'preview',
            'router_id' => null,
        ]);
        $this->assertDatabaseMissing('tenant_users', [
            'tenant_id' => $existingTenant->id,
            'user_id' => $user->id,
        ]);
        $this->assertSame(0, Customer::where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, TenantApiKey::where('tenant_id', $tenant->id)->count());
        $this->assertSame(0, Router::where('tenant_id', $tenant->id)->count());
    }

    public function test_register_alias_uses_same_tenant_onboarding_and_invalid_input_creates_nothing(): void
    {
        $response = $this->post('/register', [
            'business_name' => 'Alias ISP',
            'name' => 'Alias Owner',
            'email' => 'alias@example.com',
            'phone' => '+254700123456',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('tenants', ['slug' => 'alias-isp']);

        auth()->logout();

        $invalid = $this->from('/onboarding/register')->post('/onboarding/register', [
            'business_name' => 'Invalid ISP',
            'name' => 'Invalid Owner',
            'email' => 'invalid@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $invalid->assertRedirect('/onboarding/register');
        $invalid->assertSessionHasErrors(['phone']);
        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.com']);
        $this->assertDatabaseMissing('tenants', ['slug' => 'invalid-isp']);
    }

    public function test_failed_workspace_provisioning_is_persisted_and_owner_can_retry_without_duplicate_credit(): void
    {
        $workspaceSeeder = \Mockery::mock(TenantStarterWorkspaceSeeder::class);
        $workspaceSeeder->shouldReceive('run')->once()->andThrow(new RuntimeException('private diagnostic detail'));
        $this->instance(TenantStarterWorkspaceSeeder::class, $workspaceSeeder);

        $welcomeSms = \Mockery::mock(TenantWelcomeSmsService::class);
        $welcomeSms->shouldNotReceive('sendOnce');
        $this->instance(TenantWelcomeSmsService::class, $welcomeSms);

        $this->post('/register', [
            'business_name' => 'Recoverable ISP',
            'name' => 'Recoverable Owner',
            'email' => 'recoverable@example.com',
            'phone' => '+254700123456',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $tenant = Tenant::where('slug', 'recoverable-isp')->firstOrFail();
        $user = User::where('email', 'recoverable@example.com')->firstOrFail();

        $this->assertDatabaseHas('tenant_onboardings', [
            'tenant_id' => $tenant->id,
            'status' => 'failed',
            'current_stage' => 'workspace',
            'failure_code' => 'workspace_failed',
            'failure_message' => 'Workspace setup could not finish. Please retry setup.',
        ]);
        $this->get('/dashboard')->assertInertia(fn ($page) => $page
            ->where('onboardingStatus.status', 'failed')
            ->where('onboardingStatus.can_retry', true)
            ->where('onboardingStatus.current_stage', 'workspace')
        );
        $this->assertDatabaseMissing('tenant_onboardings', [
            'tenant_id' => $tenant->id,
            'failure_message' => 'private diagnostic detail',
        ]);
        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->instance(TenantStarterWorkspaceSeeder::class, new TenantStarterWorkspaceSeeder);
        $welcomeSms = \Mockery::mock(TenantWelcomeSmsService::class);
        $welcomeSms->shouldReceive('sendOnce')->once()->withArgs(fn (Tenant $resolvedTenant, string $ownerName): bool => $resolvedTenant->is($tenant) && $ownerName === $user->name);
        $this->instance(TenantWelcomeSmsService::class, $welcomeSms);

        $this->actingAs($user)
            ->post('/onboarding/provisioning/retry', ['tenant_id' => -999])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(1, Tenant::where('id', $tenant->id)->count());
        $this->assertDatabaseHas('tenant_onboardings', [
            'tenant_id' => $tenant->id,
            'status' => 'ready',
            'attempts' => 2,
        ]);
        $this->assertSame(1, DB::table('sms_wallet_ledger')
            ->where('tenant_id', $tenant->id)
            ->where('reference', 'WELCOME_10_TENANT_'.$tenant->id)
            ->count());
    }

    public function test_non_owner_cannot_retry_tenant_provisioning(): void
    {
        $this->post('/register', [
            'business_name' => 'Owner Only ISP',
            'name' => 'Owner',
            'email' => 'owner-only@example.com',
            'phone' => '+254700123456',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $tenant = Tenant::where('slug', 'owner-only-isp')->firstOrFail();
        $staff = User::create([
            'name' => 'Tenant Staff',
            'email' => 'tenant-staff@example.com',
            'password' => 'password',
        ]);
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'role' => 'viewer',
            'status' => 'active',
        ]);

        $this->actingAs($staff)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->post('/onboarding/provisioning/retry')
            ->assertForbidden();
    }

    public function test_user_without_an_active_tenant_membership_does_not_resolve_to_the_first_tenant(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Unrelated ISP',
            'slug' => 'unrelated-isp',
            'status' => 'trial',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);
        $user = User::create([
            'name' => 'Unassigned User',
            'email' => 'unassigned@example.com',
            'password' => 'password',
        ]);

        $this->assertNull($user->tenant_id);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertForbidden();

        $this->assertSame(0, TenantUser::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
    }

    public function test_newly_registered_tenant_sees_truthful_metrics_and_onboarding_guide_on_routers(): void
    {
        $this->post('/register', [
            'business_name' => 'Zero State ISP',
            'name' => 'Zero State Owner',
            'email' => 'zero@example.com',
            'phone' => '+254700999888',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $dashboardResponse = $this->get('/dashboard');
        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('stats.monthly_revenue', 0)
            ->where('stats.routers_count', 0)
            ->where('stats.active_customers', 0)
            ->where('tenantName', 'Zero State ISP')
            ->where('onboardingStatus.status', 'ready')
            ->where('onboardingStatus.can_retry', false)
            ->where('onboardingState.has_router', false)
            ->where('onboardingState.has_plan', false)
            ->where('onboardingState.is_complete', false)
        );

        $routersResponse = $this->get('/routers');
        $routersResponse->assertStatus(200);
        $routersResponse->assertInertia(fn ($page) => $page
            ->component('Network/Routers')
            ->where('tenantName', 'Zero State ISP')
        );
    }

    public function test_registration_rejects_bot_spam_when_honeypot_is_filled(): void
    {
        $response = $this->post('/register', [
            'business_name' => 'Spam Bot ISP',
            'name' => 'Bot Spammer',
            'email' => 'bot@example.com',
            'phone' => '+254700111222',
            'password' => 'password',
            'password_confirmation' => 'password',
            'hp_company_website' => 'http://spam-link.ru',
        ]);

        $response->assertSessionHasErrors(['hp_company_website']);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
        $this->assertDatabaseMissing('tenants', ['name' => 'Spam Bot ISP']);
    }

    public function test_onboarding_status_endpoint_returns_granular_stage_data_for_tenant_owner(): void
    {
        $this->post('/register', [
            'business_name' => 'Status Check ISP',
            'name' => 'Status Owner',
            'email' => 'status@example.com',
            'phone' => '+254700333444',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response = $this->getJson('/onboarding/status');

        $response->assertOk();
        $response->assertJsonStructure([
            'status',
            'current_stage',
            'completed_steps',
            'attempts',
            'stages' => [
                '*' => ['key', 'title', 'desc', 'status'],
            ],
            'primary_domain',
            'portal_url',
            'is_ready',
        ]);
        $response->assertJson([
            'status' => 'ready',
            'primary_domain' => 'status-check-isp.alphaconnect.co.ke',
            'is_ready' => true,
        ]);
    }

    public function test_onboarding_retry_endpoint_supports_json_responses(): void
    {
        $this->post('/register', [
            'business_name' => 'Retry Json ISP',
            'name' => 'Retry Owner',
            'email' => 'retryjson@example.com',
            'phone' => '+254700555666',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response = $this->postJson('/onboarding/provisioning/retry');

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'status' => 'ready',
            'primary_domain' => 'retry-json-isp.alphaconnect.co.ke',
        ]);
    }

    public function test_reserved_business_name_does_not_claim_reserved_subdomain(): void
    {
        $this->post('/register', [
            'business_name' => 'Admin',
            'name' => 'Admin Owner',
            'email' => 'reserved@example.com',
            'phone' => '+254700777888',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $tenant = Tenant::where('email', 'reserved@example.com')->firstOrFail();

        $this->assertNotSame('admin', $tenant->slug);
        $this->assertStringStartsWith('admin-', $tenant->slug);
        $this->assertDatabaseHas('domains', [
            'tenant_id' => $tenant->id,
            'domain' => $tenant->slug.'.alphaconnect.co.ke',
            'is_primary' => true,
        ]);
    }

    public function test_newly_registered_tenant_can_access_subdomain_dashboard_and_onboarding_endpoints(): void
    {
        $this->post('/register', [
            'business_name' => 'Subdomain Fiber',
            'name' => 'Subdomain Owner',
            'email' => 'subdomain@example.com',
            'phone' => '+254700112233',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get('http://subdomain-fiber.alphaconnect.co.ke/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('auth.tenant.primary_domain', 'subdomain-fiber.alphaconnect.co.ke')
            );

        $this->getJson('http://subdomain-fiber.alphaconnect.co.ke/onboarding/status')
            ->assertOk()
            ->assertJson([
                'status' => 'ready',
                'primary_domain' => 'subdomain-fiber.alphaconnect.co.ke',
                'is_ready' => true,
            ]);

        $this->postJson('http://subdomain-fiber.alphaconnect.co.ke/onboarding/provisioning/retry')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'ready',
            ]);
    }

    public function test_registration_redirects_to_tenant_subdomain_when_subdomain_routing_is_enabled(): void
    {
        config(['app.subdomain_routing' => true]);

        $response = $this->post('/register', [
            'business_name' => 'Cloud Net',
            'name' => 'Cloud Owner',
            'email' => 'cloud@example.com',
            'phone' => '+254700445566',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('http://cloud-net.alphaconnect.co.ke/dashboard');

        auth()->logout();

        $inertiaResponse = $this->withHeaders(['X-Inertia' => 'true'])->post('/register', [
            'business_name' => 'Inertia Net',
            'name' => 'Inertia Owner',
            'email' => 'inertia@example.com',
            'phone' => '+254700445577',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $inertiaResponse->assertStatus(409);
        $inertiaResponse->assertHeader('X-Inertia-Location', 'http://inertia-net.alphaconnect.co.ke/dashboard');
    }
}
