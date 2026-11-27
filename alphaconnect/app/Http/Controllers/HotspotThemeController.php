<?php

namespace App\Http\Controllers;

use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Models\Package;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;

class HotspotThemeController extends Controller
{
    public function index()
    {
        $themes = HotspotTheme::with('tenant', 'packages')->latest()->paginate(20);
        $packages = Package::query()
            ->whereIn('access_type', ['hotspot', 'both'])
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        return Inertia::render('Hotspot/Themes', [
            'themes' => $themes,
            'packages' => $packages,
        ]);
    }

    public function update(Request $request, HotspotTheme $theme)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'required|string|max:100',
            'template' => 'nullable|string|max:50',
            'layout' => 'nullable|string|max:50',
            'status' => 'nullable|in:active,inactive',
            'welcome_text' => 'nullable|string|max:255',
            'footer_text' => 'nullable|string|max:255',
            'cta_label' => 'nullable|string|max:80',
            'primary_color' => 'nullable|string|max:40',
            'secondary_color' => 'nullable|string|max:40',
            'logo_url' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:40',
        ]);

        $theme->fill([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'template' => $validated['template'] ?? $theme->template ?? 'aurora',
            'layout' => $validated['layout'] ?? $theme->layout ?? 'classic',
            'status' => $validated['status'] ?? $theme->status ?? 'active',
        ]);

        $config = $theme->config ?? [];
        $config['welcome_text'] = $validated['welcome_text'] ?? ($config['welcome_text'] ?? null);
        $config['footer_text'] = $validated['footer_text'] ?? ($config['footer_text'] ?? null);
        $config['cta_label'] = $validated['cta_label'] ?? ($config['cta_label'] ?? null);
        $config['primary_color'] = $validated['primary_color'] ?? ($config['primary_color'] ?? '#0ea5e9');
        $config['secondary_color'] = $validated['secondary_color'] ?? ($config['secondary_color'] ?? '#1d4ed8');
        $config['logo_url'] = $validated['logo_url'] ?? ($config['logo_url'] ?? '/images/logo-default.png');
        $config['contact_phone'] = $validated['contact_phone'] ?? ($config['contact_phone'] ?? null);
        $theme->config = $config;
        $theme->save();

        $this->updateThemeSetting($theme, 'primary_color', $config['primary_color']);
        $this->updateThemeSetting($theme, 'secondary_color', $config['secondary_color']);
        $this->updateThemeSetting($theme, 'welcome_text', $config['welcome_text']);
        $this->updateThemeSetting($theme, 'footer_text', $config['footer_text']);
        $this->updateThemeSetting($theme, 'cta_label', $config['cta_label']);
        $this->updateThemeSetting($theme, 'logo_url', $config['logo_url']);
        $this->updateThemeSetting($theme, 'contact_phone', $config['contact_phone']);

        HotspotSite::query()->where('active_theme_id', $theme->id)->get()->each(function ($site) {
            HotspotPreviewController::syncSiteStaticFiles($site);
        });

        return redirect()->back()->with('success', 'Theme settings updated.');
    }

    public function syncPackages(Request $request, HotspotTheme $theme)
    {
        $selected = $request->input('packages', []);
        $theme->packages()->sync(array_map('intval', $selected));

        HotspotSite::query()->where('active_theme_id', $theme->id)->get()->each(function ($site) {
            HotspotPreviewController::syncSiteStaticFiles($site);
        });

        return redirect()->back()->with('success', 'Theme package assignments updated.');
    }

    public function uploadLogo(Request $request, HotspotTheme $theme)
    {
        $request->validate([
            'logo' => 'required|image|max:5120', // max 5MB
        ]);

        $file = $request->file('logo');
        $path = $file->store('hotspot/logos', 'public');
        $url = Storage::url($path);

        $config = $theme->config ?? [];
        $config['logo_url'] = $url;
        $theme->config = $config;
        $theme->save();

        $this->updateThemeSetting($theme, 'logo_url', $url);

        // regenerate static files for sites using this theme
        HotspotSite::query()->where('active_theme_id', $theme->id)->get()->each(function ($site) {
            HotspotPreviewController::syncSiteStaticFiles($site);
        });

        return response()->json(['ok' => true, 'logo_url' => $url]);
    }

    protected function updateThemeSetting(HotspotTheme $theme, string $key, mixed $value): void
    {
        if ($value === null) {
            $theme->settings()->where('setting_key', $key)->delete();
            return;
        }

        $theme->settings()->updateOrCreate(
            ['theme_id' => $theme->id, 'setting_key' => $key],
            ['setting_value' => (string) $value, 'setting_group' => 'branding']
        );
    }
}
