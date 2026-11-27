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

        foreach (['callback_accepted', 'payment_completed', 'activation_queued', 'provisioning', 'active', 'handoff_ready'] as $expected) {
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

        foreach (range(1, 5) as $step) {
            $response = $this->postJson(route('hotspot.payment.simulation.advance'));
        }

        $response->assertJsonPath('state', 'failed');
        $response->assertJsonPath('provider.result_description', 'Mock FreeRADIUS synchronization failed.');
        $this->assertSame(0, DB::table('payments')->count());
        $this->assertSame(0, DB::table('hotspot_accesses')->count());
    }
}