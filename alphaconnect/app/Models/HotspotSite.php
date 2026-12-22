<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotSite extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'portal_id',
        'router_id',
        'site_code',
        'name',
        'brand_name',
        'contact_phone',
        'custom_css',
        'portal_mode',
        'config_overrides',
        'nas_identifier',
        'hotspot_server_name',
        'public_portal_url',
        'active_theme_id',
        'status',
    ];

    protected $casts = [
        'config_overrides' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(HotspotTheme::class, 'active_theme_id');
    }

    public function activeTheme(): BelongsTo
    {
        return $this->belongsTo(HotspotTheme::class, 'active_theme_id');
    }

    public function router(): BelongsTo

    {
        return $this->belongsTo(Router::class);
    }

    public function resolvePortalConfig(): array
    {
        $theme = $this->theme()->with('settings')->first();

        if (! $theme) {
            $theme = HotspotTheme::query()->where('is_default', true)->first();
        }

        $baseConfig = $theme?->resolved_config ?? [];
        $siteOverrides = $this->config_overrides ?? [];
        $portalConfig = array_replace_recursive($baseConfig, $siteOverrides);

        $themeTokens = $theme?->settings()->get()->mapWithKeys(function ($setting) {
            return [$setting->setting_key => $setting->setting_value];
        })->all() ?? [];

        $resolved = [
            'site' => [
                'id' => $this->id,
                'site_code' => $this->site_code,
                'name' => $this->name,
                'brand_name' => $this->brand_name ?? ($portalConfig['brand_name'] ?? null),
                'contact_phone' => $this->contact_phone ?? ($portalConfig['contact_phone'] ?? null),
                'portal_mode' => $this->portal_mode ?? 'live',
            ],
            'theme' => [
                'id' => $theme?->id,
                'name' => $theme?->name,
                'slug' => $theme?->slug,
                'template' => $theme?->template ?? 'classic',
                'layout' => $theme?->layout ?? 'classic',
                'status' => $theme?->status ?? 'active',
            ],
            'tokens' => array_replace_recursive($themeTokens, [
                'primary_color' => $portalConfig['primary_color'] ?? $themeTokens['primary_color'] ?? '#0ea5e9',
                'secondary_color' => $portalConfig['secondary_color'] ?? $themeTokens['secondary_color'] ?? '#1d4ed8',
                'surface_color' => $portalConfig['surface_color'] ?? $themeTokens['surface_color'] ?? '#f8fafc',
                'text_color' => $portalConfig['text_color'] ?? $themeTokens['text_color'] ?? '#111827',
                'radius' => $portalConfig['radius'] ?? $themeTokens['radius'] ?? '18px',
                'font_family' => $portalConfig['font_family'] ?? $themeTokens['font_family'] ?? 'Inter, sans-serif',
            ]),
            'branding' => [
                'brand_name' => $this->brand_name ?? ($portalConfig['brand_name'] ?? $theme?->name ?? 'Alphanet'),
                'logo_url' => $portalConfig['logo_url'] ?? $theme?->config['logo_url'] ?? '/images/logo-default.png',
                'background_url' => $portalConfig['background_url'] ?? $theme?->config['background_url'] ?? null,
                'welcome_text' => $portalConfig['welcome_text'] ?? $theme?->config['welcome_text'] ?? 'Welcome to our network',
                'footer_text' => $portalConfig['footer_text'] ?? $theme?->config['footer_text'] ?? 'Powered by AlphaConnect',
                'cta_label' => $portalConfig['cta_label'] ?? $theme?->config['cta_label'] ?? 'Connect now',
                'contact_phone' => $this->contact_phone ?? ($portalConfig['contact_phone'] ?? $theme?->config['contact_phone'] ?? null),
            ],
            'packages' => [],
            'flags' => [
                'show_packages' => (bool) ($portalConfig['show_packages'] ?? true),
                'show_terms' => (bool) ($portalConfig['show_terms'] ?? true),
                'allow_guest_login' => (bool) ($portalConfig['allow_guest_login'] ?? false),
            ],
            'legal' => [
                'terms_text' => $portalConfig['terms_text'] ?? 'Terms and conditions apply.',
                'support_text' => $portalConfig['support_text'] ?? 'Contact support for assistance.',
            ],
            'tv_packages' => [],
            'meta' => [
                'config_version' => '1.0',
                'updated_at' => now()->toISOString(),
            ],
        ];

        // 1. Hotspot Packages for regular browsing
        $packagesQuery = null;
        if ($theme) {
            $themePackages = $theme->packages()
                ->where('status', 'active')
                ->where('is_hotspot_visible', true)
                ->whereIn('access_type', ['hotspot', 'both'])
                ->when(! config('hotspot.cumulative_packages_enabled', false), function ($query) {
                    $query->where(function ($policyQuery) {
                        $policyQuery->whereNull('time_policy')
                            ->orWhere('time_policy', '!=', 'cumulative');
                    });
                })
                ->limit(12)
                ->get();

            if ($themePackages->isNotEmpty()) {
                $packagesQuery = $themePackages;
            }
        }

        if (!$packagesQuery || $packagesQuery->isEmpty()) {
            $packagesQuery = Package::query()
                ->where('tenant_id', $this->tenant_id)
                ->where('status', 'active')
                ->where('is_hotspot_visible', true)
                ->whereIn('access_type', ['hotspot', 'both'])
                ->when(! config('hotspot.cumulative_packages_enabled', false), function ($query) {
                    $query->where(function ($policyQuery) {
                        $policyQuery->whereNull('time_policy')
                            ->orWhere('time_policy', '!=', 'cumulative');
                    });
                })
                ->orderBy('price', 'asc')
                ->limit(12)
                ->get();
        }

        $metricService = app(\App\Services\Packages\PackageMetricService::class);
        $enriched = $metricService->enrichPackages($packagesQuery, $this->tenant_id);

        $resolved['packages'] = $enriched->map(function ($plan) {
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'currency' => 'KES',
                'duration_hours' => (int) ($plan->duration_hours ?? 0),
                'time_policy' => $plan->time_policy ?? 'fixed',
                'cumulative_quota_seconds' => $plan->cumulative_quota_seconds ? (int) $plan->cumulative_quota_seconds : null,
                'validity_seconds' => $plan->validity_seconds ? (int) $plan->validity_seconds : null,
                'duration_label' => $plan->duration_label,
                'data_limit_mb' => $plan->data_limit_mb ? (int) $plan->data_limit_mb : null,
                'billing_cycle' => $plan->billing_cycle ?? 'custom',
                'speed_download_mbps' => (int) ($plan->speed_download_mbps ?? 5),
                'speed_upload_mbps' => (int) ($plan->speed_upload_mbps ?? 2),
                'shared_users' => (int) ($plan->shared_users ?: 1),
                'shared_users_label' => $plan->shared_users_label ?? '1 Device',
                'auto_tag' => $plan->auto_tag ?? null,
            ];
        })->all();

        // 2. TV Packages (rendered when Smart TV card is clicked)
        $tvPlans = Package::query()
            ->where('tenant_id', $this->tenant_id)
            ->where('status', 'active')
            ->where('is_hotspot_visible', true)
            ->where('access_type', 'tv')
            ->when(! config('hotspot.cumulative_packages_enabled', false), function ($query) {
                $query->where(function ($policyQuery) {
                    $policyQuery->whereNull('time_policy')
                        ->orWhere('time_policy', '!=', 'cumulative');
                });
            })
            ->orderBy('price', 'asc')
            ->get();

        $enrichedTv = $metricService->enrichPackages($tvPlans, $this->tenant_id);

        $resolved['tv_packages'] = $enrichedTv->map(function ($plan) {
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'currency' => 'KES',
                'duration_hours' => (int) ($plan->duration_hours ?? 0),
                'time_policy' => $plan->time_policy ?? 'fixed',
                'cumulative_quota_seconds' => $plan->cumulative_quota_seconds ? (int) $plan->cumulative_quota_seconds : null,
                'validity_seconds' => $plan->validity_seconds ? (int) $plan->validity_seconds : null,
                'duration_label' => $plan->duration_label,
                'data_limit_mb' => $plan->data_limit_mb ? (int) $plan->data_limit_mb : null,
                'billing_cycle' => $plan->billing_cycle ?? 'custom',
                'speed_download_mbps' => (int) ($plan->speed_download_mbps ?? 10),
                'speed_upload_mbps' => (int) ($plan->speed_upload_mbps ?? 5),
                'shared_users' => (int) ($plan->shared_users ?: 1),
                'shared_users_label' => $plan->shared_users_label ?? '1 Device',
                'auto_tag' => $plan->auto_tag ?? null,
            ];
        })->all();

        return $resolved;
    }
}
