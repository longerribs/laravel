<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $themes = [
            ['name' => 'Vera Rubin', 'slug' => 'vera-rubin', 'template' => 'aurora', 'layout' => 'modern', 'default' => true, 'config' => ['primary_color' => '#d97706', 'secondary_color' => '#b45309', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(145deg, #070b14 0%, #0f172a 50%, #070b14 100%)', 'card_bg' => '#f8fafc', 'card_border' => '#e2e8f0', 'text_color' => '#0f172a', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Good evening, Alphanet! Get connected in seconds', 'contact_phone' => '+254711486334', 'footer_text' => 'Powered by AlphaConnect · High-Speed Internet', 'cta_label' => 'Buy Now']],
            ['name' => 'Default', 'slug' => 'default', 'template' => 'classic', 'layout' => 'classic', 'default' => false, 'config' => ['primary_color' => '#0284c7', 'secondary_color' => '#0369a1', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(180deg, #090e1a 0%, #020617 100%)', 'card_bg' => '#f8fafc', 'card_border' => '#e2e8f0', 'text_color' => '#0f172a', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Welcome to our network — High-speed internet at your fingertips', 'contact_phone' => '+254711486334', 'footer_text' => 'AlphaConnect ISP · Reliable Campus & Community WiFi', 'cta_label' => 'Connect to Network']],
            ['name' => 'Wise', 'slug' => 'wise', 'template' => 'aurora', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#b45309', 'secondary_color' => '#78350f', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(180deg, #1c1307 0%, #0c0803 100%)', 'card_bg' => '#fdfcf7', 'card_border' => '#e7dfcf', 'text_color' => '#1c1917', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Smart connectivity made simple. Choose your access pass', 'contact_phone' => '+254711486334', 'footer_text' => 'Wise Net · Intelligent Bandwidth Solutions', 'cta_label' => 'Get Access']],
            ['name' => 'Aurora', 'slug' => 'aurora', 'template' => 'aurora', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#6366f1', 'secondary_color' => '#4f46e5', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(135deg, #0b0d1e 0%, #1e1b4b 50%, #0b0d1e 100%)', 'card_bg' => '#f5f3ff', 'card_border' => '#ddd6fe', 'text_color' => '#1e1b4b', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Experience ultra-fast internet. Select a plan to begin', 'contact_phone' => '+254711486334', 'footer_text' => 'Aurora Ultra Fiber · 24/7 Network Operations', 'cta_label' => 'Get Connected']],
            ['name' => 'Lumen', 'slug' => 'lumen', 'template' => 'classic', 'layout' => 'classic', 'default' => false, 'config' => ['primary_color' => '#ea580c', 'secondary_color' => '#c2410c', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(180deg, #fff7ed 0%, #ffedd5 100%)', 'card_bg' => '#fffaf5', 'card_border' => '#fed7aa', 'text_color' => '#431407', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Bright, fast & unlimited broadband for your devices', 'contact_phone' => '+254711486334', 'footer_text' => 'Lumen High-Speed Fiber & Hotspot Network', 'cta_label' => 'Activate Pass']],
            ['name' => 'Lumen Dark', 'slug' => 'lumen-dark', 'template' => 'classic', 'layout' => 'dark', 'default' => false, 'config' => ['primary_color' => '#f59e0b', 'secondary_color' => '#d97706', 'surface_color' => '#18181b', 'background_color' => '#09090b', 'card_bg' => '#121215', 'card_border' => '#27272a', 'text_color' => '#fafafa', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Night mode active — Enjoy lightning-fast downloads', 'contact_phone' => '+254711486334', 'footer_text' => 'Lumen Dark Edition · Premium Night & Day Access', 'cta_label' => 'Buy Pass']],
            ['name' => 'Monochrome', 'slug' => 'monochrome', 'template' => 'minimal', 'layout' => 'dark', 'default' => false, 'config' => ['primary_color' => '#e5a93c', 'secondary_color' => '#b07d1a', 'surface_color' => '#121212', 'background_color' => '#050505', 'card_bg' => '#0a0a0a', 'card_border' => '#222222', 'text_color' => '#f8fafc', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Welcome — Connect to high-speed WiFi in seconds', 'contact_phone' => '+254711486334', 'footer_text' => 'AlphaConnect Monochrome Network · Clean & Secure', 'cta_label' => 'Connect Now']],
            ['name' => 'Minimal', 'slug' => 'minimal', 'template' => 'minimal', 'layout' => 'light', 'default' => false, 'config' => ['primary_color' => '#09090b', 'secondary_color' => '#27272a', 'surface_color' => '#ffffff', 'background_color' => '#f8fafc', 'card_bg' => '#f1f5f9', 'card_border' => '#e2e8f0', 'text_color' => '#09090b', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Fast. Simple. No fuss internet access.', 'contact_phone' => '+254711486334', 'footer_text' => 'Simple. Fast. Reliable. · Powered by AlphaConnect', 'cta_label' => 'Connect']],
            ['name' => 'Modern', 'slug' => 'modern', 'template' => 'modern', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#ec4899', 'secondary_color' => '#db2777', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(135deg, #180914 0%, #300822 100%)', 'card_bg' => '#fdf2f8', 'card_border' => '#fbcfe8', 'text_color' => '#831843', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Next-generation fiber WiFi. Instant M-Pesa activation', 'contact_phone' => '+254711486334', 'footer_text' => 'Modern Ultra-Fast Wi-Fi · Instant M-Pesa Integration', 'cta_label' => 'Instant Buy']],
            ['name' => 'Gradient', 'slug' => 'gradient', 'template' => 'aurora', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#8b5cf6', 'secondary_color' => '#7c3aed', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(135deg, #09091a 0%, #201038 50%, #09091a 100%)', 'card_bg' => '#f5f3ff', 'card_border' => '#ddd6fe', 'text_color' => '#2e1065', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Supercharged bandwidth for streaming, gaming & work', 'contact_phone' => '+254711486334', 'footer_text' => 'Powered by AlphaConnect Gradient Cloud Network', 'cta_label' => 'Supercharge Now']],
            ['name' => 'Haraka', 'slug' => 'haraka', 'template' => 'badge', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#7c3aed', 'secondary_color' => '#5b21b6', 'surface_color' => '#ffffff', 'background_color' => '#f5f3ff', 'card_bg' => '#ede9fe', 'card_border' => '#c4b5fd', 'text_color' => '#1e1b4b', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Most people here pick this one. Instant Wi-Fi activation', 'contact_phone' => '+254711486334', 'footer_text' => 'Haraka High-Speed Network · Instant Access Guaranteed', 'cta_label' => 'Quick Buy']],
            ['name' => 'Clay', 'slug' => 'clay', 'template' => 'classic', 'layout' => 'classic', 'default' => false, 'config' => ['primary_color' => '#78350f', 'secondary_color' => '#451a03', 'surface_color' => '#fef9c3', 'background_color' => '#fef3c7', 'card_bg' => '#fef08a', 'card_border' => '#fde047', 'text_color' => '#78350f', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Pick a tag, enter your number, and pay with Mobile Money', 'contact_phone' => '+254711486334', 'footer_text' => 'Clay Warm Earth Network · Affordable Community Wi-Fi', 'cta_label' => 'Pay & Connect']],
            ['name' => 'Grid', 'slug' => 'grid', 'template' => 'classic', 'layout' => 'classic', 'default' => false, 'config' => ['primary_color' => '#0284c7', 'secondary_color' => '#0369a1', 'surface_color' => '#ffffff', 'background_color' => '#f0f9ff', 'card_bg' => '#e0f2fe', 'card_border' => '#bae6fd', 'text_color' => '#0c4a6e', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Internet Plans — Superfast, uncapped & reliable', 'contact_phone' => '+254711486334', 'footer_text' => 'Grid Network Infrastructure · 99.9% Uptime SLA', 'cta_label' => 'Choose Plan']],
            ['name' => 'Halo', 'slug' => 'halo', 'template' => 'badge', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#e5a93c', 'secondary_color' => '#b07d1a', 'surface_color' => '#ffffff', 'background_color' => '#fafaf9', 'card_bg' => '#f5f5f4', 'card_border' => '#e7e5e4', 'text_color' => '#292524', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Quick Connect — Tap to reconnect or buy a pass', 'contact_phone' => '+254711486334', 'footer_text' => 'Halo High-Performance Wi-Fi · Seamless Roaming', 'cta_label' => 'Buy Access']],
            ['name' => 'Lagoon', 'slug' => 'lagoon', 'template' => 'aurora', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#0891b2', 'secondary_color' => '#0e7490', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(180deg, #ecfeff 0%, #cffafe 100%)', 'card_bg' => '#e0f7fa', 'card_border' => '#a5f3fc', 'text_color' => '#164e63', 'logo_url' => '/images/logo-default.png', 'welcome_text' => "Choose a plan. It's fast. It's simple. Pay with Mobile Money.", 'contact_phone' => '+254711486334', 'footer_text' => 'Lagoon Ultra Fiber & Wi-Fi · Pure Speed', 'cta_label' => 'Get Online']],
            ['name' => 'Neon', 'slug' => 'neon', 'template' => 'aurora', 'layout' => 'dark', 'default' => false, 'config' => ['primary_color' => '#f43f5e', 'secondary_color' => '#e11d48', 'surface_color' => '#0f0f18', 'background_color' => '#06060a', 'card_bg' => '#0a0a12', 'card_border' => '#232338', 'text_color' => '#f8fafc', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Welcome to ALPHANET Cyber. Select a package to get started', 'contact_phone' => '+254711486334', 'footer_text' => 'Neon Cyber Network · 24/7 Always Online', 'cta_label' => 'Jack In']],
            ['name' => 'Sunrise', 'slug' => 'sunrise', 'template' => 'aurora', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#f97316', 'secondary_color' => '#ea580c', 'surface_color' => '#ffffff', 'background_color' => 'linear-gradient(180deg, #fff7ed 0%, #fed7aa 100%)', 'card_bg' => '#fffaf5', 'card_border' => '#ffedd5', 'text_color' => '#431407', 'logo_url' => '/images/logo-default.png', 'welcome_text' => 'Pick your plan. Pay with Mobile Money. Online in seconds.', 'contact_phone' => '+254711486334', 'footer_text' => 'Sunrise High-Speed Morning & Day Access', 'cta_label' => 'Start Browsing']],
            ['name' => 'Premium', 'slug' => 'premium', 'template' => 'aurora', 'layout' => 'modern', 'default' => false, 'config' => ['primary_color' => '#111827', 'secondary_color' => '#374151', 'logo_url' => '/images/logo-premium.png', 'welcome_text' => 'Premium access. Enjoy fast internet.', 'contact_phone' => '+254711486334', 'payment_url' => '/hotspot/payment.php', 'footer_text' => 'Premium service by AlphaConnect', 'cta_label' => 'Get Premium Access']],
            ['name' => 'Student', 'slug' => 'student', 'template' => 'badge', 'layout' => 'classic', 'default' => false, 'config' => ['primary_color' => '#10b981', 'secondary_color' => '#047857', 'logo_url' => '/images/logo-student.png', 'welcome_text' => 'Student hotspot access', 'contact_phone' => '+254711486334', 'payment_url' => '/hotspot/payment.php', 'footer_text' => 'Contact AlphaConnect support for help', 'cta_label' => 'Redeem Voucher']],
        ];

        foreach (DB::table('tenants')->select('id', 'phone')->orderBy('id')->get() as $tenant) {
            $hasDefault = DB::table('hotspot_themes')
                ->where('tenant_id', $tenant->id)
                ->where('is_default', true)
                ->exists();

            foreach ($themes as $definition) {
                $theme = DB::table('hotspot_themes')
                    ->where('tenant_id', $tenant->id)
                    ->where('slug', $definition['slug'])
                    ->first();

                if (! $theme) {
                    $themeId = DB::table('hotspot_themes')->insertGetId([
                        'tenant_id' => $tenant->id,
                        'name' => $definition['name'],
                        'slug' => $definition['slug'],
                        'template' => $definition['template'],
                        'layout' => $definition['layout'],
                        'status' => 'active',
                        'is_default' => $definition['default'] && ! $hasDefault,
                        'config' => json_encode($definition['config'], JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $theme = (object) ['id' => $themeId];
                    if ($definition['default'] && ! $hasDefault) {
                        $hasDefault = true;
                    }
                }

                foreach ($definition['config'] as $key => $value) {
                    if (! is_string($value)) {
                        continue;
                    }

                    DB::table('hotspot_theme_settings')->insertOrIgnore([
                        'theme_id' => $theme->id,
                        'setting_key' => $key,
                        'setting_value' => $key === 'contact_phone' ? ($tenant->phone ?: $value) : $value,
                        'setting_group' => in_array($key, ['primary_color', 'secondary_color', 'surface_color', 'background_color', 'card_bg', 'card_border', 'text_color'], true) ? 'colors' : 'branding',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $packageIds = DB::table('plans')
                    ->where('tenant_id', $tenant->id)
                    ->where('status', 'active')
                    ->where('is_hotspot_visible', true)
                    ->pluck('id');

                foreach ($packageIds as $packageId) {
                    DB::table('hotspot_theme_plan')->insertOrIgnore([
                        'hotspot_theme_id' => $theme->id,
                        'plan_id' => $packageId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Keep tenant theme records and admin customizations on rollback.
    }
};