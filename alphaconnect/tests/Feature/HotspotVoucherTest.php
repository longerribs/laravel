<?php

namespace Tests\Feature;

use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\HotspotVoucher;
use App\Models\Plan;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Modules\Outreach\Services\SmsWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HotspotVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected Plan $plan;
    protected HotspotSite $site;
    protected Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => 'tenant-vch-1',
            'name' => 'AlphaTest Voucher ISP',
            'slug' => 'alphatest-vch',
            'status' => 'active',
        ]);

        // Platform TalkSasa key is managed via config (TALKSASA_API_KEY in .env), not per-tenant DB rows.
        config(['services.talksasa.api_key' => 'test-platform-talksasa-key']);

        $this->router = Router::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Test Router',
            'management_ip' => '192.168.88.1',
            'status' => 'online',
        ]);

        $this->plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '1HR Hotspot Pass',
            'access_type' => 'hotspot',
            'price' => 20.00,
            'duration_hours' => 1,
            'status' => 'active',
            'is_public' => true,
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'site_code' => 'NAKURU01',
            'name' => 'Nakuru Site',
            'status' => 'active',
        ]);
    }

    public function test_it_redeems_valid_voucher_and_activates_access(): void
    {
        $voucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $this->router->id,
            'plan_id' => $this->plan->id,
            'code' => 'VCH-VALID-1234',
            'price' => 20.00,
            'duration_minutes' => 60,
            'status' => 'available',
        ]);

        $response = $this->postJson(route('hotspot.voucher.redeem'), [
            'voucher_code' => 'vch-valid-1234', // test case-insensitivity
            'phone' => '0711223344',
            'site_code' => $this->site->site_code,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'voucher_id' => $voucher->id,
        ]);

        $this->assertDatabaseHas('hotspot_vouchers', [
            'id' => $voucher->id,
            'status' => 'used',
            'used_by_phone' => '254711223344', // normalized phone check
        ]);
    }

    public function test_it_generates_voucher_and_sends_sms_when_toggle_is_enabled(): void
    {
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'voucher_queue_123'],
            ], 200),
        ]);

        app(SmsWalletService::class)->creditUnits($this->tenant->id, 10, 'voucher_sms_seed', 'Voucher SMS test balance');

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->from('/vouchers')->post(route('vouchers.generate'), [
            'plan_id' => $this->plan->id,
            'sms_phone' => '0711486334',
            'send_sms' => true,
        ]);

        $response->assertRedirect('/vouchers');
        $this->assertDatabaseHas('hotspot_vouchers', [
            'tenant_id' => $this->tenant->id,
            'send_sms' => true,
        ]);
        $this->assertDatabaseHas('sms_requests', [
            'recipient' => '254711486334',
            'status' => 'accepted',
        ]);
    }

    public function test_it_uses_platform_config_key_for_voucher_sms(): void
    {
        // Platform key set in setUp via config — no DB row needed
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'platform_config_key_ok'],
            ], 200),
        ]);

        app(SmsWalletService::class)->creditUnits($this->tenant->id, 10, 'voucher_sms_seed_config_key', 'Platform config key voucher SMS');

        $result = app(\App\Modules\Outreach\Services\SmsSendService::class)->sendSingle(
            $this->tenant->id,
            '0711486334',
            'Voucher SMS uses platform config key',
            null,
            null
        );

        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('sms_requests', [
            'tenant_id' => $this->tenant->id,
            'status' => 'accepted',
        ]);
        Http::assertSentCount(1);
        Http::assertSent(fn (\Illuminate\Http\Client\Request $req) =>
            $req->hasHeader('Authorization', 'Bearer test-platform-talksasa-key')
        );
    }

    public function test_it_fails_sms_when_platform_config_key_is_blank(): void
    {
        // Clear the platform key — should fail explicitly, never silently succeed
        config(['services.talksasa.api_key' => '']);

        Http::fake([
            '*talksasa*' => Http::response(['status' => 'success', 'data' => ['queue_uid' => 'should-not-be-used']], 200),
        ]);

        app(SmsWalletService::class)->creditUnits($this->tenant->id, 10, 'voucher_sms_seed_blank_key', 'Blank platform key test');

        $result = app(\App\Modules\Outreach\Services\SmsSendService::class)->sendSingle(
            $this->tenant->id,
            '0711486334',
            'Should fail when platform key is blank',
            null,
            null
        );

        $this->assertFalse($result['success']);
        $this->assertDatabaseHas('sms_requests', [
            'tenant_id' => $this->tenant->id,
            'status' => 'failed',
        ]);
        Http::assertSentCount(0);
    }

    public function test_it_generates_voucher_without_sms_when_toggle_is_disabled(): void
    {
        Http::fake();

        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->from('/vouchers')->post(route('vouchers.generate'), [
            'plan_id' => $this->plan->id,
            'sms_phone' => '0711486334',
            'send_sms' => false,
        ]);

        $response->assertRedirect('/vouchers');
        $this->assertDatabaseHas('hotspot_vouchers', [
            'tenant_id' => $this->tenant->id,
            'send_sms' => false,
        ]);
        $this->assertDatabaseMissing('sms_requests', [
            'recipient' => '254711486334',
        ]);
    }

    public function test_it_requires_phone_when_sms_is_enabled(): void
    {
        $user = User::factory()->create();
        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->from('/vouchers')->post(route('vouchers.generate'), [
            'plan_id' => $this->plan->id,
            'sms_phone' => '',
            'send_sms' => true,
        ]);

        $response->assertSessionHasErrors('sms_phone');
    }

    public function test_it_rejects_already_used_voucher(): void
    {
        $voucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $this->plan->id,
            'code' => 'VCH-USED-5555',
            'status' => 'used',
            'used_at' => now(),
        ]);

        $response = $this->postJson(route('hotspot.voucher.redeem'), [
            'voucher_code' => 'VCH-USED-5555',
            'site_code' => $this->site->site_code,
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'status' => 'used',
        ]);
    }

    public function test_it_rejects_voucher_from_different_router(): void
    {
        $otherRouter = Router::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Other Router',
            'management_ip' => '192.168.89.1',
            'status' => 'online',
        ]);

        $voucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'router_id' => $otherRouter->id,
            'plan_id' => $this->plan->id,
            'code' => 'VCH-OTHER-ROUTER',
            'status' => 'available',
        ]);

        $response = $this->postJson(route('hotspot.voucher.redeem'), [
            'voucher_code' => 'VCH-OTHER-ROUTER',
            'site_code' => $this->site->site_code, // Assigned to $this->router, not $otherRouter
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
    }
}
