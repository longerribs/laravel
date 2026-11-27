<?php

namespace App\Repositories;

use App\Models\RadiusIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\Paginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;

/**
 * PPPoESessionRepository
 *
 * Read-only repository for querying active PPPoE sessions from FreeRADIUS radacct table.
 * Provides high-level queries for session monitoring and dashboard display.
 *
 * All queries are read-only against the 'radius' database connection.
 * No modifications are made to radius_db schema.
 */
class PPPoESessionRepository
{
    const RADIUS_CONNECTION = 'radius';

    /**
     * Get all active PPPoE sessions (paginated)
     */
    public function getActiveSessions(int $perPage = 50, int $page = 1, ?int $tenantId = null): LengthAwarePaginator
    {
        $usernames = $tenantId === null
            ? null
            : RadiusIdentity::where('tenant_id', $tenantId)->pluck('username')->all();

        $query = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->whereNull('acctstoptime')
            ->orderByDesc('acctstarttime');

        if ($usernames !== null) {
            $query->whereIn('username', $usernames);
        }

        $total = $query->count();
        $items = $query->skip(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn($row) => $this->mapRadacctRow($row));

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => url('api/pppoe/sessions')]
        );
    }

    /**
     * Get active session for a specific username (latest one)
     * @deprecated Use getSessionsByUsername() to support multiple concurrent sessions
     */
    public function getSessionByUsername(string $username): ?array
    {
        $row = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->where('username', $username)
            ->whereNull('acctstoptime')
            ->latest('acctstarttime')
            ->first();

        return $row ? $this->mapRadacctRow($row) : null;
    }

    /**
     * Get ALL active sessions for a specific username
     * Supports subscribers with multiple concurrent connections (e.g. reconnect races)
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSessionsByUsername(string $username): array
    {
        return DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->where('username', $username)
            ->whereNull('acctstoptime')
            ->orderByDesc('acctstarttime')
            ->get()
            ->map(fn($row) => $this->mapRadacctRow($row))
            ->toArray();
    }

    /**
     * Get active sessions for a specific customer (via radius_identities bridge)
     */
    public function getSessionsByCustomerId(int $customerId): array
    {
        $sessions = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->join('radius_identities', 'radacct.username', '=', 'radius_identities.username')
            ->where('radius_identities.customer_id', $customerId)
            ->whereNull('radacct.acctstoptime')
            ->orderByDesc('radacct.acctstarttime')
            ->get(['radacct.*', 'radius_identities.customer_id'])
            ->map(fn($row) => $this->mapRadacctRow($row))
            ->toArray();

        return $sessions;
    }

    /**
     * Get session metrics/KPIs for dashboard
     */
    public function getSessionMetrics(): array
    {
        $activeSessions = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->whereNull('acctstoptime')
            ->count();

        $totalUploadBytes = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->whereNull('acctstoptime')
            ->sum('acctinputoctets') ?? 0;

        $totalDownloadBytes = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->whereNull('acctstoptime')
            ->sum('acctoutputoctets') ?? 0;

        $avgSessionDuration = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->whereNull('acctstoptime')
            ->selectRaw('AVG(UNIX_TIMESTAMP(NOW()) - UNIX_TIMESTAMP(acctstarttime)) as avg_duration')
            ->value('avg_duration') ?? 0;

        return [
            'active_sessions' => $activeSessions,
            'total_upload_mb' => round($totalUploadBytes / 1024 / 1024, 2),
            'total_download_mb' => round($totalDownloadBytes / 1024 / 1024, 2),
            'avg_session_duration_seconds' => round($avgSessionDuration),
        ];
    }

    /**
     * Get sessions by status (for filtering)
     */
    public function getSessionsByNas(string $nasIp): array
    {
        $sessions = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->where('nasipaddress', $nasIp)
            ->whereNull('acctstoptime')
            ->orderByDesc('acctstarttime')
            ->get()
            ->map(fn($row) => $this->mapRadacctRow($row))
            ->toArray();

        return $sessions;
    }

    /**
     * Search sessions by username or IP
     */
    public function searchSessions(string $query, int $limit = 20): array
    {
        $results = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->where(function ($q) use ($query) {
                $q->where('username', 'like', "%{$query}%")
                    ->orWhere('framedipaddress', 'like', "%{$query}%")
                    ->orWhere('callingstationid', 'like', "%{$query}%");
            })
            ->whereNull('acctstoptime')
            ->orderByDesc('acctstarttime')
            ->limit($limit)
            ->get()
            ->map(fn($row) => $this->mapRadacctRow($row))
            ->toArray();

        return $results;
    }

    /**
     * Get per-user historical usage summary for subscriber profile dashboard.
     *
     * Returns:
     * - Lifetime upload / download totals
     * - Current active session (if any)
     * - Session count (total and active)
     * - Daily usage chart data for the requested period (last N days)
     * - Online / offline status
     *
     * @param  string  $username   PPPoE RADIUS username
     * @param  int     $days       Number of days for chart data (default 30)
     * @return array<string, mixed>
     */
    public function getSubscriberUsage(string $username, int $days = 30): array
    {
        $db = DB::connection(self::RADIUS_CONNECTION);
        $since = now()->subDays($days)->startOfDay();

        // --- Lifetime totals (all completed + still-active sessions) ---
        $lifetimeTotals = $db->table('radacct')
            ->where('username', $username)
            ->selectRaw('SUM(acctinputoctets) as total_uploaded, SUM(acctoutputoctets) as total_downloaded, COUNT(*) as session_count')
            ->first();

        // --- Active sessions count ---
        $activeSessions = $db->table('radacct')
            ->where('username', $username)
            ->whereNull('acctstoptime')
            ->count();

        // --- Daily usage chart data: bytes per day over last $days days ---
        $dailyUsage = $db->table('radacct')
            ->where('username', $username)
            ->where('acctstarttime', '>=', $since)
            ->selectRaw(
                'DATE(acctstarttime) as day,'
                . ' SUM(acctinputoctets) as bytes_uploaded,'
                . ' SUM(acctoutputoctets) as bytes_downloaded,'
                . ' COUNT(*) as session_count'
            )
            ->groupByRaw('DATE(acctstarttime)')
            ->orderBy('day')
            ->get()
            ->map(fn($row) => [
                'day'               => $row->day,
                'bytes_uploaded'    => (int) $row->bytes_uploaded,
                'bytes_downloaded'  => (int) $row->bytes_downloaded,
                'mb_uploaded'       => round($row->bytes_uploaded / 1024 / 1024, 2),
                'mb_downloaded'     => round($row->bytes_downloaded / 1024 / 1024, 2),
                'session_count'     => (int) $row->session_count,
            ])
            ->values()
            ->toArray();

        // --- Latest completed session for last-seen info ---
        $lastSession = $db->table('radacct')
            ->where('username', $username)
            ->whereNotNull('acctstoptime')
            ->latest('acctstoptime')
            ->first();

        $totalUploaded   = (int) ($lifetimeTotals->total_uploaded   ?? 0);
        $totalDownloaded = (int) ($lifetimeTotals->total_downloaded ?? 0);
        $sessionCount    = (int) ($lifetimeTotals->session_count    ?? 0);

        return [
            'username'           => $username,
            'online'             => $activeSessions > 0,
            'active_sessions'    => $activeSessions,
            'total_sessions'     => $sessionCount,
            // Lifetime totals
            'lifetime_uploaded_bytes'    => $totalUploaded,
            'lifetime_downloaded_bytes'  => $totalDownloaded,
            'lifetime_total_bytes'       => $totalUploaded + $totalDownloaded,
            'lifetime_uploaded_mb'       => round($totalUploaded   / 1024 / 1024, 2),
            'lifetime_downloaded_mb'     => round($totalDownloaded / 1024 / 1024, 2),
            'lifetime_uploaded_gb'       => round($totalUploaded   / 1024 / 1024 / 1024, 3),
            'lifetime_downloaded_gb'     => round($totalDownloaded / 1024 / 1024 / 1024, 3),
            // Last disconnect (offline status)
            'last_seen_at'       => $lastSession?->acctstoptime ?? null,
            // Chart data for the dashboard graph
            'chart_days'         => $days,
            'daily_usage'        => $dailyUsage,
        ];
    }

    /**
     * Get terminated sessions (for audit trail)
     */
    public function getTerminatedSessions(int $hoursBack = 24, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        $since = Carbon::now()->subHours($hoursBack);

        $query = DB::connection(self::RADIUS_CONNECTION)
            ->table('radacct')
            ->whereNotNull('acctstoptime')
            ->where('acctstoptime', '>=', $since)
            ->orderByDesc('acctstoptime');

        $total = $query->count();
        $items = $query->skip(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn($row) => $this->mapRadacctRow($row, 'terminated'));

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => url('api/pppoe/sessions/terminated')]
        );
    }

    /**
     * Map a raw radacct row to a normalized array for API responses.
     * All frontend consumers must use these mapped key names.
     */
    protected function mapRadacctRow(object $row, string $status = 'active'): array
    {
        $startTime = Carbon::parse($row->acctstarttime);
        $endTime = $row->acctstoptime ? Carbon::parse($row->acctstoptime) : now();
        $durationSeconds = $startTime->diffInSeconds($endTime);

        return [
            // --- Session identifiers (used for targeted termination) ---
            'acctuniqueid'    => $row->acctuniqueid ?? null,   // ← Primary termination key
            'username'        => $row->username,
            'session_id'      => $row->acctuniqueid ?? $row->acctsessionid ?? null,

            // --- Client information ---
            'client_ip'       => $row->framedipaddress,        // framedipaddress mapped to client_ip
            'client_mac'      => $row->callingstationid,        // callingstationid mapped to client_mac
            'nas_ip'          => $row->nasipaddress,
            'nas_port_id'     => $row->nasportid ?? null,

            // --- Timing ---
            'connected_at'    => $startTime->toIso8601String(),
            'disconnected_at' => $row->acctstoptime ? $endTime->toIso8601String() : null,
            'duration_seconds'=> $durationSeconds,
            'duration_minutes'=> round($durationSeconds / 60, 2),
            'duration_hours'  => round($durationSeconds / 3600, 2),

            // --- Traffic (bytes_uploaded = input to NAS = client upload) ---
            'bytes_uploaded'   => (int) $row->acctinputoctets,
            'bytes_downloaded' => (int) $row->acctoutputoctets,
            'mb_uploaded'      => round($row->acctinputoctets   / 1024 / 1024, 2),
            'mb_downloaded'    => round($row->acctoutputoctets  / 1024 / 1024, 2),
            'total_mb'         => round(($row->acctinputoctets + $row->acctoutputoctets) / 1024 / 1024, 2),

            // --- Session status & terminate reason ---
            'status'               => $status,
            'termination_reason'   => $row->acctterminatecause ?? null, // Correct RADIUS column
        ];
    }
}
