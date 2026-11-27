<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\HotspotSite;
use Illuminate\Http\Request;

class PortalController extends Controller
{
    /**
     * Resolve site from request query parameter or explicit default.
     * Supports site_code, hotspot_server_name (sent via $(hotspot)), and site_id.
     */
    public function resolveSite(Request $request): HotspotSite
    {
        $siteIdentifier = $request->query('site_code')
            ?? $request->query('site')
            ?? $request->query('site_id')
            ?? $request->input('site_code')
            ?? $request->input('site_id');

        if ($siteIdentifier) {
            // 1. Try resolving by AlphaConnect unique site_code (e.g. "MOLO01")
            $site = HotspotSite::where('site_code', $siteIdentifier)->where('status', 'active')->first();

            // 2. Try resolving by RouterOS $(hotspot) server name (e.g. "hotspot1" or "Molo-Hotspot")
            if (! $site) {
                $site = HotspotSite::where('hotspot_server_name', $siteIdentifier)->where('status', 'active')->first();
            }

            // 3. Try resolving by numeric database primary key ID
            if (! $site && is_numeric($siteIdentifier)) {
                $site = HotspotSite::where('id', $siteIdentifier)->where('status', 'active')->first();
            }

            if ($site) {
                return $site;
            }

            abort(404, 'Requested hotspot site was not found or is inactive.');
        }

        // If no site parameter provided at all, load first active site as default entry
        $defaultSite = HotspotSite::where('status', 'active')->first();
        if ($defaultSite) {
            return $defaultSite;
        }

        abort(404, 'No active hotspot site found.');
    }

    /**
     * Render dynamic captive portal landing page.
     * Extracts and normalizes all RouterOS HotSpot variables into the session.
     */
    public function login(Request $request)
    {
        $site = $this->resolveSite($request);

        // Standardize all RouterOS variable variations into a clean session context
        $request->session()->put('hotspot_context', [
            'site_id' => $site->id,
            'site_code' => $site->site_code,
            'tenant_id' => $site->tenant_id,
            'mac' => $request->query('mac', $request->query('mac_address')),
            'ip' => $request->query('ip', $request->ip()),
            'dst' => $request->query('dst', $request->query('link-orig')),
            'link_login_only' => $request->query('link_login_only', $request->query('link-login-only', $request->query('login_link'))),
            'chap_id' => $request->query('chap_id', $request->query('chap-id')),
            'chap_challenge' => $request->query('chap_challenge', $request->query('chap-challenge')),
        ]);

        $config = $site->resolvePortalConfig();

        // Detect if client was redirected due to an expired session
        $previousSession = null;
        $sessionAccessId = $request->session()->get('hotspot_access_id');
        $errorMessage = strtolower((string) $request->query('error', ''));
        $isExpirySignal = str_contains($errorMessage, 'uptime limit')
            || str_contains($errorMessage, 'session timeout')
            || str_contains($errorMessage, 'traffic limit')
            || str_contains($errorMessage, 'transfer limit')
            || str_contains($errorMessage, 'expired');

        if ($sessionAccessId) {
            $access = \App\Models\HotspotAccess::with('plan')->find($sessionAccessId);
            if ($access) {
                $isExpired = $access->status === 'expired'
                    || ($access->expires_at && $access->expires_at->isPast())
                    || $isExpirySignal;

                if ($isExpired) {
                    $packageName = $access->plan?->name ?? 'Standard Hotspot Plan';
                    $dataUsed = '100% of allocation';
                    if ($access->data_limit_mb) {
                        $dataUsed = $access->data_limit_mb >= 1024
                            ? round($access->data_limit_mb / 1024, 1) . ' GB'
                            : $access->data_limit_mb . ' MB';
                    }

                    $previousSession = [
                        'is_expired' => true,
                        'package_name' => $packageName,
                        'data_used' => $dataUsed,
                    ];
                }
            }
        } elseif ($isExpirySignal) {
            $previousSession = [
                'is_expired' => true,
                'package_name' => 'Previous Package',
                'data_used' => 'Full session used',
            ];
        }

        return view('hotspot.portal.dynamic', [
            'config' => $config,
            'site' => $site,
            'query' => $request->query(),
            'context' => $request->session()->get('hotspot_context', []),
            'previousSession' => $previousSession,
        ]);
    }
}
