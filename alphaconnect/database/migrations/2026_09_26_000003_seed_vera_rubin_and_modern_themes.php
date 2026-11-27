<?php

use App\Models\HotspotTheme;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tenants = Tenant::all();

        foreach ($tenants as $tenant) {
            // Unset previous default themes
            HotspotTheme::where('tenant_id', $tenant->id)->update(['is_default' => false]);

            // Ensure Vera Rubin theme exists and is set as default
            $veraTheme = HotspotTheme::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'slug' => 'vera-rubin',
                ],
                [
                    'name' => 'Vera Rubin',
                    'template' => 'aurora',
                    'layout' => 'modern',
                    'status' => 'active',
                    'is_default' => true,
                    'config' => [
                        'primary_color' => '#d97706', // Warm golden brand
                        'secondary_color' => '#b45309',
                        'surface_color' => '#ffffff',
                        'text_color' => '#0f172a',
                        'logo_url' => '/images/logo-default.png',
                        'welcome_text' => 'Good evening, Alphanet! Get connected in seconds',
                        'footer_text' => 'Powered by AlphaConnect · High-Speed Internet',
                        'cta_label' => 'Buy Now',
                        'contact_phone' => '+254711486334',
                    ],
                ]
            );

            // Update theme settings for Vera Rubin
            $settings = [
                'primary_color' => '#d97706',
                'secondary_color' => '#b45309',
                'surface_color' => '#ffffff',
                'text_color' => '#0f172a',
                'welcome_text' => 'Good evening, Alphanet! Get connected in seconds',
                'footer_text' => 'Powered by AlphaConnect · High-Speed Internet',
                'cta_label' => 'Buy Now',
                'contact_phone' => '+254711486334',
                'logo_url' => '/images/logo-default.png',
            ];

            foreach ($settings as $key => $val) {
                $veraTheme->settings()->updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $val, 'setting_group' => 'branding']
                );
            }
        }
    }

    public function down(): void
    {
        // Reversible if needed
    }
};
