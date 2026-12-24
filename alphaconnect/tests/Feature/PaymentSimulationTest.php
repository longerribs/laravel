<?php

namespace Tests\Feature;

use App\Models\HotspotSite;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_walks_the_success_lifecycle_without_creating_payment_side_effects(): void
    {
        $tenant = Tenant::create([
            'uuid' => 'tenant-simulation-1',
            'name' => 'Simulation ISP',
            'slug' => 'simulation-isp',
            'status' => 'active',
        ]);
        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'SIM01',
            'name' => 'Simulation Site',
            'hotspot_server_name' => 'sim-hotspot',
            'status' => 'active',
        ]);
        $plan = Plan::create([
            'id' => 6,
            'tenant_id' => $tenant->id,
            'name' => 'zimeshika',
            'access_type' => 'hotspot',
            'price' => 20.00,
            'duration_hours' => 1,
            'status' => 'active',
            'is_public' => true,
            'is_hotspot_visible' => true,
        ]);

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));

        $this->get(route('hotspot.payment.simulation'))->assertOk();
        $start = $this->postJson(route('hotspot.payment.simulation.start'), [
            'site_code' => $site->site_code,
            'plan_id' => $plan->id,
            'msisdn' => '0711486334',
            'outcome' => 'success',
        ])->assertOk()->json();

        $this->assertSame('pending', $start['state']);
        $this->assertEquals(20.0, $start['plan']['price']);
        $this->assertSame('254711486334', $start['request']['msisdn']);
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('trans_actions_ke')->count());

        foreach (['callback_accepted', 'payment_completed', 'active', 'handoff_ready'] as $expected) {
            $this->postJson(route('hotspot.payment.simulation.advance'))
                ->assertOk()
                ->assertJsonPath('state', $expected);
        }

        $this->assertSame(0, DB::table('hotspot_accesses')->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_it_models_a_radius_failure_without_writing_radius_or_payment_rows(): void
    {
        $tenant = Tenant::create([
            'uuid' => 'tenant-simulation-2',
            'name' => 'Simulation ISP Two',
            'slug' => 'simulation-isp-two',
            'status' => 'active',
        ]);
        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'SIM02',
            'name' => 'Simulation Site Two',
            'status' => 'active',
        ]);
        $plan = Plan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Night Pass',
            'access_type' => 'hotspot',
            'price' => 35.00,
            'duration_hours' => 8,
            'status' => 'active',
            'is_public' => true,
            'is_hotspot_visible' => true,
        ]);

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $this->postJson(route('hotspot.payment.simulation.start'), [
            'site_code' => $site->site_code,
            'plan_id' => $plan->id,
            'msisdn' => '254711486334',
            'outcome' => 'radius_failure',
        ])->assertJsonPath('state', 'pending');

        foreach (range(1, 4) as $step) {
            $response = $this->postJson(route('hotspot.payment.simulation.advance'));
        }

        $response->assertJsonPath('state', 'failed');
        $response->assertJsonPath('provider.result_description', 'Mock FreeRADIUS synchronization failed.');
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('hotspot_accesses')->count());
    }

    public function test_it_simulates_cumulative_package_lifecycle(): void
    {
        config()->set('hotspot.cumulative_packages_enabled', false);

        $tenant = \App\Models\Tenant::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Sim Cum Tenant',
            'slug' => 'sim-cum-' . uniqid(),
            'status' => 'active',
        ]);

        $site = \App\Models\HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'SIMCUM1',
            'name' => 'Sim Cum Site',
            'is_active' => true,
        ]);

        $plan = \App\Models\Plan::create([
            'tenant_id' => $tenant->id,
            'name' => 'Sim Cumulative 1Hr',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'price' => 50,
            'data_limit_mb' => 500,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'duration_hours' => 1,
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $this->get(route('hotspot.payment.simulation'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Hotspot/PaymentSimulation')
                ->where('plans.0.time_policy', 'cumulative')
                ->where('plans.0.cumulative_quota_seconds', 3600)
                ->where('plans.0.validity_seconds', 86400)
                ->where('plans.0.data_limit_mb', 500)
                ->where('plans.0.shared_users', 1));

        $start = $this->postJson(route('hotspot.payment.simulation.start'), [
            'site_code' => $site->site_code,
            'plan_id' => $plan->id,
            'msisdn' => '254711486335',
            'outcome' => 'success',
        ])->assertOk()
            ->assertJsonPath('state', 'pending')
            ->assertJsonPath('plan.time_policy', 'cumulative')
            ->assertJsonPath('plan.cumulative_quota_seconds', 3600)
            ->assertJsonPath('plan.validity_seconds', 86400)
            ->assertJsonPath('plan.data_limit_mb', 500)
            ->assertJsonPath('plan.shared_users', 1)
            ->assertJsonPath('router.mode', 'mocked-no-router-connection')
            ->json();

        $this->assertStringContainsString('Connected quota: 60.0 minutes', $start['sms_credentials']['text']);
        $this->assertStringContainsString('Use by:', $start['sms_credentials']['text']);

        foreach (range(1, 4) as $step) {
            $response = $this->postJson(route('hotspot.payment.simulation.advance'));
        }

        $response->assertJsonPath('state', 'handoff_ready');
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('trans_actions_ke')->count());
        $this->assertSame(0, DB::table('hotspot_accesses')->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }
}