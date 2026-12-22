<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Models\HotspotVoucher;
use App\Models\Package;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TransActionKe;
use App\Models\TvDevice;
use App\Models\User;
use App\Services\Packages\PackageMetricService;
use App\Services\Payments\DarajaClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PackageAndPortalOverhaulTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected HotspotSite $site;
    protected HotspotTheme $theme;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => 'tenant-test-overhaul',
            'name' => 'AlphaConnect Fiber',
            'slug' => 'alphaconnect-fiber',
            'account_number' => 'ACCT-FIBER-1',
            'email' => 'admin@fiber.test',
            'phone' => '+254711486334',
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        $this->theme = HotspotTheme::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Vera Rubin',
            'slug' => 'vera-rubin',
            'template' => 'aurora',
            'layout' => 'modern',
            'status' => 'active',
            'is_default' => true,
            'config' => [
                'primary_color' => '#d97706',
                'secondary_color' => '#b45309',
                'welcome_text' => 'Good evening! Get connected in seconds',
                'contact_phone' => '+254711486334',
            ],
        ]);

        $this->site = HotspotSite::create([
            'tenant_id' => $this->tenant->id,
            'site_code' => 'MOLO_MAIN',
            'name' => 'Molo Campus WiFi',
            'brand_name' => 'Alphanet Campus',
            'active_theme_id' => $this->theme->id,
            'portal_mode' => 'live',
        ]);
    }

    /**
     * Test creating a TV Package with shared users limit.
     */
    public function test_can_create_tv_package_with_shared_users(): void
    {
        $tvPlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'TV Flix Moviebox',
            'access_type' => 'tv',
            'shared_users' => 4,
            'speed_download_mbps' => 15,
            'speed_upload_mbps' => 10,
            'price' => 750.00,
            'billing_cycle' => 'monthly',
            'duration_hours' => 720,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $this->assertDatabaseHas('plans', [
            'id' => $tvPlan->id,
            'access_type' => 'tv',
            'shared_users' => 4,
            'name' => 'TV Flix Moviebox',
        ]);

        $this->assertEquals('4 Devices', $tvPlan->shared_users_label);
    }

    /**
     * Test that click-to-hide (is_hotspot_visible = false) strictly hides packages from portal config.
     */
    public function test_click_to_hide_strictly_hides_packages_from_portal_config(): void
    {
        $visiblePlan = Package::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Visible 24 Hours',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 2,
            'price' => 50.00,
            'billing_cycle' => 'daily',
            'duration_hours' => 24,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $hiddenPlan = Package::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Hidden Secret Plan',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 10,
            'speed_upload_mbps' => 5,
            'price' => 20.00,
            'billing_cycle' => 'hourly',
            'duration_hours' => 4,
            'status' => 'active',
            'is_hotspot_visible' => false,
        ]);

        $cumulativePlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Metered 1 Hour',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 5,
            'speed_upload_mbps' => 2,
            'price' => 40.00,
            'billing_cycle' => 'custom',
            'duration_hours' => 24,
            'time_policy' => 'cumulative',
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        // Attach plans to theme
        $this->theme->packages()->sync([$visiblePlan->id, $hiddenPlan->id, $cumulativePlan->id]);

        $config = $this->site->resolvePortalConfig();

        $packageIds = collect($config['packages'])->pluck('id')->all();
        $this->assertContains($visiblePlan->id, $packageIds);
        $this->assertNotContains($hiddenPlan->id, $packageIds, 'Hidden package must not appear in portal packages list');
        $this->assertNotContains($cumulativePlan->id, $packageIds, 'Cumulative sales stay hidden until the release gate is enabled');
    }

    /**
     * Test PackageMetricService deterministic tagging (BEST SELLER, POPULAR, BEST VALUE).
     */
    public function test_package_metric_service_calculates_auto_tags(): void
    {
        $bestSellerPlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '4 Days Unlimited',
            'access_type' => 'hotspot',
            'price' => 100.00,
            'duration_hours' => 96,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $valuePlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '20 Value Pack Unlimited',
            'access_type' => 'hotspot',
            'price' => 20.00,
            'duration_hours' => 48,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        // Create completed transactions
        for ($i = 0; $i < 5; $i++) {
            TransActionKe::create([
                'tenant_id' => $this->tenant->id,
                'plan_id' => $bestSellerPlan->id,
                'transaction_type' => 'mpesa_stk',
                'trans_id' => 'TX-BS-' . $i,
                'trans_amount' => 100.00,
                'msisdn' => '25471100000' . $i,
                'status' => 'completed',
                'created_at' => Carbon::now()->subDays(2),
            ]);
        }

        for ($i = 0; $i < 2; $i++) {
            TransActionKe::create([
                'tenant_id' => $this->tenant->id,
                'plan_id' => $valuePlan->id,
                'transaction_type' => 'mpesa_stk',
                'trans_id' => 'TX-VAL-' . $i,
                'trans_amount' => 20.00,
                'msisdn' => '25471199999' . $i,
                'status' => 'completed',
                'created_at' => Carbon::now()->subDays(1),
            ]);
        }

        $metricService = new PackageMetricService();
        $metricService->clearCache($this->tenant->id);

        $enriched = $metricService->enrichPackages([$bestSellerPlan, $valuePlan], $this->tenant->id);
        $bestSellerEnriched = $enriched->firstWhere('id', $bestSellerPlan->id);

        $this->assertEquals('BEST SELLER', $bestSellerEnriched->auto_tag);
        $this->assertEquals(5, $bestSellerEnriched->sold_this_month);
    }

    /**
     * Test TV Device setup flow and MAC address validation.
     */
    public function test_tv_device_setup_initiates_and_validates_mac(): void
    {
        $tvPlan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '1 Day TV Pass',
            'access_type' => 'tv',
            'shared_users' => 1,
            'price' => 60.00,
            'billing_cycle' => 'daily',
            'duration_hours' => 24,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        // Mock DarajaClient
        $mockDaraja = $this->createMock(DarajaClient::class);
        $mockDaraja->method('initiateStkPush')->willReturn([
            'success' => true,
            'checkout_request_id' => 'ws_CO_TEST_TV_123',
            'merchant_request_id' => 'MR_TEST_TV_123',
            'customer_message' => 'Enter M-Pesa PIN',
        ]);
        $this->app->instance(DarajaClient::class, $mockDaraja);

        // 1. Invalid MAC should fail validation
        $invalidResponse = $this->postJson(route('hotspot.tv.initiate'), [
            'site_code' => $this->site->site_code,
            'plan_id' => $tvPlan->id,
            'tv_mac' => 'INVALID-MAC-ADDRESS',
            'msisdn' => '0711486334',
        ]);
        $invalidResponse->assertStatus(422);

        // 2. Valid MAC should succeed and create TvDevice record
        $validResponse = $this->postJson(route('hotspot.tv.initiate'), [
            'site_code' => $this->site->site_code,
            'plan_id' => $tvPlan->id,
            'tv_mac' => '4c:eb:d6:78:2a:1b',
            'msisdn' => '0711486334',
        ]);

        $validResponse->assertOk();
        $validResponse->assertJsonPath('success', true);

        $this->assertDatabaseHas('tv_devices', [
            'mac_address' => '4C:EB:D6:78:2A:1B',
            'status' => 'pending',
            'plan_id' => $tvPlan->id,
        ]);
    }

    /**
     * Test Quick Connect with voucher redemption and cookie generation.
     */
    public function test_quick_connect_redeems_voucher_and_sets_cookie(): void
    {
        $plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => '1 Hour Voucher Pass',
            'access_type' => 'hotspot',
            'price' => 15.00,
            'duration_hours' => 1,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $voucher = HotspotVoucher::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $plan->id,
            'code' => 'VCH-TEST-7890',
            'price' => 15.00,
            'duration_minutes' => 60,
            'status' => 'available',
        ]);

        $response = $this->postJson(route('hotspot.quick_connect'), [
            'site_code' => $this->site->site_code,
            'voucher_code' => 'VCH-TEST-7890',
            'phone' => '0711486334',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertCookie('alphaconnect_autoconnect');

        $this->assertDatabaseHas('hotspot_vouchers', [
            'id' => $voucher->id,
            'status' => 'used',
        ]);
    }

    public function test_hotspot_preview_page_and_apply_theme()
    {
        $user = \App\Models\User::factory()->create();
        \App\Models\TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $theme = HotspotTheme::firstOrCreate([
            'slug' => 'vera-rubin-test',
        ], [
            'name' => 'Vera Rubin Test',
            'tenant_id' => $this->tenant->id,
            'template' => 'aurora',
            'status' => 'active',
            'config' => [
                'primary_color' => '#d97706',
                'secondary_color' => '#b45309',
            ],
        ]);

        $response = $this->actingAs($user)->get(route('hotspot.preview'));
        $response->assertOk();

        // Apply theme to site
        $applyResponse = $this->actingAs($user)->postJson(route('hotspot.preview.apply'), [
            'site_id' => $this->site->id,
            'theme_id' => $theme->id,
        ]);

        $applyResponse->assertOk();
        $applyResponse->assertJsonPath('ok', true);

        $this->assertEquals($theme->id, $this->site->fresh()->active_theme_id);

        // Theme preview endpoint renders dynamic portal
        $themePreviewResponse = $this->actingAs($user)->get(route('hotspot.preview.theme', ['id' => $theme->id]) . '?site_id=' . $this->site->id);
        $themePreviewResponse->assertOk();
    }

    /**
     * Test AutoConnect check detects encrypted cookie and returns active subscription metadata.
     */
    public function test_autoconnect_check_detects_valid_cookie_and_returns_session_details(): void
    {
        $plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Premium Unlimited',
            'access_type' => 'hotspot',
            'price' => 100.00,
            'duration_hours' => 24,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $access = HotspotAccess::create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => $plan->id,
            'username' => 'user_auto_test',
            'status' => 'active',
            'expires_at' => now()->addHours(12),
        ]);

        $cookiePayload = \Illuminate\Support\Facades\Crypt::encryptString(json_encode([
            'access_id' => $access->id,
            'created_at' => time(),
        ]));

        $response = $this->call(
            'GET',
            route('hotspot.autoconnect.check'),
            [],
            ['alphaconnect_autoconnect' => $cookiePayload],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );

        $response->assertOk();
        $response->assertJsonPath('can_autoconnect', true);
        $response->assertJsonPath('package_name', 'Premium Unlimited');
        $response->assertJsonPath('username', 'user_auto_test');
    }

    public function test_can_create_cumulative_hotspot_package(): void
    {
        $plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Cumulative 1Hr',
            'access_type' => 'hotspot',
            'shared_users' => 1,
            'speed_download_mbps' => 10,
            'speed_upload_mbps' => 5,
            'price' => 100,
            'billing_cycle' => 'custom',
            'time_policy' => 'cumulative',
            'duration_hours' => 1,
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'status' => 'active',
            'is_hotspot_visible' => true,
        ]);

        $this->assertTrue($plan->isCumulative());
        $this->assertDatabaseHas('plans', [
            'tenant_id' => $this->tenant->id,
            'name' => 'Cumulative 1Hr',
            'time_policy' => 'cumulative',
            'cumulative_quota_seconds' => 3600,
            'validity_seconds' => 86400,
            'shared_users' => 1,
        ]);
    }
}


