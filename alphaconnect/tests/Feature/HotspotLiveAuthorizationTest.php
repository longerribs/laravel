<?php

namespace Tests\Feature;

use App\Models\HotspotAccess;
use App\Models\HotspotAccountingSession;
use App\Models\HotspotSite;
use App\Models\Router;
use App\Models\Tenant;
use App\Services\Hotspot\AccessExpiryService;
use App\Services\Hotspot\CumulativeAccountingReconciler;
use App\Services\Hotspot\HotspotExpirySmsService;
use App\Services\Hotspot\RadiusActiveSessionLookup;
use App\Services\Radius\HotspotRadiusSyncService;
use App\Services\RouterOs\HotspotSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class HotspotLiveAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Router $router;

    private HotspotSite $site;

    private HotspotAccess $access;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hotspot.cumulative_packages_enabled' => false,
            'hotspot.radius_authorization_token' => 'isolated-test-token',
            'hotspot.radius_authorization_reservation_ttl_seconds' => 120,
        ]);

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Authorization Test Tenant',
            'slug' => 'authorization-'.Str::lower(Str::random(10)),
            'status' => 'active',
        ]);

        $this->router = Router::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Authorization Test NAS',
            'nas_ip' => '198.51.100.44',
            'management_ip' => '198.51.100.44',
            'status' => 'online',
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_code' => 'AUTH-'.Str::upper(Str::random(8)),
            'name' => 'Authorization Test Site',
            'status' => 'active',
        ]);

        $this->access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'site_id' => $this->site->id,
            'router_id' => $this->router->id,
            'username' => 'pending-test-user',
            'access_type' => 'mpesa',
            'time_policy' => 'cumulative',
            'status' => 'active',
            'starts_at' => now()->subMinute(),
            'quota_seconds' => 3600,
            'used_seconds' => 600,
            'validity_seconds' => 86400,
            'valid_until' => now()->addDay(),
            'data_limit_mb' => 50,
            'shared_users' => 1,
        ]);
        $this->access->username = 'hotspot_access_'.$this->access->id;
        $this->access->save();

        $this->useNoUnreconciledRadiusSession();
    }

    public function test_internal_authorization_fails_closed_without_a_valid_shared_token(): void
    {
        config(['hotspot.radius_authorization_token' => '']);

        $this->postJson('/api/internal/radius/authorize', [
            'username' => $this->access->username,
            'nas_ip' => '198.51.100.44',
        ])->assertUnauthorized()->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_unreconciled_stopped_accounting_fails_closed_before_reconnect(): void
    {
        $lookup = Mockery::mock(RadiusActiveSessionLookup::class);
        $lookup->shouldReceive('hasUnreconciledSession')->once()->andReturn(true);
        $this->app->instance(RadiusActiveSessionLookup::class, $lookup);

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_authorization_returns_bounded_time_and_remaining_bytes_and_reserves_access(): void
    {
        HotspotAccountingSession::create([
            'tenant_id' => $this->tenant->id,
            'hotspot_access_id' => $this->access->id,
            'nas_identity' => '198.51.100.44',
            'acctuniqueid' => 'closed-session-1',
            'username' => $this->access->username,
            'observed_session_seconds' => 600,
            'observed_input_octets' => 1024 * 1024,
            'observed_output_octets' => 2 * 1024 * 1024,
            'last_acct_at' => now(),
            'is_stopped' => true,
        ]);

        $response = $this->authorizeAccess();

        $response->assertOk()
            ->assertJsonPath('decision', 'accept')
            ->assertJsonPath('session_timeout', 3000)
            ->assertJsonPath('remaining_bytes', 50 * 1024 * 1024 - 3 * 1024 * 1024);

        $reservationId = $response->json('reservation_id');
        $this->assertIsString($reservationId);
        $this->assertSame($reservationId, $this->access->fresh()->authorization_reservation_id);
        $this->assertFalse(config('hotspot.cumulative_packages_enabled'));
    }

    public function test_validity_deadline_caps_session_timeout(): void
    {
        $this->access->valid_until = now()->addSeconds(90);
        $this->access->save();

        $response = $this->authorizeAccess();

        $response->assertOk()->assertJsonPath('decision', 'accept');
        $this->assertGreaterThan(0, $response->json('session_timeout'));
        $this->assertLessThanOrEqual(90, $response->json('session_timeout'));
    }

    public function test_open_stale_accounting_session_fails_closed(): void
    {
        HotspotAccountingSession::create([
            'tenant_id' => $this->tenant->id,
            'hotspot_access_id' => $this->access->id,
            'nas_identity' => '198.51.100.44',
            'acctuniqueid' => 'stale-open-session',
            'username' => $this->access->username,
            'observed_session_seconds' => 600,
            'observed_input_octets' => 0,
            'observed_output_octets' => 0,
            'last_acct_at' => now()->subMinutes(20),
            'is_stopped' => false,
        ]);

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_reservation_release_requires_matching_username_and_nas(): void
    {
        $reservationId = $this->authorizeAccess()->assertOk()->json('reservation_id');

        $this->withToken('isolated-test-token')
            ->postJson('/api/internal/radius/reservations/release', [
                'reservation_id' => $reservationId,
                'username' => 'hotspot_access_other',
                'nas_ip' => '198.51.100.44',
            ])
            ->assertOk()
            ->assertJson(['released' => false]);

        $this->withToken('isolated-test-token')
            ->postJson('/api/internal/radius/reservations/release', [
                'reservation_id' => $reservationId,
                'username' => $this->access->username,
                'nas_ip' => '198.51.100.45',
            ])
            ->assertOk()
            ->assertJson(['released' => false]);

        $this->assertSame($reservationId, $this->access->fresh()->authorization_reservation_id);
    }

    public function test_router_from_another_tenant_fails_closed(): void
    {
        $otherTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Other Authorization Tenant',
            'slug' => 'other-authorization-'.Str::lower(Str::random(10)),
            'status' => 'active',
        ]);
        $otherRouter = Router::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Other Tenant NAS',
            'nas_ip' => '198.51.100.46',
            'management_ip' => '198.51.100.46',
            'status' => 'online',
        ]);

        $this->site->router_id = $otherRouter->id;
        $this->site->save();
        $this->access->router_id = $otherRouter->id;
        $this->access->save();

        $this->withToken('isolated-test-token')
            ->postJson('/api/internal/radius/authorize', [
                'username' => $this->access->username,
                'nas_ip' => '198.51.100.46',
            ])
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_expired_time_and_exhausted_data_entitlements_fail_closed(): void
    {
        $this->access->used_seconds = 3600;
        $this->access->save();

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->access->used_seconds = 0;
        $this->access->valid_until = now()->subSecond();
        $this->access->save();

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->access->valid_until = now()->addDay();
        $this->access->save();
        HotspotAccountingSession::create([
            'tenant_id' => $this->tenant->id,
            'hotspot_access_id' => $this->access->id,
            'nas_identity' => '198.51.100.44',
            'acctuniqueid' => 'exhausted-data-session',
            'username' => $this->access->username,
            'observed_session_seconds' => 0,
            'observed_input_octets' => 50 * 1024 * 1024,
            'observed_output_octets' => 0,
            'last_acct_at' => now(),
            'is_stopped' => true,
        ]);

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_radius_lookup_timeout_fails_closed_without_reserving(): void
    {
        $lookup = Mockery::mock(RadiusActiveSessionLookup::class);
        $lookup->shouldReceive('hasUnreconciledSession')
            ->once()
            ->andThrow(new \RuntimeException('simulated unavailable accounting database'));
        $this->app->instance(RadiusActiveSessionLookup::class, $lookup);

        $this->authorizeAccess()
            ->assertStatus(503)
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_open_or_unreconciled_radius_accounting_fails_closed(): void
    {
        $lookup = Mockery::mock(RadiusActiveSessionLookup::class);
        $lookup->shouldReceive('hasUnreconciledSession')->once()->andReturn(true);
        $this->app->instance(RadiusActiveSessionLookup::class, $lookup);

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_second_request_is_rejected_while_reservation_is_active(): void
    {
        $first = $this->authorizeAccess()->assertOk()->assertJsonPath('decision', 'accept');
        $this->assertNotEmpty($first->json('reservation_id'));

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertSame($first->json('reservation_id'), $this->access->fresh()->authorization_reservation_id);
    }

    public function test_expired_reservation_is_not_reclaimed_from_empty_session_snapshots(): void
    {
        $reservationId = (string) Str::uuid();
        $this->access->authorization_reservation_id = $reservationId;
        $this->access->authorization_reserved_at = now()->subMinutes(3);
        $this->access->authorization_reservation_expires_at = now()->subMinute();
        $this->access->authorization_reservation_nas_ip = '198.51.100.44';
        $this->access->save();

        $this->authorizeAccess()
            ->assertOk()
            ->assertJson(['decision' => 'reject']);

        $this->assertSame($reservationId, $this->access->fresh()->authorization_reservation_id);
    }

    public function test_stale_reservation_is_preserved_when_radius_lookup_fails(): void
    {
        $reservationId = (string) Str::uuid();
        $this->access->authorization_reservation_id = $reservationId;
        $this->access->authorization_reserved_at = now()->subMinutes(3);
        $this->access->authorization_reservation_expires_at = now()->subMinute();
        $this->access->authorization_reservation_nas_ip = '198.51.100.44';
        $this->access->save();

        $lookup = Mockery::mock(RadiusActiveSessionLookup::class);
        $lookup->shouldReceive('hasUnreconciledSession')->once()->andThrow(new \RuntimeException('lookup timeout'));
        $this->app->instance(RadiusActiveSessionLookup::class, $lookup);

        $this->authorizeAccess()
            ->assertStatus(503)
            ->assertJson(['decision' => 'reject']);

        $this->assertSame($reservationId, $this->access->fresh()->authorization_reservation_id);
    }

    public function test_reservation_ttl_cannot_exceed_the_hard_maximum(): void
    {
        config(['hotspot.radius_authorization_reservation_ttl_seconds' => 121]);

        $this->authorizeAccess()
            ->assertStatus(503)
            ->assertJson(['decision' => 'reject']);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_correlated_release_endpoint_clears_only_the_current_reservation(): void
    {
        $response = $this->authorizeAccess()->assertOk();
        $reservationId = $response->json('reservation_id');

        $this->withToken('isolated-test-token')
            ->postJson('/api/internal/radius/reservations/release', [
                'reservation_id' => $reservationId,
                'username' => $this->access->username,
                'nas_ip' => '198.51.100.44',
            ])
            ->assertOk()
            ->assertJson(['released' => true]);

        $this->assertNull($this->access->fresh()->authorization_reservation_id);
    }

    public function test_validated_accounting_start_consumes_matching_reservation(): void
    {
        $authorization = $this->authorizeAccess()->assertOk();
        $reservationId = $authorization->json('reservation_id');

        app(CumulativeAccountingReconciler::class)->reconcile($this->access, [
            'nas_identity' => '198.51.100.44',
            'acctuniqueid' => 'started-session-1',
            'username' => $this->access->username,
            'session_seconds' => 0,
            'input_octets' => 0,
            'output_octets' => 0,
            'authorization_class' => $authorization->json('radius_class'),
            'is_stopped' => false,
            'acct_at' => now(),
        ]);

        $this->assertNotNull($reservationId);
        $this->assertSame($reservationId, $authorization->json('radius_class'));
        $this->assertNull($this->access->fresh()->authorization_reservation_id);
        $this->assertDatabaseHas('hotspot_accounting_sessions', [
            'hotspot_access_id' => $this->access->id,
            'acctuniqueid' => 'started-session-1',
            'is_stopped' => false,
        ]);
    }

    public function test_stale_accounting_class_does_not_consume_a_new_reservation(): void
    {
        $this->authorizeAccess()->assertOk();
        $reservation = $this->access->fresh();
        $reservationId = $reservation->authorization_reservation_id;

        app(CumulativeAccountingReconciler::class)->reconcile($this->access, [
            'nas_identity' => '198.51.100.44',
            'acctuniqueid' => 'stale-class-session',
            'username' => $this->access->username,
            'session_seconds' => 0,
            'is_stopped' => false,
            'authorization_class' => (string) Str::uuid(),
            'acct_at' => now(),
        ]);

        $this->assertSame($reservationId, $this->access->fresh()->authorization_reservation_id);
    }

    public function test_cumulative_exhaustion_does_not_disconnect_through_a_foreign_tenant_router(): void
    {
        $this->assignForeignTenantRouter();

        $radiusSync = Mockery::mock(HotspotRadiusSyncService::class);
        $radiusSync->shouldReceive('deactivateAccess')->once()->andReturn(true);
        $sessionService = Mockery::mock(HotspotSessionService::class);
        $sessionService->shouldNotReceive('findByUsername');
        $sessionService->shouldNotReceive('disconnect');

        $result = (new CumulativeAccountingReconciler($radiusSync, $sessionService))->reconcile($this->access, [
            'nas_identity' => '198.51.100.44',
            'acctuniqueid' => 'foreign-router-exhaustion',
            'username' => $this->access->username,
            'session_seconds' => 3000,
            'is_stopped' => true,
        ]);

        $this->assertTrue($result['expired']);
        $meta = json_decode($this->access->fresh()->meta ?? '{}', true) ?: [];
        $this->assertTrue((bool) ($meta['router_disconnect_pending'] ?? false));
    }

    public function test_expiry_retry_does_not_disconnect_through_a_foreign_tenant_router(): void
    {
        $this->assignForeignTenantRouter();
        $this->access->valid_until = now()->subSecond();
        $this->access->save();

        $radiusSync = Mockery::mock(HotspotRadiusSyncService::class);
        $radiusSync->shouldReceive('deactivateAccess')->once()->andReturn(true);
        $expirySms = Mockery::mock(HotspotExpirySmsService::class);
        $expirySms->shouldReceive('notify')->once();
        $sessionService = Mockery::mock(HotspotSessionService::class);
        $sessionService->shouldNotReceive('findByUsername');
        $sessionService->shouldNotReceive('disconnect');

        $stats = (new AccessExpiryService($radiusSync, $sessionService, $expirySms))
            ->expireDueAccesses(['tenant_id' => $this->tenant->id]);

        $this->assertSame(1, $stats['failed']);
        $meta = json_decode($this->access->fresh()->meta ?? '{}', true) ?: [];
        $this->assertTrue((bool) ($meta['router_disconnect_pending'] ?? false));
    }

    private function authorizeAccess()
    {
        return $this->withToken('isolated-test-token')
            ->postJson('/api/internal/radius/authorize', [
                'username' => $this->access->username,
                'nas_ip' => '198.51.100.44',
            ]);
    }

    private function useNoUnreconciledRadiusSession(): void
    {
        $lookup = Mockery::mock(RadiusActiveSessionLookup::class);
        $lookup->shouldReceive('hasUnreconciledSession')
            ->zeroOrMoreTimes()
            ->andReturn(false);
        $this->app->instance(RadiusActiveSessionLookup::class, $lookup);
    }

    private function assignForeignTenantRouter(): void
    {
        $otherTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Foreign Router Tenant',
            'slug' => 'foreign-router-'.Str::lower(Str::random(10)),
            'status' => 'active',
        ]);
        $otherRouter = Router::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign Router',
            'nas_ip' => '203.0.113.44',
            'management_ip' => '203.0.113.44',
            'status' => 'online',
        ]);

        $this->site->router_id = $otherRouter->id;
        $this->site->save();
        $this->access->router_id = $otherRouter->id;
        $this->access->save();
    }

    public function test_radius_lookup_rejects_stopped_row_with_unreconciled_final_counters(): void
    {
        $stoppedAt = now()->subMinute()->startOfSecond();

        \Illuminate\Support\Facades\DB::connection('radius')->table('radacct')->where('username', $this->access->username)->delete();
        \Illuminate\Support\Facades\DB::connection('radius')->table('radacct')->insert([
            'acctsessionid' => 'sess-cnt-1',
            'acctuniqueid' => 'uniq-cnt-1',
            'username' => $this->access->username,
            'nasipaddress' => '192.0.2.10',
            'acctstarttime' => $stoppedAt->copy()->subMinutes(10),
            'acctstoptime' => $stoppedAt,
            'acctsessiontime' => 600,
            'acctinputoctets' => 1000,
            'acctoutputoctets' => 2000,
        ]);

        $session = HotspotAccountingSession::create([
            'tenant_id' => $this->tenant->id,
            'hotspot_access_id' => $this->access->id,
            'nas_identity' => '192.0.2.10',
            'acctuniqueid' => 'uniq-cnt-1',
            'username' => $this->access->username,
            'observed_session_seconds' => 300,
            'observed_input_octets' => 1000,
            'observed_output_octets' => 2000,
            'last_acct_at' => $stoppedAt,
            'stopped_at' => $stoppedAt,
            'is_stopped' => true,
        ]);

        $lookup = new \App\Services\Hotspot\RadiusActiveSessionLookup();
        $this->assertTrue($lookup->hasUnreconciledSession(
            $this->access->username,
            '192.0.2.10',
            null,
            $this->access->id
        ));

        $session->update(['observed_session_seconds' => 600]);

        $this->assertFalse($lookup->hasUnreconciledSession(
            $this->access->username,
            '192.0.2.10',
            null,
            $this->access->id
        ));
    }

    public function test_reconcile_accounting_fails_when_radacct_class_column_is_missing(): void
    {
        \Illuminate\Support\Facades\Schema::shouldReceive('connection')
            ->with('radius')
            ->andReturnSelf();
        \Illuminate\Support\Facades\Schema::shouldReceive('hasTable')
            ->with('radacct')
            ->andReturn(true);
        \Illuminate\Support\Facades\Schema::shouldReceive('getColumnListing')
            ->with('radacct')
            ->andReturn([
                'radacctid', 'acctuniqueid', 'nasipaddress', 'username', 'acctstarttime',
                'acctsessiontime', 'acctinputoctets', 'acctoutputoctets', 'acctstoptime', 'acctupdatetime',
            ]);

        $this->artisan('hotspot:reconcile-accounting')->assertExitCode(1);
    }
}
