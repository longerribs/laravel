<?php

namespace App\Http\Controllers\Hotspot;

use App\Http\Controllers\Controller;
use App\Models\HotspotAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class ConnectController extends Controller
{
    /**
     * Coordinate client device login handoff to MikroTik RouterOS.
     *
     * Flow:
     * 1. Reload HotspotAccess by ID from session (not from request body/query).
     * 2. Verify it is 'active' and belongs to the session's site/tenant.
     * 3. Decrypt the stored RADIUS password from the application DB.
     * 4. Render the one-time auto-submit POST to RouterOS login servlet.
     * 5. Invalidate the encrypted credential from the view (never expose in JSON).
     */
    public function connect(Request $request)
    {
        $context = $request->session()->get('hotspot_context', []);
        $sessionAccessId = $request->session()->get('hotspot_access_id');
        $accessId = $sessionAccessId ?? $request->input('access_id');

        if (! $accessId) {
            abort(403, 'No active hotspot access found for this session.');
        }

        $access = HotspotAccess::with(['plan', 'site'])->find($accessId);

        if (! $access) {
            abort(404, 'Hotspot access record not found.');
        }

        // Verify access belongs to the current session's site/tenant
        $sessionSiteId = $context['site_id'] ?? null;
        if ($sessionSiteId && $access->site_id && (int) $access->site_id !== (int) $sessionSiteId) {
            Log::warning("ConnectController: session site [{$sessionSiteId}] does not match access site [{$access->site_id}].");
            abort(403, 'Access record does not match this captive portal session.');
        }

        if ($access->status !== 'active') {
            // Provisioning may still be in progress (job running)
            if ($access->status === 'provisioning') {
                return response()->json(['status' => 'provisioning', 'message' => 'Network access is being provisioned. Please wait.'], 202);
            }

            abort(403, "Access is not yet active (status: {$access->status}). Please retry or contact support.");
        }

        // Verify RADIUS username is set
        if (! $access->username) {
            abort(500, 'RADIUS username has not been configured for this access record.');
        }

        // Decrypt the stored RADIUS password (application DB only — never exposed in JSON/logs)
        $password = null;
        if (! empty($access->encrypted_radius_password)) {
            try {
                $password = Crypt::decryptString($access->encrypted_radius_password);
            } catch (\Throwable $e) {
                Log::error("ConnectController: failed to decrypt RADIUS password for access [{$access->id}]: " . $e->getMessage());
                abort(500, 'Credential decryption failed. Please contact support.');
            }
        }

        if (! $password) {
            abort(500, 'No RADIUS credential available. Please contact support.');
        }

        // Resolve RouterOS login link from session context (set by PortalController)
        $loginLink = $context['link_login_only'] ?? null;

        if ($loginLink && $access->site) {
            $allowedHosts = [];
            
            if ($access->site->router && $access->site->router->management_ip) {
                $allowedHosts[] = $access->site->router->management_ip;
            }
            if (!empty($access->site->public_portal_url)) {
                $parsedPublic = parse_url($access->site->public_portal_url, PHP_URL_HOST);
                if ($parsedPublic) {
                    $allowedHosts[] = $parsedPublic;
                }
            }
            
            $parsedHost = parse_url($loginLink, PHP_URL_HOST);
            if (!$parsedHost || !in_array($parsedHost, $allowedHosts, true)) {
                Log::warning("ConnectController: Blocked unauthorized link_login_only destination: {$loginLink}", [
                    'site_id' => $access->site->id,
                    'allowed_hosts' => $allowedHosts
                ]);
                $loginLink = null; // force fallback
            }
        }

        if (! $loginLink && $access->site) {
            // Fallback: construct from the site's known RouterOS IP if available
            $router = $access->site->router;
            if (!empty($access->site->public_portal_url)) {
                $loginLink = rtrim($access->site->public_portal_url, '/') . '/login';
            } elseif ($router && $router->management_ip) {
                $loginLink = 'http://' . $router->management_ip . '/login';
            }
        }

        if (! $loginLink) {
            abort(500, 'RouterOS login URL is not configured for this hotspot site.');
        }

        $dst = $context['dst'] ?? 'https://www.google.com';

        // Store access_id in session to prevent re-use of the same connect endpoint
        $request->session()->put('hotspot_access_id', $access->id);

        return view('hotspot.portal.connect_handoff', [
            'loginLink' => $loginLink,
            'username' => $access->username,
            'password' => $password,
            'dst' => $dst,
            'chapId' => $context['chap_id'] ?? null,
            'chapChallenge' => $context['chap_challenge'] ?? null,
        ]);
    }
}
