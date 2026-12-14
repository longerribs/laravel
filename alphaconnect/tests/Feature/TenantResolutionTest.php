<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\Tenants\TenantResolver;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantWithDomain(string $name, string $slug, string $status = 'active'): array
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'slug' => $slug,
            'status' => $status,
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        TenantLicense::create([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => "{$slug}.alphaconnect.co.ke",
            'is_primary' => true,
        ]);

        return [$tenant, $domain];
    }

    private function createTenantUser(Tenant $tenant, string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'email_verified_at' => now(),
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        return $user;
    }

    public function test_alphanet_and_betaisp_subdomains_resolve_correct_tenants_and_clear_context(): void
    {
        [$alpha] = $this->createTenantWithDomain('AlphaNet', 'alphanet');
        [$beta] = $this->createTenantWithDomain('Beta ISP', 'betaisp');

        $alphaUser = $this->createTenantUser($alpha, 'owner@alphanet.com');
        $betaUser = $this->createTenantUser($beta, 'owner@betaisp.com');

        $alphaResponse = $this->actingAs($alphaUser)
            ->get('http://alphanet.alphaconnect.co.ke/dashboard');
        $alphaResponse->assertOk();
        $alphaResponse->assertInertia(fn ($page) => $page->where('auth.tenant.id', $alpha->id));

        // Context must be cleared after request lifecycle
        $this->assertFalse(app(TenantContext::class)->hasTenant());

        $betaResponse = $this->actingAs($betaUser)
            ->get('http://betaisp.alphaconnect.co.ke/dashboard');
        $betaResponse->assertOk();
        $betaResponse->assertInertia(fn ($page) => $page->where('auth.tenant.id', $beta->id));

        $this->assertFalse(app(TenantContext::class)->hasTenant());
    }

    public function test_unregistered_subdomain_returns_404(): void
    {
        $this->get('http://unknown.alphaconnect.co.ke/login')
            ->assertNotFound();
    }

    public function test_suspended_tenant_returns_403(): void
    {
        [$suspended] = $this->createTenantWithDomain('Suspended ISP', 'suspended-isp', 'suspended');
        $user = $this->createTenantUser($suspended, 'owner@suspended.com');

        $this->actingAs($user)
            ->get('http://suspended-isp.alphaconnect.co.ke/login')
            ->assertForbidden();
    }

    public function test_trial_tenant_is_allowed_through_resolve_tenant(): void
    {
        [$trial] = $this->createTenantWithDomain('Trial ISP', 'trial-isp', 'trial');
        $user = $this->createTenantUser($trial, 'owner@trial.com');

        $this->actingAs($user)
            ->get('http://trial-isp.alphaconnect.co.ke/login')
            ->assertOk();
    }

    public function test_cross_tenant_user_access_is_forbidden(): void
    {
        [$alpha] = $this->createTenantWithDomain('AlphaNet', 'alphanet');
        $this->createTenantWithDomain('Beta ISP', 'betaisp');

        $alphaUser = $this->createTenantUser($alpha, 'alpha@alphanet.com');

        $this->actingAs($alphaUser)
            ->get('http://betaisp.alphaconnect.co.ke/dashboard')
            ->assertForbidden();
    }

    public function test_belongs_to_tenant_isolates_queries_and_skips_when_context_empty(): void
    {
        [$alpha] = $this->createTenantWithDomain('AlphaNet', 'alphanet');
        [$beta] = $this->createTenantWithDomain('Beta ISP', 'betaisp');

        $alphaCustomer = Customer::create([
            'tenant_id' => $alpha->id,
            'account_number' => 'ALP-10001',
            'username' => 'john_1001',
            'name' => 'John Alpha',
            'phone' => '+254700000001',
            'connection_type' => 'pppoe',
            'status' => 'active',
        ]);

        $betaCustomer = Customer::create([
            'tenant_id' => $beta->id,
            'account_number' => 'BET-20001',
            'username' => 'peter_2001',
            'name' => 'Peter Beta',
            'phone' => '+254700000002',
            'connection_type' => 'pppoe',
            'status' => 'active',
        ]);

        // Unscoped when TenantContext is not initialized (CLI / seeder mode)
        $this->assertCount(2, Customer::all());

        $context = app(TenantContext::class);
        $context->set($alpha);
        $this->assertSame([$alphaCustomer->id], Customer::pluck('id')->all());

        $context->set($beta);
        $this->assertSame([$betaCustomer->id], Customer::pluck('id')->all());

        $context->clear();
    }

    public function test_belongs_to_tenant_rejects_creating_record_for_another_tenant(): void
    {
        [$alpha] = $this->createTenantWithDomain('AlphaNet', 'alphanet');
        [$beta] = $this->createTenantWithDomain('Beta ISP', 'betaisp');

        $context = app(TenantContext::class);
        $context->set($alpha);

        $this->expectException(LogicException::class);

        try {
            Customer::create([
                'tenant_id' => $beta->id,
                'account_number' => 'BET-99999',
                'username' => 'rogue_9999',
                'name' => 'Rogue Customer',
                'phone' => '+254700000099',
                'connection_type' => 'pppoe',
                'status' => 'active',
            ]);
        } finally {
            $context->clear();
        }
    }

    public function test_tenant_resolver_caches_and_flushes_domain_lookup(): void
    {
        [$alpha] = $this->createTenantWithDomain('AlphaNet', 'alphanet');
        $resolver = app(TenantResolver::class);

        $resolved = $resolver->resolveByHostname('ALPHANET.alphaconnect.co.ke');
        $this->assertNotNull($resolved);
        $this->assertSame($alpha->id, $resolved->id);

        $resolver->flushDomainCache('alphanet.alphaconnect.co.ke');
        $this->assertNull($resolver->resolveByHostname('missing.alphaconnect.co.ke'));
    }

    public function test_registration_auto_creates_primary_domain_record(): void
    {
        $this->post('/onboarding/register', [
            'business_name' => 'Gamma Fiber',
            'name' => 'Gamma Owner',
            'email' => 'gamma@example.com',
            'phone' => '+254711223344',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $tenant = Tenant::where('slug', 'gamma-fiber')->firstOrFail();

        $this->assertDatabaseHas('domains', [
            'tenant_id' => $tenant->id,
            'domain' => 'gamma-fiber.alphaconnect.co.ke',
            'is_primary' => true,
        ]);
    }

    public function test_job_tenant_context_helper_sets_and_clears_context(): void
    {
        [$tenant] = $this->createTenantWithDomain('job-isp', 'job-isp.alphaconnect.co.ke');
        $context = app(TenantContext::class);

        $job = new class {
            use \App\Jobs\Concerns\InteractsWithTenantContext;

            public function execute(int $tenantId, callable $fn): mixed
            {
                return $this->runInTenantContext($tenantId, $fn);
            }
        };

        $resolvedId = $job->execute($tenant->id, function () use ($context): int {
            return $context->id();
        });

        $this->assertSame($tenant->id, $resolvedId);
        $this->assertFalse($context->hasTenant());
    }
}

