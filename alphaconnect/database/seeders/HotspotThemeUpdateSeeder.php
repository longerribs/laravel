<?php

namespace Database\Seeders;

use App\Models\HotspotTheme;
use App\Models\Tenant;
use App\Models\Package;
use Illuminate\Database\Seeder;

class HotspotThemeUpdateSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::first();
        if (!$tenant) return;

        $themes = [
            [
                'name' => 'Vera Rubin',
                'slug' => 'vera-rubin',
                'template' => 'aurora',
                'layout' => 'modern',
                'is_default' => true,
                'config' => [
                    'primary_color' => '#d97706',
                    'secondary_color' => '#b45309',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(145deg, #070b14 0%, #0f172a 50%, #070b14 100%)',
                    'card_bg' => '#f8fafc',
                    'card_border' => '#e2e8f0',
                    'text_color' => '#0f172a',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Good evening, Alphanet! Get connected in seconds',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Powered by AlphaConnect · High-Speed Internet',
                    'cta_label' => 'Buy Now',
                ],
            ],
            [
                'name' => 'Default',
                'slug' => 'default',
                'template' => 'classic',
                'layout' => 'classic',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#0284c7',
                    'secondary_color' => '#0369a1',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(180deg, #090e1a 0%, #020617 100%)',
                    'card_bg' => '#f8fafc',
                    'card_border' => '#e2e8f0',
                    'text_color' => '#0f172a',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Welcome to our network — High-speed internet at your fingertips',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'AlphaConnect ISP · Reliable Campus & Community WiFi',
                    'cta_label' => 'Connect to Network',
                ],
            ],
            [
                'name' => 'Wise',
                'slug' => 'wise',
                'template' => 'aurora',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#b45309',
                    'secondary_color' => '#78350f',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(180deg, #1c1307 0%, #0c0803 100%)',
                    'card_bg' => '#fdfcf7',
                    'card_border' => '#e7dfcf',
                    'text_color' => '#1c1917',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Smart connectivity made simple. Choose your access pass',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Wise Net · Intelligent Bandwidth Solutions',
                    'cta_label' => 'Get Access',
                ],
            ],
            [
                'name' => 'Aurora',
                'slug' => 'aurora',
                'template' => 'aurora',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#6366f1',
                    'secondary_color' => '#4f46e5',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(135deg, #0b0d1e 0%, #1e1b4b 50%, #0b0d1e 100%)',
                    'card_bg' => '#f5f3ff',
                    'card_border' => '#ddd6fe',
                    'text_color' => '#1e1b4b',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Experience ultra-fast internet. Select a plan to begin',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Aurora Ultra Fiber · 24/7 Network Operations',
                    'cta_label' => 'Get Connected',
                ],
            ],
            [
                'name' => 'Lumen',
                'slug' => 'lumen',
                'template' => 'classic',
                'layout' => 'classic',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#ea580c',
                    'secondary_color' => '#c2410c',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(180deg, #fff7ed 0%, #ffedd5 100%)',
                    'card_bg' => '#fffaf5',
                    'card_border' => '#fed7aa',
                    'text_color' => '#431407',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Bright, fast & unlimited broadband for your devices',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Lumen High-Speed Fiber & Hotspot Network',
                    'cta_label' => 'Activate Pass',
                ],
            ],
            [
                'name' => 'Lumen Dark',
                'slug' => 'lumen-dark',
                'template' => 'classic',
                'layout' => 'dark',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#f59e0b',
                    'secondary_color' => '#d97706',
                    'surface_color' => '#18181b',
                    'background_color' => '#09090b',
                    'card_bg' => '#121215',
                    'card_border' => '#27272a',
                    'text_color' => '#fafafa',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Night mode active — Enjoy lightning-fast downloads',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Lumen Dark Edition · Premium Night & Day Access',
                    'cta_label' => 'Buy Pass',
                ],
            ],
            [
                'name' => 'Monochrome',
                'slug' => 'monochrome',
                'template' => 'minimal',
                'layout' => 'dark',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#e5a93c',
                    'secondary_color' => '#b07d1a',
                    'surface_color' => '#121212',
                    'background_color' => '#050505',
                    'card_bg' => '#0a0a0a',
                    'card_border' => '#222222',
                    'text_color' => '#f8fafc',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Welcome — Connect to high-speed WiFi in seconds',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'AlphaConnect Monochrome Network · Clean & Secure',
                    'cta_label' => 'Connect Now',
                ],
            ],
            [
                'name' => 'Minimal',
                'slug' => 'minimal',
                'template' => 'minimal',
                'layout' => 'light',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#09090b',
                    'secondary_color' => '#27272a',
                    'surface_color' => '#ffffff',
                    'background_color' => '#f8fafc',
                    'card_bg' => '#f1f5f9',
                    'card_border' => '#e2e8f0',
                    'text_color' => '#09090b',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Fast. Simple. No fuss internet access.',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Simple. Fast. Reliable. · Powered by AlphaConnect',
                    'cta_label' => 'Connect',
                ],
            ],
            [
                'name' => 'Modern',
                'slug' => 'modern',
                'template' => 'modern',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#ec4899',
                    'secondary_color' => '#db2777',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(135deg, #180914 0%, #300822 100%)',
                    'card_bg' => '#fdf2f8',
                    'card_border' => '#fbcfe8',
                    'text_color' => '#831843',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Next-generation fiber WiFi. Instant M-Pesa activation',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Modern Ultra-Fast Wi-Fi · Instant M-Pesa Integration',
                    'cta_label' => 'Instant Buy',
                ],
            ],
            [
                'name' => 'Gradient',
                'slug' => 'gradient',
                'template' => 'aurora',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#8b5cf6',
                    'secondary_color' => '#7c3aed',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(135deg, #09091a 0%, #201038 50%, #09091a 100%)',
                    'card_bg' => '#f5f3ff',
                    'card_border' => '#ddd6fe',
                    'text_color' => '#2e1065',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Supercharged bandwidth for streaming, gaming & work',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Powered by AlphaConnect Gradient Cloud Network',
                    'cta_label' => 'Supercharge Now',
                ],
            ],
            [
                'name' => 'Haraka',
                'slug' => 'haraka',
                'template' => 'badge',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#7c3aed',
                    'secondary_color' => '#5b21b6',
                    'surface_color' => '#ffffff',
                    'background_color' => '#f5f3ff',
                    'card_bg' => '#ede9fe',
                    'card_border' => '#c4b5fd',
                    'text_color' => '#1e1b4b',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Most people here pick this one. Instant Wi-Fi activation',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Haraka High-Speed Network · Instant Access Guaranteed',
                    'cta_label' => 'Quick Buy',
                ],
            ],
            [
                'name' => 'Clay',
                'slug' => 'clay',
                'template' => 'classic',
                'layout' => 'classic',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#78350f',
                    'secondary_color' => '#451a03',
                    'surface_color' => '#fef9c3',
                    'background_color' => '#fef3c7',
                    'card_bg' => '#fef08a',
                    'card_border' => '#fde047',
                    'text_color' => '#78350f',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Pick a tag, enter your number, and pay with Mobile Money',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Clay Warm Earth Network · Affordable Community Wi-Fi',
                    'cta_label' => 'Pay & Connect',
                ],
            ],
            [
                'name' => 'Grid',
                'slug' => 'grid',
                'template' => 'classic',
                'layout' => 'classic',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#0284c7',
                    'secondary_color' => '#0369a1',
                    'surface_color' => '#ffffff',
                    'background_color' => '#f0f9ff',
                    'card_bg' => '#e0f2fe',
                    'card_border' => '#bae6fd',
                    'text_color' => '#0c4a6e',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Internet Plans — Superfast, uncapped & reliable',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Grid Network Infrastructure · 99.9% Uptime SLA',
                    'cta_label' => 'Choose Plan',
                ],
            ],
            [
                'name' => 'Halo',
                'slug' => 'halo',
                'template' => 'badge',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#e5a93c',
                    'secondary_color' => '#b07d1a',
                    'surface_color' => '#ffffff',
                    'background_color' => '#fafaf9',
                    'card_bg' => '#f5f5f4',
                    'card_border' => '#e7e5e4',
                    'text_color' => '#292524',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Quick Connect — Tap to reconnect or buy a pass',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Halo High-Performance Wi-Fi · Seamless Roaming',
                    'cta_label' => 'Buy Access',
                ],
            ],
            [
                'name' => 'Lagoon',
                'slug' => 'lagoon',
                'template' => 'aurora',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#0891b2',
                    'secondary_color' => '#0e7490',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(180deg, #ecfeff 0%, #cffafe 100%)',
                    'card_bg' => '#e0f7fa',
                    'card_border' => '#a5f3fc',
                    'text_color' => '#164e63',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => "Choose a plan. It's fast. It's simple. Pay with Mobile Money.",
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Lagoon Ultra Fiber & Wi-Fi · Pure Speed',
                    'cta_label' => 'Get Online',
                ],
            ],
            [
                'name' => 'Neon',
                'slug' => 'neon',
                'template' => 'aurora',
                'layout' => 'dark',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#f43f5e',
                    'secondary_color' => '#e11d48',
                    'surface_color' => '#0f0f18',
                    'background_color' => '#06060a',
                    'card_bg' => '#0a0a12',
                    'card_border' => '#232338',
                    'text_color' => '#f8fafc',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Welcome to ALPHANET Cyber. Select a package to get started',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Neon Cyber Network · 24/7 Always Online',
                    'cta_label' => 'Jack In',
                ],
            ],
            [
                'name' => 'Sunrise',
                'slug' => 'sunrise',
                'template' => 'aurora',
                'layout' => 'modern',
                'is_default' => false,
                'config' => [
                    'primary_color' => '#f97316',
                    'secondary_color' => '#ea580c',
                    'surface_color' => '#ffffff',
                    'background_color' => 'linear-gradient(180deg, #fff7ed 0%, #fed7aa 100%)',
                    'card_bg' => '#fffaf5',
                    'card_border' => '#ffedd5',
                    'text_color' => '#431407',
                    'logo_url' => '/images/logo-default.png',
                    'welcome_text' => 'Pick your plan. Pay with Mobile Money. Online in seconds.',
                    'contact_phone' => '+254711486334',
                    'footer_text' => 'Sunrise High-Speed Morning & Day Access',
                    'cta_label' => 'Start Browsing',
                ],
            ],
        ];

        $packages = Package::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->where('is_hotspot_visible', true)
            ->pluck('id')
            ->all();

        $hasDefault = HotspotTheme::where('tenant_id', $tenant->id)
            ->where('is_default', true)
            ->exists();

        foreach ($themes as $t) {
            $theme = HotspotTheme::firstOrCreate(
                ['tenant_id' => $tenant->id, 'slug' => $t['slug']],
                [
                    'name' => $t['name'],
                    'template' => $t['template'],
                    'layout' => $t['layout'],
                    'status' => 'active',
                    'is_default' => $t['is_default'] && ! $hasDefault,
                    'config' => $t['config'],
                ]
            );

            if ($theme->is_default) {
                $hasDefault = true;
            }

            // Also synchronize settings relationship if needed
            foreach ($t['config'] as $key => $val) {
                if (is_string($val)) {
                    $theme->settings()->firstOrCreate(
                        ['setting_key' => $key],
                        ['setting_value' => $val, 'setting_group' => 'branding']
                    );
                }
            }

            if (!empty($packages)) {
                $theme->packages()->syncWithoutDetaching($packages);
            }
        }
    }
}
