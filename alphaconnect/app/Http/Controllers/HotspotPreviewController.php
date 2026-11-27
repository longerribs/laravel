<?php

namespace App\Http\Controllers;

use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Models\Package;
use App\Services\Packages\PackageMetricService;
use App\Services\RouterOs\HotspotBundleGenerator;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HotspotPreviewController extends Controller
{
    public function index(Request $request)
    {
        $tenantId = auth()->user()?->tenant_id;

        // Fetch hotspot-capable packages with auto-metrics/tags
        $packagesQuery = Package::query()
            ->where('is_public', true)
            ->where('status', 'active')
            ->whereIn('access_type', ['hotspot', 'both', 'tv'])
            ->where('is_hotspot_visible', true)
            ->with('hotspotThemes');

        if ($tenantId) {
            $packagesQuery->where('tenant_id', $tenantId);
        }

        $packages = $packagesQuery->orderBy('price', 'asc')->get()->map(function ($pkg) {
            $metricService = app(PackageMetricService::class);
            $metrics = $metricService->getMetricsForPackage($pkg);
            $pkg->auto_tag = $metrics['tag'] ?? null;
            $pkg->sales_this_month = $metrics['sales_this_month'] ?? 0;
            return $pkg;
        });

        // All themes
        $themesQuery = HotspotTheme::query()->where('status', 'active');
        if ($tenantId) {
            $themesQuery->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
            });
        }
        $themes = $themesQuery->orderByRaw('is_default DESC, name ASC')->get();

        // All sites
        $sitesQuery = HotspotSite::with(['tenant', 'activeTheme']);
        if ($tenantId) {
            $sitesQuery->where('tenant_id', $tenantId);
        }
        $sites = $sitesQuery->get();

        $defaultTheme = $themes->firstWhere('is_default', true) 
            ?? $themes->firstWhere('slug', 'vera-rubin') 
            ?? $themes->first();

        $selectedSiteId = $request->query('site_id', $sites->first()?->id);
        $selectedSite = $sites->firstWhere('id', (int) $selectedSiteId) ?? $sites->first();

        return Inertia::render('Hotspot/Preview', [
            'packages' => $packages,
            'themes' => $themes,
            'sites' => $sites,
            'defaultTheme' => $defaultTheme,
            'selectedSite' => $selectedSite,
        ]);
    }

    /**
     * Return the raw preview HTML (no app chrome) for embedding in iframes/sidepanels.
     */
    public function embed(Request $request)
    {
        $tenantId = auth()->user()?->tenant_id;

        $packages = Package::query()
            ->where('is_public', true)
            ->where('status', 'active')
            ->whereIn('access_type', ['hotspot', 'both', 'tv'])
            ->where('is_hotspot_visible', true)
            ->orderBy('price', 'asc')
            ->get();

        $themesQuery = HotspotTheme::query()->where('status', 'active');
        if ($tenantId) {
            $themesQuery->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
            });
        }
        $themes = $themesQuery->orderByRaw('is_default DESC, name ASC')->get();

        $sites = HotspotSite::with(['tenant', 'activeTheme'])->get();
        $selectedSiteId = $request->query('site_id', $sites->first()?->id);
        $selectedSite = $sites->firstWhere('id', (int) $selectedSiteId) ?? $sites->first();

        return view('hotspot.preview', compact('packages', 'themes', 'sites', 'selectedSite'));
    }

    public function themePreview(Request $request, $id)
    {
        $theme = HotspotTheme::findOrFail($id);
        $siteId = $request->query('site_id');
        $site = $siteId ? HotspotSite::find($siteId) : HotspotSite::first();

        $config = $this->buildThemeConfig($theme, $site);

        return response()->view('hotspot.portal.dynamic', [
            'config' => $config,
            'site' => $site,
            'query' => $request->query(),
        ]);
    }

    public function renderTemplate(Request $request, $id, $template = 'aurora')
    {
        $theme = is_numeric($id) ? HotspotTheme::find($id) : HotspotTheme::where('slug', $id)->first();
        if (!$theme) {
            $theme = HotspotTheme::where('template', $template)->first() ?? HotspotTheme::firstOrFail();
        }

        $siteId = $request->query('site_id');
        $site = $siteId ? HotspotSite::find($siteId) : HotspotSite::first();

        $config = $this->buildThemeConfig($theme, $site);

        return response()->view('hotspot.portal.dynamic', [
            'config' => $config,
            'site' => $site,
            'query' => $request->query(),
        ]);
    }

    protected function buildThemeConfig(HotspotTheme $theme, ?HotspotSite $site): array
    {
        $cfg = $theme->config ?? [];
        $resolvedTheme = $theme->resolved_config;

        $primaryColor = $resolvedTheme['primary_color'] ?? $cfg['primary_color'] ?? '#d97706';
        $secondaryColor = $resolvedTheme['secondary_color'] ?? $cfg['secondary_color'] ?? '#b45309';
        $surfaceColor = $resolvedTheme['surface_color'] ?? $cfg['surface_color'] ?? '#ffffff';
        $textColor = $resolvedTheme['text_color'] ?? $cfg['text_color'] ?? '#0f172a';
        $backgroundColor = $resolvedTheme['background_color'] ?? $cfg['background_color'] ?? null;
        $cardBg = $resolvedTheme['card_bg'] ?? $cfg['card_bg'] ?? ($surfaceColor === '#ffffff' ? '#f8fafc' : $surfaceColor);
        $cardBorder = $resolvedTheme['card_border'] ?? $cfg['card_border'] ?? ($surfaceColor === '#ffffff' ? '#e2e8f0' : '#27272a');
        
        $welcomeText = $resolvedTheme['welcome_text'] ?? $cfg['welcome_text'] ?? 'Good evening, Alphanet! Get connected in seconds';
        $footerText = $resolvedTheme['footer_text'] ?? $cfg['footer_text'] ?? 'Powered by AlphaConnect · High-Speed Internet';
        $ctaLabel = $resolvedTheme['cta_label'] ?? $cfg['cta_label'] ?? 'Buy Now';
        $contactPhone = $resolvedTheme['contact_phone'] ?? $cfg['contact_phone'] ?? ($site?->contact_phone ?? $site?->tenant?->phone ?? '+254711486334');
        $logoUrl = $resolvedTheme['logo_url'] ?? $cfg['logo_url'] ?? ($site?->logo_url ?? '/images/logo-default.png');
        $brandName = $site?->brand_name ?? $site?->name ?? 'ALPHANET';

        // Fetch active packages
        $packagesQuery = Package::query()
            ->where('is_public', true)
            ->where('status', 'active')
            ->where('is_hotspot_visible', true)
            ->whereIn('access_type', ['hotspot', 'both', 'tv']);

        if ($site && $site->tenant_id) {
            $packagesQuery->where('tenant_id', $site->tenant_id);
        }

        $allPackages = $packagesQuery->orderBy('price', 'asc')->get();

        $metricService = app(PackageMetricService::class);
        $mappedPackages = $allPackages->map(function ($pkg) use ($metricService) {
            $metrics = $metricService->getMetricsForPackage($pkg);
            return [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'price' => (float) $pkg->price,
                'formatted_price' => 'KES ' . number_format($pkg->price, 0),
                'duration_hours' => (int) ($pkg->duration_hours ?? 0),
                'duration_formatted' => $pkg->formatted_duration ?? ($pkg->duration_hours ? $pkg->duration_hours . ' Hours' : 'Access'),
                'duration_label' => $pkg->duration_label ?? $pkg->formatted_duration ?? ($pkg->duration_hours ? $pkg->duration_hours . ' Hours' : 'Access'),
                'speed_download_mbps' => (int) ($pkg->speed_download_mbps ?? ($pkg->download_limit_kbps ? round($pkg->download_limit_kbps / 1024) : 5)),
                'speed_formatted' => $pkg->formatted_speed ?? ($pkg->download_limit_kbps ? round($pkg->download_limit_kbps / 1024) . ' Mbps' : 'Standard Speed'),
                'data_limit_mb' => $pkg->data_limit_mb ? (int) $pkg->data_limit_mb : null,
                'fup_formatted' => $pkg->data_limit_mb ? ($pkg->data_limit_mb >= 1024 ? round($pkg->data_limit_mb / 1024, 1) . ' GB' : $pkg->data_limit_mb . ' MB') : 'Unlimited',
                'billing_cycle' => $pkg->billing_cycle ?? 'custom',
                'shared_users' => (int) ($pkg->shared_users ?? 1),
                'shared_users_label' => ($pkg->shared_users ?? 1) > 1 ? ($pkg->shared_users . ' Devices') : '1 Device',
                'access_type' => $pkg->access_type ?? 'hotspot',
                'is_tv' => ($pkg->access_type === 'tv'),
                'auto_tag' => $metrics['tag'] ?? null,
                'badge' => $metrics['tag'] ?? null,
                'sales_this_month' => $metrics['sales_this_month'] ?? 0,
            ];
        });

        $hotspotPackages = $mappedPackages->where('access_type', '!==', 'tv')->values()->all();
        $tvPackages = $mappedPackages->where('access_type', '===', 'tv')->values()->all();

        return [
            'site' => [
                'id' => $site?->id ?? 1,
                'site_code' => $site?->site_code ?? 'DEMO_SITE',
                'brand_name' => $brandName,
                'logo_url' => $logoUrl,
                'contact_phone' => $contactPhone,
            ],
            'theme' => [
                'id' => $theme->id,
                'name' => $theme->name,
                'slug' => $theme->slug,
                'template' => $theme->template,
                'layout' => $theme->layout,
            ],
            'tokens' => [
                'primary_color' => $primaryColor,
                'secondary_color' => $secondaryColor,
                'surface_color' => $surfaceColor,
                'text_color' => $textColor,
                'background_color' => $backgroundColor,
                'card_bg' => $cardBg,
                'card_border' => $cardBorder,
                'radius' => '20px',
            ],
            'branding' => [
                'brand_name' => $brandName,
                'logo_url' => $logoUrl,
                'welcome_text' => $welcomeText,
                'footer_text' => $footerText,
                'cta_label' => $ctaLabel,
                'contact_phone' => $contactPhone,
            ],
            'features' => [
                'has_quick_connect' => true,
                'has_tv_plans' => count($tvPackages) > 0,
            ],
            'packages' => $hotspotPackages,
            'hotspot_packages' => $hotspotPackages,
            'tv_packages' => $tvPackages,
            'all_packages' => $mappedPackages->values()->all(),
        ];
    }

    public function purchase(Request $request, $plan)
    {
        $package = \App\Models\Plan::findOrFail($plan);

        return redirect()->back()->with(
            'success',
            'Package "' . $package->name . '" selected. Complete payment to activate internet access.'
        );
    }

    public static function syncSiteStaticFiles(HotspotSite $site): void
    {
        try {
            app(HotspotBundleGenerator::class)->generate($site);
        } catch (\Throwable $e) {
            \Log::error('Failed to write hotspot files for site ' . $site->id . ': ' . $e->getMessage());
        }
    }

    public function applyThemeToSite(Request $request)
    {
        $request->validate([
            'site_id' => 'required|integer',
            'theme_id' => 'required|integer',
        ]);

        $site = HotspotSite::findOrFail($request->input('site_id'));
        $theme = HotspotTheme::findOrFail($request->input('theme_id'));

        $site->active_theme_id = $theme->id;
        $site->save();

        self::syncSiteStaticFiles($site);

        return response()->json([
            'ok' => true,
            'site_id' => $site->id,
            'active_theme_id' => $site->active_theme_id,
            'theme_name' => $theme->name,
            'message' => "Theme '{$theme->name}' applied to site '{$site->name}' ({$site->site_code})",
        ]);
    }

    public function previewServlet(Request $request, string $name)
    {
        $allowed = ['status', 'alogin', 'logout', 'redirect', 'rlogin', 'error', 'radvert'];
        if (! in_array($name, $allowed, true)) {
            abort(404);
        }

        $portalUrl = rtrim(config('app.url'), '/') . '/portal/login';
        $siteCode = 'MOLO_CAMPUS_01';

        $content = view("hotspot.routeros.{$name}", [
            'portalUrl' => $portalUrl,
            'siteCode' => $siteCode,
        ])->render();

        if ($request->query('raw') !== '1') {
            $sampleReplacements = [
                '$(username)'               => 'HST-982401 (M-Pesa)',
                '$(ip)'                     => '172.19.2.145',
                '$(mac)'                    => '4C:EB:D6:78:2A:1B',
                '$(uptime)'                 => '1h 24m 12s',
                '$(session-time-left)'      => '4h 35m 48s',
                '$(bytes-in-nice)'          => '84.6 MB',
                '$(bytes-out-nice)'         => '412.8 MB',
                '$(remain-bytes-total-nice)' => '1.5 GB',
                '$(link-logout)'            => '#demo-logout',
                '$(link-status)'            => route('hotspot.preview.servlet', ['name' => 'status']),
                '$(link-login)'             => route('hotspot.portal.login'),
                '$(link-login-only)'        => '#demo-router-login',
                '$(link-orig)'              => 'https://www.google.com',
                '$(error)'                  => 'invalid-credentials (demo)',
                '$(hotspot)'                => 'hotspot1',
                '$(chap-id)'                => '',
                '$(chap-challenge)'         => '',
            ];
            $content = str_replace(array_keys($sampleReplacements), array_values($sampleReplacements), $content);
        }

        return response($content, 200)->header('Content-Type', 'text/html');
    }
}

