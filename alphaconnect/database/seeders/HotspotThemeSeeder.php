<?php

namespace Database\Seeders;

use App\Models\HotspotTheme;
use App\Models\Tenant;
use App\Models\HotspotSite;
use App\Models\Package;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RouterOs\HotspotBundleGenerator;
use Illuminate\Database\Seeder;

class HotspotThemeSeeder extends Seeder
{
    public function run(): void
    {
        $site = HotspotSite::where('site_code', 'ALPHA-TEST-01')->first();
        $tenant = $site?->tenant ?? Tenant::where('slug', 'alphaconnect-test')->first() ?? Tenant::first();
        if (!$tenant) {
            $this->command->info('No tenant found; skipping hotspot theme seeding.');
            return;
        }

        $user = User::where('email', 'admin@alphaconnect.co.ke')->first();
        if ($user) {
            TenantUser::firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $user->id],
                ['role' => 'owner', 'status' => 'active']
            );
        }

        $themes = [
            [
                'name' => 'Default',
                'slug' => 'default',
                'template' => 'classic',
                'config' => [
                    'primary_color' => '#0d6efd',
                    'secondary_color' => '#084298',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Welcome to our network',
                    'contact_phone' => '+254700123456',
                    'payment_url' => '/hotspot/payment.php',
                    'footer_text' => 'Powered by AlphaConnect',
                    'cta_label' => 'Connect to Network',
                ],
            ],
            [
                'name' => 'Premium',
                'slug' => 'premium',
                'template' => 'aurora',
                'config' => [
                    'primary_color' => '#111827',
                    'secondary_color' => '#374151',
                    'logo_url' => '/images/logo-premium.png',
                    'welcome_text' => 'Premium access — enjoy fast internet',
                    'contact_phone' => '+254700654321',
                    'payment_url' => '/hotspot/payment.php',
                    'footer_text' => 'Premium service by AlphaConnect',
                    'cta_label' => 'Get Premium Access',
                ],
            ],
            [
                'name' => 'Student',
                'slug' => 'student',
                'template' => 'badge',
                'config' => [
                    'primary_color' => '#10b981',
                    'secondary_color' => '#047857',
                    'logo_url' => '/images/logo-student.png',
                    'welcome_text' => 'Student hotspot access',
                    'contact_phone' => '+254700222333',
                    'payment_url' => '/hotspot/payment.php',
                    'footer_text' => 'Need support? Visit the help desk',
                    'cta_label' => 'Redeem Voucher',
                ],
            ],
        ];

        $hasDefault = HotspotTheme::where('tenant_id', $tenant->id)
            ->where('is_default', true)
            ->exists();

        foreach ($themes as $t) {
            $theme = HotspotTheme::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'slug' => $t['slug'],
                ],
                array_merge($t, [
                    'tenant_id' => $tenant->id,
                    'layout' => $t['template'] === 'aurora' ? 'modern' : 'classic',
                    'status' => 'active',
                    'is_default' => $t['slug'] === 'default' && ! $hasDefault,
                ])
            );

            if ($theme->is_default) {
                $hasDefault = true;
            }

            $theme->settings()->firstOrCreate(
                ['setting_key' => 'primary_color'],
                ['setting_value' => $t['config']['primary_color'], 'setting_group' => 'colors']
            );
            $theme->settings()->firstOrCreate(
                ['setting_key' => 'secondary_color'],
                ['setting_value' => $t['config']['secondary_color'], 'setting_group' => 'colors']
            );
            $theme->settings()->firstOrCreate(
                ['setting_key' => 'welcome_text'],
                ['setting_value' => $t['config']['welcome_text'], 'setting_group' => 'branding']
            );
            $theme->settings()->firstOrCreate(
                ['setting_key' => 'footer_text'],
                ['setting_value' => $t['config']['footer_text'], 'setting_group' => 'branding']
            );
            $theme->settings()->firstOrCreate(
                ['setting_key' => 'cta_label'],
                ['setting_value' => $t['config']['cta_label'], 'setting_group' => 'branding']
            );

            $plans = Package::where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->where(function ($query) {
                    $query->where('is_hotspot_visible', true)->orWhereIn('access_type', ['hotspot', 'both']);
                })->pluck('id')->all();
            $theme->packages()->syncWithoutDetaching($plans);

            if ($site && $site->tenant_id === $tenant->id && $t['slug'] === 'default' && ! $site->active_theme_id) {
                $site->active_theme_id = $theme->id;
                $site->save();
                app(HotspotBundleGenerator::class)->generate($site->fresh());
            }
        }
    }
}
