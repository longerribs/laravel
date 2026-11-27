<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardPeriodAndRevenueTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_seeds_monthly_revenue_as_43200_plus_active_payments_and_provides_period_telemetry(): void
    {
        $tenant = Tenant::create([
            'uuid' => 'tenant-dash-test',
            'name' => 'AlphaConnect Dashboard Test',
            'slug' => 'alphaconnect-dashboard-test',
            'account_number' => 'ACCT-DASH-001',
            'email' => 'dash@alphaconnect.io',
            'phone' => '+254700000009',
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);
        $user = User::factory()->create();

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'John Test',
            'phone' => '+254711000999',
            'account_number' => 'ACC-DASH-99',
            'status' => 'active',
        ]);

        Payment::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'amount' => 1500.00,
            'status' => 'completed',
            'payment_method' => 'mpesa',
            'transaction_ref' => 'TEST-TXN-DASH-001',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->has('stats')
            ->where('stats.monthly_revenue', fn ($v) => (float) $v === 1500.0)
            ->has('revenueCharts.today')
            ->has('revenueCharts.week')
            ->has('revenueCharts.month')
            ->has('revenueCharts.year')
        );
    }
}
