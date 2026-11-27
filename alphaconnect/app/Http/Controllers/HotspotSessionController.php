<?php

namespace App\Http\Controllers;

use App\Models\HotspotSite;
use App\Services\RouterOs\HotspotSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Log;

class HotspotSessionController extends Controller
{
    public function __construct(private readonly HotspotSessionService $sessionService)
    {
    }

    /**
     * Display live active HotSpot sessions for a selected site router.
     */
    public function index(Request $request): Response
    {
        $sites = HotspotSite::with(['router', 'tenant', 'theme'])
            ->where('status', 'active')
            ->get();

        $selectedSiteId = $request->query('site_id');
        $selectedSite = null;

        if ($selectedSiteId) {
            $selectedSite = $sites->firstWhere('id', (int) $selectedSiteId);
        }

        if (! $selectedSite && $sites->isNotEmpty()) {
            // Pick first site that has a router assigned, or fallback to first site
            $selectedSite = $sites->first(fn ($s) => $s->router_id !== null) ?? $sites->first();
        }

        $sessions = [];
        $error = null;

        if ($selectedSite) {
            if (! $selectedSite->router) {
                $error = 'Selected site has no MikroTik router assigned.';
            } else {
                try {
                    $rawSessions = $this->sessionService->list($selectedSite);
                    $sessions = array_map(function ($s) {
                        $bytesIn = (int) ($s['bytes-in'] ?? 0);
                        $bytesOut = (int) ($s['bytes-out'] ?? 0);

                        return [
                            'id' => $s['.id'] ?? $s['id'] ?? '',
                            'server' => $s['server'] ?? '',
                            'user' => $s['user'] ?? '',
                            'address' => $s['address'] ?? '',
                            'mac_address' => $s['mac-address'] ?? '',
                            'login_by' => $s['login-by'] ?? '',
                            'uptime' => $s['uptime'] ?? '0s',
                            'session_time_left' => $s['session-time-left'] ?? 'Unlimited',
                            'bytes_in' => $bytesIn,
                            'bytes_out' => $bytesOut,
                            'bytes_in_formatted' => $this->formatBytes($bytesIn),
                            'bytes_out_formatted' => $this->formatBytes($bytesOut),
                            'total_bytes_formatted' => $this->formatBytes($bytesIn + $bytesOut),
                        ];
                    }, $rawSessions);
                } catch (\Throwable $e) {
                    Log::warning("HotspotSessionController: failed to fetch active sessions for site [{$selectedSite->id}]: " . $e->getMessage());
                    $error = 'Unable to connect to router (' . ($selectedSite->router->name ?? 'NAS') . '): ' . $e->getMessage();
                }
            }
        }

        return Inertia::render('Hotspot/ActiveSessions', [
            'sites' => $sites->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'site_code' => $s->site_code,
                'server_name' => $s->hotspot_server_name,
                'router_name' => $s->router?->name ?? 'No Router',
                'router_status' => $s->router?->status ?? 'unknown',
                'has_router' => $s->router_id !== null,
            ]),
            'selectedSite' => $selectedSite ? [
                'id' => $selectedSite->id,
                'name' => $selectedSite->name,
                'site_code' => $selectedSite->site_code,
                'server_name' => $selectedSite->hotspot_server_name,
                'router_name' => $selectedSite->router?->name ?? 'No Router',
                'router_ip' => $selectedSite->router?->management_ip ?? '',
                'router_status' => $selectedSite->router?->status ?? 'offline',
            ] : null,
            'sessions' => $sessions,
            'error' => $error,
            'filters' => [
                'site_id' => $selectedSite?->id,
                'search' => $request->query('search', ''),
            ],
        ]);
    }

    /**
     * Terminate / Kick an active HotSpot session.
     */
    public function destroy(Request $request, HotspotSite $site, string $sessionId): RedirectResponse
    {
        try {
            $this->sessionService->disconnect($site, $sessionId);
            return back()->with('success', 'User disconnected successfully.');
        } catch (\Throwable $e) {
            Log::error("HotspotSessionController: disconnect failed for session [{$sessionId}] on site [{$site->id}]: " . $e->getMessage());
            return back()->with('error', 'Failed to disconnect user: ' . $e->getMessage());
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
