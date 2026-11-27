<?php

namespace App\Http\Controllers;

use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Models\HotspotThemeSetting;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\RouterOs\HotspotBundleGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use Illuminate\Support\Facades\Log;

class HotspotSiteController extends Controller
{
    /**
     * Resolve the active tenant ID safely.
     */
    protected function resolveTenantId(Request $request): int
    {
        $user = $request->user();
        if (!empty($user?->tenant_id)) {
            return (int) $user->tenant_id;
        }

        $tenantUser = TenantUser::where('user_id', $user?->id)
            ->where('status', 'active')
            ->first();

        if ($tenantUser) {
            return (int) $tenantUser->tenant_id;
        }

        $firstTenant = Tenant::first();
        if ($firstTenant) {
            return (int) $firstTenant->id;
        }

        $defaultTenant = Tenant::create([
            'name' => 'AlphaConnect ISP',
            'slug' => 'alphaconnect-isp',
            'status' => 'active',
        ]);
        return (int) $defaultTenant->id;
    }

    /**
     * Display a listing of Hotspot sites.
     */
    public function index(Request $request): Response
    {
        $tenantId = $this->resolveTenantId($request);

        $sites = HotspotSite::with(['theme', 'router', 'tenant'])
            ->orderBy('id', 'desc')
            ->paginate(20);

        $themes = HotspotTheme::query()
            ->orderBy('name')
            ->get();

        $routers = Router::query()
            ->orderBy('name')
            ->get(['id', 'name', 'management_ip', 'status']);

        return Inertia::render('Hotspot/Sites', [
            'sites' => $sites,
            'themes' => $themes,
            'routers' => $routers,
        ]);
    }

    /**
     * Store a newly created Hotspot site.
     */
    public function store(Request $request): RedirectResponse
    {
        $tenantId = $this->resolveTenantId($request);

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'site_code' => 'required|string|max:60|unique:hotspot_sites,site_code',
            'router_id' => 'nullable|exists:routers,id',
            'active_theme_id' => 'nullable|exists:hotspot_themes,id',
            'hotspot_server_name' => 'nullable|string|max:100',
            'public_portal_url' => 'nullable|string|max:255',
            'status' => 'required|in:active,inactive',
            'brand_name' => 'nullable|string|max:150',
            'contact_phone' => 'nullable|string|max:50',
            'portal_mode' => 'nullable|in:live,static,preview',
            'custom_css' => 'nullable|string',
        ]);

        $site = HotspotSite::create(array_merge($validated, [
            'tenant_id' => $tenantId,
            'portal_mode' => $validated['portal_mode'] ?? 'live',
        ]));

        HotspotPreviewController::syncSiteStaticFiles($site);

        return redirect()->back()->with('success', 'HotSpot site created successfully.');
    }

    /**
     * Update the specified Hotspot site.
     */
    public function update(Request $request, HotspotSite $site): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'site_code' => 'required|string|max:60|unique:hotspot_sites,site_code,' . $site->id,
            'router_id' => 'nullable|exists:routers,id',
            'active_theme_id' => 'nullable|exists:hotspot_themes,id',
            'hotspot_server_name' => 'nullable|string|max:100',
            'public_portal_url' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,inactive',
            'brand_name' => 'nullable|string|max:150',
            'contact_phone' => 'nullable|string|max:50',
            'portal_mode' => 'nullable|in:live,static,preview',
            'custom_css' => 'nullable|string',
            'primary_color' => 'nullable|string|max:40',
            'secondary_color' => 'nullable|string|max:40',
            'logo_url' => 'nullable|string|max:255',
            'welcome_text' => 'nullable|string|max:255',
            'footer_text' => 'nullable|string|max:255',
            'cta_label' => 'nullable|string|max:80',
        ]);

        $site->fill([
            'name' => $validated['name'],
            'site_code' => $validated['site_code'],
            'router_id' => $validated['router_id'] ?? null,
            'active_theme_id' => $validated['active_theme_id'] ?? null,
            'hotspot_server_name' => $validated['hotspot_server_name'] ?? null,
            'public_portal_url' => $validated['public_portal_url'] ?? null,
            'status' => $validated['status'] ?? 'active',
            'brand_name' => $validated['brand_name'] ?? $site->brand_name,
            'contact_phone' => $validated['contact_phone'] ?? $site->contact_phone,
            'portal_mode' => $validated['portal_mode'] ?? ($site->portal_mode ?? 'live'),
            'custom_css' => $validated['custom_css'] ?? $site->custom_css,
        ]);
        $site->save();

        $configOverrides = is_array($site->config_overrides) ? $site->config_overrides : [];

        $themeOverrideKeys = [
            'primary_color',
            'secondary_color',
            'logo_url',
            'welcome_text',
            'footer_text',
            'cta_label',
            'brand_name',
            'contact_phone',
            'custom_css',
            'portal_mode',
        ];

        foreach ($themeOverrideKeys as $key) {
            if (array_key_exists($key, $validated)) {
                $configOverrides[$key] = $validated[$key];
            }
        }

        $site->config_overrides = $configOverrides;
        $site->save();

        if (! empty($validated['active_theme_id'])) {
            $theme = HotspotTheme::find($validated['active_theme_id']);
            if ($theme) {
                $themeConfig = is_array($theme->config) ? $theme->config : [];
                foreach (['primary_color','secondary_color','logo_url','welcome_text','footer_text','cta_label','contact_phone'] as $field) {
                    if (array_key_exists($field, $validated) && $validated[$field] !== null) {
                        $themeConfig[$field] = $validated[$field];
                    }
                }
                $theme->config = $themeConfig;
                $theme->save();

                foreach (['primary_color','secondary_color','logo_url','welcome_text','footer_text','cta_label','contact_phone'] as $field) {
                    if (array_key_exists($field, $validated) && $validated[$field] !== null) {
                        $this->syncThemeSetting($theme, $field, $validated[$field]);
                    }
                }
            }
        }

        HotspotPreviewController::syncSiteStaticFiles($site);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'site' => $site->fresh(['theme', 'router', 'tenant']),
            ]);
        }

        return redirect()->back()->with('success', 'Site configuration updated.');
    }

    /**
     * Remove the specified Hotspot site.
     */
    public function destroy(Request $request, HotspotSite $site): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $site->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->back()->with('success', 'Hotspot site deleted.');
    }

    /**
     * Generate and download the static RouterOS servlet bundle as a ZIP archive.
     */
    public function downloadBundle(HotspotSite $site, HotspotBundleGenerator $bundleGenerator): BinaryFileResponse|RedirectResponse
    {
        try {
            $bundleDir = $bundleGenerator->generate($site);

            $zipFileName = 'hotspot-bundle-' . ($site->site_code ?: $site->id) . '.zip';
            $zipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hotspot_zip_' . uniqid() . '.zip';

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return redirect()->back()->with('error', 'Unable to create zip file.');
            }

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($bundleDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $name => $file) {
                if (! $file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($bundleDir) + 1);
                    $zip->addFile($filePath, $relativePath);
                }
            }
            $zip->close();

            return response()->download($zipPath, $zipFileName)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            Log::error("HotspotSiteController: bundle download failed for site [{$site->id}]: " . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to generate bundle: ' . $e->getMessage());
        }
    }

    protected function syncThemeSetting(HotspotTheme $theme, string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            $theme->settings()->where('setting_key', $key)->delete();
            return;
        }

        $theme->settings()->updateOrCreate(
            ['theme_id' => $theme->id, 'setting_key' => $key],
            ['setting_value' => (string) $value, 'setting_group' => 'branding']
        );
    }
}
