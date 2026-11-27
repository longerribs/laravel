<?php

namespace Database\Seeders;

use App\Models\HotspotTheme;
use App\Models\HotspotPortal;
use App\Models\HotspotSite;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class TenantStarterWorkspaceSeeder extends Seeder
{
    public function run(int $tenantId): void
    {
        $tenant = Tenant::query()->findOrFail($tenantId);

        $theme = HotspotTheme::firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'default'],
            [
                'name' => 'Default',
                'template' => 'classic',
                'layout' => 'classic',
                'status' => 'active',
                'is_default' => true,
                'config' => [
                    'primary_color' => '#0d6efd',
                    'secondary_color' => '#084298',
                    'welcome_text' => 'Welcome to ' . $tenant->name,
                    'footer_text' => 'Powered by ' . $tenant->name,
                    'contact_phone' => $tenant->phone,
                    'cta_label' => 'Connect to Network',
                ],
            ]
        );

        $settings = [
            'primary_color' => ['value' => '#0d6efd', 'group' => 'colors'],
            'secondary_color' => ['value' => '#084298', 'group' => 'colors'],
            'welcome_text' => ['value' => 'Welcome to ' . $tenant->name, 'group' => 'branding'],
            'footer_text' => ['value' => 'Powered by ' . $tenant->name, 'group' => 'branding'],
            'contact_phone' => ['value' => (string) $tenant->phone, 'group' => 'branding'],
            'cta_label' => ['value' => 'Connect to Network', 'group' => 'branding'],
        ];

        foreach ($settings as $key => $setting) {
            $theme->settings()->firstOrCreate(
                ['setting_key' => $key],
                [
                    'setting_value' => $setting['value'],
                    'setting_group' => $setting['group'],
                ]
            );
        }

        $siteCode = 'TEN' . $tenant->id . '-PREVIEW';
        $portalSlug = 'tenant-' . $tenant->id . '-preview';

        $portal = HotspotPortal::firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => $portalSlug],
            [
                'theme_id' => $theme->id,
                'name' => $tenant->name . ' Preview Portal',
                'status' => 'active',
            ]
        );

        HotspotSite::firstOrCreate(
            ['site_code' => $siteCode],
            [
                'tenant_id' => $tenant->id,
                'portal_id' => $portal->id,
                'router_id' => null,
                'name' => $tenant->name . ' Preview Site',
                'brand_name' => $tenant->name,
                'contact_phone' => $tenant->phone,
                'portal_mode' => 'preview',
                'nas_identifier' => $siteCode,
                'active_theme_id' => $theme->id,
                'status' => 'inactive',
            ]
        );
    }
}