<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\HotspotSite;
use App\Models\Plan;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RealPaymentTestController extends Controller
{
    public function index()
    {
        $sites = HotspotSite::where('status', 'active')->orderBy('name')->get();
        $plans = Plan::whereIn('tenant_id', $sites->pluck('tenant_id'))
            ->where('status', 'active')
            ->where(function ($query) {
                $query->where('is_hotspot_visible', true)->orWhereIn('access_type', ['hotspot', 'both']);
            })
            ->orderBy('price')
            ->get();

        return Inertia::render('Hotspot/RealPaymentTest', [
            'sites' => $sites->map(function (HotspotSite $site) use ($plans): array {
                $config = $site->resolvePortalConfig();
                $sitePlans = $plans->where('tenant_id', $site->tenant_id)->keyBy('id');

                $packages = collect($config['packages'] ?? [])->map(function ($pkg) use ($sitePlans) {
                    $plan = $sitePlans->get($pkg['id']);
                    return array_merge($pkg, [
                        'access_type' => $plan ? $plan->access_type : 'hotspot',
                        'speed_summary' => $plan ? $plan->speed_summary : null,
                    ]);
                })->all();

                $tvPackages = collect($config['tv_packages'] ?? [])->map(function ($pkg) use ($sitePlans) {
                    $plan = $sitePlans->get($pkg['id']);
                    return array_merge($pkg, [
                        'access_type' => 'tv',
                        'speed_summary' => $plan ? $plan->speed_summary : null,
                    ]);
                })->all();

                return [
                    'id' => $site->id,
                    'site_code' => $site->site_code,
                    'name' => $site->name,
                    'tenant_id' => $site->tenant_id,
                    'brand_name' => $config['branding']['brand_name'] ?? $site->brand_name ?? $site->name,
                    'contact_phone' => $config['branding']['contact_phone'] ?? $site->contact_phone,
                    'logo_url' => $config['branding']['logo_url'] ?? null,
                    'background_url' => $config['branding']['background_url'] ?? null,
                    'welcome_text' => $config['branding']['welcome_text'] ?? null,
                    'footer_text' => $config['branding']['footer_text'] ?? null,
                    'cta_label' => $config['branding']['cta_label'] ?? 'Connect now',
                    'theme' => $config['theme'],
                    'tokens' => $config['tokens'],
                    'packages' => $packages,
                    'tv_packages' => $tvPackages,
                ];
            })->values(),
        ]);
    }
}