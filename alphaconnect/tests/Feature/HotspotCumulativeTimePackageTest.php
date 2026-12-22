<?php

namespace Tests\Feature;

use App\Models\HotspotAccess;
use App\Models\HotspotAccountingSession;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\Hotspot\AccessActivationService;
use App\Services\Hotspot\AccessExpiryService;
use App\Services\Hotspot\CumulativeAccountingReconciler;
use App\Services\Radius\HotspotRadiusSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HotspotCumulativeTimePackageTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Cumulative Test Tenant',
            'slug' => 'cumulative-test-'.uniqid(),
            'status' => 'active',
        ]);
    }

    public function test_cumulative_activation_uses_snapshots_without_static_session_timeout(): void
    {
        config()->set('hotspot.cumulative_packages_enabled', true);

        $plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '1Hr Cumulative',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'price' => 50,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'duration_hours' => 1,
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $plan->id,
            'username' => null,
            'access_type' => 'mpesa',
            'time_policy' => $plan->time_policy,
            'quota_seconds' => $plan->cumulative_quota_seconds,
            'used_seconds' => 0,
            'validity_seconds' => $plan->validity_seconds,
            'shared_users' => $plan->shared_users,
            'status' => 'pending',
        ]);
        $access->username = 'hotspot_access_'.$access->id;
        $access->save();

        $result = app(AccessActivationService::class)->activate($access);

        $this->assertTrue($result['success']);
        $access->refresh();
        $this->assertSame('active', $access->status);
        $this->assertSame(3600, $access->quota_seconds);
        $this->assertSame(0, $access->used_seconds);
        $this->assertNotNull($access->valid_until);

        $sessionTimeout = DB::connection('radius')
            ->table('radreply')
            ->where('username', $access->username)
            ->where('attribute', 'Session-Timeout')
            ->exists();

        $this->assertFalse($sessionTimeout, 'Cumulative balance must be authorized live, not from a static reply snapshot.');
    }

    public function test_cumulative_activation_is_blocked_until_release_gate_is_enabled(): void
    {
        config()->set('hotspot.cumulative_packages_enabled', false);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => 'pending',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 600,
            'used_seconds' => 0,
            'validity_seconds' => 3600,
            'shared_users' => 1,
            'status' => 'pending',
        ]);
        $access->username = 'hotspot_access_'.$access->id;
        $access->save();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('disabled until deployment release checks pass');

        app(AccessActivationService::class)->activate($access);
    }

    public function test_package_writes_are_tenant_scoped_and_validate_cumulative_policy(): void
    {
        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $otherTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Other Tenant',
            'slug' => 'other-'.uniqid(),
            'status' => 'active',
        ]);
        $otherPlan = Plan::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Other Tenant Plan',
            'access_type' => 'hotspot',
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'price' => 50,
            'billing_cycle' => 'daily',
            'duration_hours' => 24,
            'status' => 'active',
        ]);

        $payload = [
            'name' => 'Cumulative 30 Minutes',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 5,
            'price' => 50,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'cumulative_quota_seconds' => 1800,
            'validity_seconds' => 86400,
            'duration_hours' => 24,
            'status' => 'active',
        ];

        $this->actingAs($user)
            ->post(route('packages.store'), array_merge($payload, ['access_type' => 'both']))
            ->assertSessionHasErrors('access_type');

        $this->actingAs($user)
            ->post(route('packages.store'), array_merge($payload, ['shared_users' => 2]))
            ->assertSessionHasErrors('shared_users');

        $this->actingAs($user)
            ->post(route('packages.store'), array_merge($payload, ['validity_seconds' => 86401]))
            ->assertSessionHasErrors('validity_seconds');

        $this->actingAs($user)
            ->post(route('packages.store'), $payload)
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('plans', [
            'tenant_id' => $this->tenant->id,
            'name' => 'Cumulative 30 Minutes',
            'time_policy' => 'cumulative',
            'shared_users' => 1,
            'validity_seconds' => 86400,
        ]);

        $createdPlan = Plan::where('tenant_id', $this->tenant->id)
            ->where('name', 'Cumulative 30 Minutes')
            ->firstOrFail();
        $this->actingAs($user)
            ->put(route('packages.update', $createdPlan), ['access_type' => 'both'])
            ->assertSessionHasErrors('access_type');

        $this->actingAs($user)
            ->put(route('packages.update', $otherPlan), ['name' => 'Tampered'])
            ->assertNotFound();

        $this->assertDatabaseHas('plans', ['id' => $otherPlan->id, 'name' => 'Other Tenant Plan']);

        $unassignedUser = User::factory()->create();
        $this->actingAs($unassignedUser)
            ->post(route('packages.store'), $payload)
            ->assertForbidden();
    }

    public function test_accounting_reconciler_is_idempotent_and_expires_on_quota_exhaustion(): void
    {
        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => 'temporary',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 600,
            'used_seconds' => 0,
            'valid_until' => now()->addHours(24),
            'expires_at' => now()->addHours(24),
            'shared_users' => 1,
            'status' => 'active',
        ]);
        $access->username = 'hotspot_access_'.$access->id;
        $access->save();

        $reconciler = app(CumulativeAccountingReconciler::class);

        // First interim: 300s
        $r1 = $reconciler->reconcile($access, [
            'nas_identity' => 'router-1',
            'acctuniqueid' => 'sess-abc-1',
            'username' => $access->username,
            'session_seconds' => 300,
        ]);
        $this->assertSame(300, $r1['delta_seconds']);
        $this->assertSame(300, $r1['remaining_seconds']);
        $this->assertFalse($r1['expired']);

        // Duplicate / out-of-order interim: 250s -> 0 delta, no refund
        $r2 = $reconciler->reconcile($access, [
            'nas_identity' => 'router-1',
            'acctuniqueid' => 'sess-abc-1',
            'username' => $access->username,
            'session_seconds' => 250,
        ]);
        $this->assertSame(0, $r2['delta_seconds']);
        $this->assertSame(300, $r2['remaining_seconds']);

        // Final stop: 600s -> expires access
        $r3 = $reconciler->reconcile($access, [
            'nas_identity' => 'router-1',
            'acctuniqueid' => 'sess-abc-1',
            'username' => $access->username,
            'session_seconds' => 600,
            'is_stopped' => true,
        ]);
        $this->assertSame(300, $r3['delta_seconds']);
        $this->assertSame(0, $r3['remaining_seconds']);
        $this->assertTrue($r3['expired']);

        $access->refresh();
        $this->assertSame('expired', $access->status);
        $this->assertSame('quota_exhausted', $access->terminal_reason);
        $this->assertTrue(HotspotAccountingSession::where('acctuniqueid', 'sess-abc-1')->value('is_stopped'));
    }

    public function test_expiry_service_expires_cumulative_access_past_valid_until(): void
    {
        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => 'temporary',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 3600,
            'used_seconds' => 100,
            'valid_until' => now()->subMinute(),
            'expires_at' => now()->subMinute(),
            'shared_users' => 1,
            'status' => 'active',
        ]);
        $access->username = 'hotspot_access_'.$access->id;
        $access->save();

        $stats = app(AccessExpiryService::class)->expireDueAccesses(['tenant_id' => $this->tenant->id]);

        $this->assertSame(1, $stats['expired']);
        $access->refresh();
        $this->assertSame('expired', $access->status);
        $this->assertSame('validity_expired', $access->terminal_reason);
    }

    public function test_accounting_reconciler_expires_on_data_cap_exhaustion(): void
    {
        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => 'temporary',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 3600,
            'used_seconds' => 0,
            'data_limit_mb' => 1,
            'valid_until' => now()->addHours(24),
            'expires_at' => now()->addHours(24),
            'shared_users' => 1,
            'status' => 'active',
        ]);
        $access->username = 'hotspot_access_'.$access->id;
        $access->save();

        $reconciler = app(CumulativeAccountingReconciler::class);
        $first = $reconciler->reconcile($access, [
            'nas_identity' => 'router-1',
            'acctuniqueid' => 'sess-cap-1',
            'username' => $access->username,
            'session_seconds' => 60,
            'input_octets' => 600000,
            'output_octets' => 448575,
        ]);
        $this->assertFalse($first['expired'], 'One byte below the cap must remain active.');

        $duplicate = $reconciler->reconcile($access, [
            'nas_identity' => 'router-1',
            'acctuniqueid' => 'sess-cap-1',
            'username' => $access->username,
            'session_seconds' => 60,
            'input_octets' => 600000,
            'output_octets' => 448575,
        ]);
        $this->assertFalse($duplicate['expired'], 'Replayed accounting must not double-count bytes.');

        $result = $reconciler->reconcile($access, [
            'nas_identity' => 'router-1',
            'acctuniqueid' => 'sess-cap-1',
            'username' => $access->username,
            'session_seconds' => 60,
            'input_octets' => 600000,
            'output_octets' => 448576,
        ]);

        $this->assertTrue($result['expired']);
        $this->assertSame('data_cap_exhausted', $result['terminal_reason']);
    }

    public function test_deactivate_access_revokes_only_its_unique_cumulative_identity(): void
    {
        $expired = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => 'temporary',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 600,
            'used_seconds' => 600,
            'status' => 'expired',
        ]);
        $expired->username = 'hotspot_access_'.$expired->id;
        $expired->save();

        $sibling = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'username' => 'temporary',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'quota_seconds' => 3600,
            'used_seconds' => 0,
            'valid_until' => now()->addHours(24),
            'expires_at' => now()->addHours(24),
            'status' => 'active',
        ]);
        $sibling->username = 'hotspot_access_'.$sibling->id;
        $sibling->save();

        DB::connection('radius')->table('radcheck')->insert([
            ['username' => $expired->username, 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'expired'],
            ['username' => $sibling->username, 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'active'],
        ]);

        app(HotspotRadiusSyncService::class)->deactivateAccess($expired);

        $this->assertDatabaseMissing('radcheck', ['username' => $expired->username], 'radius');
        $this->assertDatabaseHas('radcheck', ['username' => $sibling->username], 'radius');
    }
}
