<?php

namespace Tests\Feature;

use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Models\HotspotThemeSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HotspotPortalConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_active_theme_site_config_for_a_site(): void
    {
        $tenant = Tenant::create([
            'uuid' => 'tenant-alpha-1',
            'name' => 'AlphaNet',
            'slug' => 'alphanet',
            'account_number' => 'ACCT-ALPHA-1',
            'email' => 'admin@alphanet.test',
            'phone' => '+254700111111',
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        $theme = HotspotTheme::create([
            'tenant_id' => $tenant->id,
            'name' => 'Aurora',
            'slug' => 'aurora',
            'template' => 'aurora',
            'layout' => 'modern',
            'status' => 'active',
            'is_default' => true,
            'config' => [
                'welcome_text' => 'Welcome to AlphaNet',
                'footer_text' => 'Powered by AlphaConnect',
                'cta_label' => 'Connect now',
                'logo_url' => '/images/logo.png',
                'contact_phone' => '+254700111111',
            ],
        ]);

        HotspotThemeSetting::create([
            'theme_id' => $theme->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#0ea5e9',
        ]);

        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'MOLO01',
            'name' => 'Molo Town Hotspot',
            'active_theme_id' => $theme->id,
            'brand_name' => 'AlphaNet Molo',
            'contact_phone' => '+254700222222',
            'portal_mode' => 'live',
        ]);

        $response = $this->getJson('/api/portal-config?site_id=' . $site->site_code);

        $response->assertOk();
        $response->assertJsonPath('site.site_code', 'MOLO01');
        $response->assertJsonPath('theme.id', $theme->id);
        $response->assertJsonPath('branding.welcome_text', 'Welcome to AlphaNet');
        $response->assertJsonPath('tokens.primary_color', '#0ea5e9');
        $response->assertJsonPath('site.brand_name', 'AlphaNet Molo');
    }

    public function test_it_uses_site_override_before_theme_default_values(): void
    {
        $tenant = Tenant::create([
            'uuid' => 'tenant-busia-1',
            'name' => 'Busia WiFi',
            'slug' => 'busia-wifi',
            'account_number' => 'ACCT-BUSIA-1',
            'email' => 'admin@busia.test',
            'phone' => '+254700444444',
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        $theme = HotspotTheme::create([
            'tenant_id' => $tenant->id,
            'name' => 'Default',
            'slug' => 'default',
            'template' => 'classic',
            'layout' => 'classic',
            'status' => 'active',
            'config' => [
                'welcome_text' => 'Welcome to network',
                'cta_label' => 'Get online',
                'contact_phone' => '+254700000000',
            ],
        ]);

        HotspotThemeSetting::create([
            'theme_id' => $theme->id,
            'setting_key' => 'primary_color',
            'setting_value' => '#111827',
        ]);

        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'BUSA02',
            'name' => 'Busia Access',
            'active_theme_id' => $theme->id,
            'brand_name' => 'Busia WiFi',
            'contact_phone' => '+254700333333',
            'portal_mode' => 'live',
        ]);

        $response = $this->getJson('/api/portal-config?site_id=' . $site->site_code);

        $response->assertOk();
        $response->assertJsonPath('branding.contact_phone', '+254700333333');
        $response->assertJsonPath('branding.welcome_text', 'Welcome to network');
        $response->assertJsonPath('tokens.primary_color', '#111827');
    }

    public function test_it_persists_full_site_and_theme_settings_when_updating_a_site(): void
    {
        $user = User::factory()->create();

        $tenant = Tenant::create([
            'uuid' => 'tenant-admin-save-1',
            'name' => 'Portal Admin Test',
            'slug' => 'portal-admin-test',
            'account_number' => 'ACCT-ADMIN-1',
            'email' => 'admin@portal.test',
            'phone' => '+254700555555',
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);

        $theme = HotspotTheme::create([
            'tenant_id' => $tenant->id,
            'name' => 'Aurora',
            'slug' => 'aurora',
            'template' => 'aurora',
            'layout' => 'modern',
            'status' => 'active',
            'config' => [
                'welcome_text' => 'Welcome',
                'footer_text' => 'Powered by AlphaConnect',
                'cta_label' => 'Connect now',
                'primary_color' => '#0ea5e9',
                'secondary_color' => '#1d4ed8',
                'logo_url' => '/images/logo.png',
                'contact_phone' => '+254700111111',
            ],
        ]);

        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'SAVE01',
            'name' => 'Save Test Site',
            'active_theme_id' => null,
            'brand_name' => 'Old Brand',
            'contact_phone' => '+254700222222',
            'portal_mode' => 'live',
            'config_overrides' => [],
        ]);

        $response = $this
            ->actingAs($user)
            ->put(route('hotspot.sites.update', $site), [
                'name' => 'Updated Site',
                'site_code' => 'SAVE01',
                'active_theme_id' => $theme->id,
                'brand_name' => 'New Brand',
                'contact_phone' => '+254700333333',
                'portal_mode' => 'static',
                'custom_css' => 'body{background:#111;}',
                'primary_color' => '#123456',
                'secondary_color' => '#654321',
                'welcome_text' => 'Welcome to the new site',
                'footer_text' => 'Custom footer',
                'cta_label' => 'Get online',
                'logo_url' => '/images/new-logo.png',
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect();

        $site->refresh();
        $this->assertSame($theme->id, $site->active_theme_id);
        $this->assertSame('Updated Site', $site->name);
        $this->assertSame('New Brand', $site->brand_name);
        $this->assertSame('+254700333333', $site->contact_phone);
        $this->assertSame('static', $site->portal_mode);
        $this->assertSame('body{background:#111;}', $site->custom_css);
        $this->assertSame('#123456', $site->config_overrides['primary_color']);
        $this->assertSame('#654321', $site->config_overrides['secondary_color']);
        $this->assertSame('Welcome to the new site', $site->config_overrides['welcome_text']);
        $this->assertSame('/images/new-logo.png', $theme->fresh()->config['logo_url']);
    }

    public function test_it_returns_404_for_an_unknown_site(): void
    {
        $response = $this->getJson('/api/portal-config?site_id=NOPE');

        $response->assertStatus(404);
    }

    public function test_it_exposes_cumulative_time_policy_fields_in_portal_config(): void
    {
        config()->set('hotspot.cumulative_packages_enabled', true);

        $tenant = \App\Models\Tenant::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Portal Cum Tenant',
            'slug' => 'portal-cum-' . uniqid(),
            'status' => 'active',
        ]);

        $site = \App\Models\HotspotSite::create([
            'tenant_id' => $tenant->id,
            'site_code' => 'CUMSITE1',
            'name' => 'Cumulative Site',
            'brand_name' => 'Cumulative Brand',
            'is_active' => true,
        ]);

        $plan = \App\Models\Plan::create([
            'tenant_id' => $tenant->id,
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
            'is_hotspot_visible' => true,
        ]);

        $response = $this->getJson('/api/portal-config?site_id=' . $site->site_code);
        $response->assertOk();
        $packages = $response->json('packages');
        $found = collect($packages)->firstWhere('id', $plan->id);
        $this->assertNotNull($found);
        $this->assertSame('cumulative', $found['time_policy']);
        $this->assertSame(3600, $found['cumulative_quota_seconds']);
        $this->assertSame(86400, $found['validity_seconds']);
    }
}
