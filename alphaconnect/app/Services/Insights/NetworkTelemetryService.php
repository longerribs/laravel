<?php

namespace App\Services\Insights;

use App\Models\HotspotAccess;
use App\Models\RadiusIdentity;
use App\Models\Router;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NetworkTelemetryService
{
    /**
     * Get aggregate bandwidth distribution (Upload vs Download) in GB.
     */
    public function getBandwidthDistribution(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null,
        string $service = 'all'
    ): array {
        $usernames = $this->getTenantRadiusUsernames($tenant, $routerId, $service);
        $nasIp = $this->getRouterNasIp($routerId);

        $uploadBytes = 0;
        $downloadBytes = 0;

        try {
            $query = DB::connection('radius')->table('radacct');

            if (!empty($usernames)) {
                $query->whereIn('username', $usernames);
            } else {
                // Return zero telemetry when tenant has no subscribers/identities
                return $this->formatBandwidthPayload(0, 0);
            }

            if ($nasIp) {
                $query->where('nasipaddress', $nasIp);
            }

            $query->where(function ($q) use ($start, $end) {
                $q->whereBetween('acctstarttime', [$start, $end])
                  ->orWhereBetween('acctstoptime', [$start, $end])
                  ->orWhereNull('acctstoptime');
            });

            $totals = $query->select(
                DB::raw('COALESCE(SUM(acctinputoctets), 0) as total_upload'),
                DB::raw('COALESCE(SUM(acctoutputoctets), 0) as total_download')
            )->first();

            if ($totals) {
                $uploadBytes = (float) $totals->total_upload;
                $downloadBytes = (float) $totals->total_download;
            }
        } catch (\Throwable $e) {
            Log::warning("NetworkTelemetry: FreeRADIUS query error in bandwidth distribution: {$e->getMessage()}");
        }

        return $this->formatBandwidthPayload($uploadBytes, $downloadBytes);
    }

    /**
     * Dual-series Active Sessions Trend (Current period bars vs Previous period line) + Peak concurrency.
     */
    public function getActiveSessionsTrend(
        Tenant $tenant,
        array $currentIntervals,
        array $previousIntervals,
        ?int $routerId = null,
        string $service = 'all'
    ): array {
        $usernames = $this->getTenantRadiusUsernames($tenant, $routerId, $service);
        $nasIp = $this->getRouterNasIp($routerId);

        $currentSeries = [];
        $previousSeries = [];
        $peakSessions = 0;

        foreach ($currentIntervals as $interval) {
            $count = $this->countSessionsInWindow($usernames, $nasIp, $interval['start'], $interval['end']);
            if ($count > $peakSessions) {
                $peakSessions = $count;
            }
            $currentSeries[] = [
                'label' => $interval['label'],
                'full_label' => $interval['full_label'],
                'sessions' => $count,
            ];
        }

        foreach ($previousIntervals as $interval) {
            $count = $this->countSessionsInWindow($usernames, $nasIp, $interval['start'], $interval['end']);
            $previousSeries[] = [
                'label' => $interval['label'],
                'full_label' => $interval['full_label'],
                'sessions' => $count,
            ];
        }

        return [
            'current' => $currentSeries,
            'previous' => $previousSeries,
            'peak' => $peakSessions,
            'peak_label' => "peak {$peakSessions}",
        ];
    }

    /**
     * Dual-series Data Usage Trend (Current period bars vs Previous period line in GB).
     */
    public function getDataUsageTrend(
        Tenant $tenant,
        array $currentIntervals,
        array $previousIntervals,
        ?int $routerId = null,
        string $service = 'all'
    ): array {
        $usernames = $this->getTenantRadiusUsernames($tenant, $routerId, $service);
        $nasIp = $this->getRouterNasIp($routerId);

        $currentSeries = [];
        $previousSeries = [];
        $totalCurrentBytes = 0;
        $totalPreviousBytes = 0;

        foreach ($currentIntervals as $interval) {
            $bytes = $this->sumBytesInWindow($usernames, $nasIp, $interval['start'], $interval['end']);
            $totalCurrentBytes += $bytes;
            $currentSeries[] = [
                'label' => $interval['label'],
                'full_label' => $interval['full_label'],
                'bytes' => $bytes,
                'gb' => round($bytes / 1073741824, 2),
            ];
        }

        foreach ($previousIntervals as $interval) {
            $bytes = $this->sumBytesInWindow($usernames, $nasIp, $interval['start'], $interval['end']);
            $totalPreviousBytes += $bytes;
            $previousSeries[] = [
                'label' => $interval['label'],
                'full_label' => $interval['full_label'],
                'bytes' => $bytes,
                'gb' => round($bytes / 1073741824, 2),
            ];
        }

        $totalCurrentGb = round($totalCurrentBytes / 1073741824);
        $totalPreviousGb = round($totalPreviousBytes / 1073741824);

        $growthDelta = 0.0;
        if ($totalPreviousBytes > 0) {
            $growthDelta = round((($totalCurrentBytes - $totalPreviousBytes) / $totalPreviousBytes) * 100, 1);
        } elseif ($totalCurrentBytes > 0) {
            $growthDelta = 100.0;
        }

        return [
            'current' => $currentSeries,
            'previous' => $previousSeries,
            'total_current_gb' => $totalCurrentGb,
            'total_previous_gb' => $totalPreviousGb,
            'total_current_formatted' => "{$totalCurrentGb} GB",
            'total_previous_formatted' => "Prev {$totalPreviousGb} GB",
            'growth_delta' => $growthDelta,
            'growth_direction' => $growthDelta >= 0 ? 'up' : 'down',
            'growth_formatted' => ($growthDelta >= 0 ? '▲ ' : '▼ ') . abs($growthDelta) . '%',
        ];
    }

    /**
     * Top bandwidth consumers (Top Talkers).
     */
    public function getTopTalkers(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null,
        int $limit = 10,
        string $service = 'all'
    ): array {
        $usernames = $this->getTenantRadiusUsernames($tenant, $routerId, $service);
        $nasIp = $this->getRouterNasIp($routerId);

        if (empty($usernames)) {
            return [];
        }

        try {
            $query = DB::connection('radius')->table('radacct')
                ->whereIn('username', $usernames)
                ->where(function ($q) use ($start, $end) {
                    $q->whereBetween('acctstarttime', [$start, $end])
                      ->orWhereBetween('acctstoptime', [$start, $end])
                      ->orWhereNull('acctstoptime');
                });

            if ($nasIp) {
                $query->where('nasipaddress', $nasIp);
            }

            $results = $query
                ->select(
                    'username',
                    DB::raw('COALESCE(SUM(acctinputoctets + acctoutputoctets), 0) as total_bytes')
                )
                ->groupBy('username')
                ->orderByDesc('total_bytes')
                ->limit($limit)
                ->get();

            $maxBytes = $results->max('total_bytes') ?: 1;
            if ($maxBytes <= 0) $maxBytes = 1;

            $topTalkers = [];
            foreach ($results as $item) {
                $bytes = (float) $item->total_bytes;
                $gb = round($bytes / 1073741824, 2);
                $fillPct = round(($bytes / $maxBytes) * 100);

                $topTalkers[] = [
                    'username' => $item->username,
                    'name' => $item->username,
                    'bytes' => $bytes,
                    'gb' => $gb,
                    'data_formatted' => "{$gb} GB",
                    'percentage' => $fillPct,
                ];
            }

            return $topTalkers;
        } catch (\Throwable $e) {
            Log::warning("NetworkTelemetry: FreeRADIUS top talkers error: {$e->getMessage()}");
            return [];
        }
    }

    /**
     * 7×24 Traffic Heatmap (Distinct users by weekday and hour).
     */
    public function getTrafficHeatmap(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null,
        string $service = 'all'
    ): array {
        $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $matrix = [];

        // Pre-initialize empty 7x24 grid with 0 values
        for ($d = 0; $d < 7; $d++) {
            $matrix[$d] = array_fill(0, 24, 0);
        }

        $usernames = $this->getTenantRadiusUsernames($tenant, $routerId, $service);
        $nasIp = $this->getRouterNasIp($routerId);

        if (!empty($usernames)) {
            try {
                $query = DB::connection('radius')->table('radacct')
                    ->whereIn('username', $usernames)
                    ->where(function ($q) use ($start, $end) {
                        $q->whereBetween('acctstarttime', [$start, $end])
                          ->orWhereBetween('acctstoptime', [$start, $end]);
                    });

                if ($nasIp) {
                    $query->where('nasipaddress', $nasIp);
                }

                // MySQL DAYOFWEEK returns 1 for Sunday, 2 for Monday... 7 for Saturday
                // Convert to 0=Mon, 1=Tue... 6=Sun
                $rows = $query->select(
                    DB::raw('MOD(DAYOFWEEK(acctstarttime) + 5, 7) as weekday_idx'),
                    DB::raw('HOUR(acctstarttime) as hour_idx'),
                    DB::raw('COUNT(DISTINCT username) as user_count')
                )
                ->groupBy('weekday_idx', 'hour_idx')
                ->get();

                foreach ($rows as $row) {
                    $w = (int) $row->weekday_idx;
                    $h = (int) $row->hour_idx;
                    if ($w >= 0 && $w < 7 && $h >= 0 && $h < 24) {
                        $matrix[$w][$h] = (int) $row->user_count;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("NetworkTelemetry: Heatmap query error: {$e->getMessage()}");
            }
        }

        $flatHeatmapData = [];
        $maxVal = 1;
        for ($d = 0; $d < 7; $d++) {
            for ($h = 0; $h < 24; $h++) {
                $val = $matrix[$d][$h];
                if ($val > $maxVal) {
                    $maxVal = $val;
                }
                $flatHeatmapData[] = [
                    'day_index' => $d,
                    'day_name' => $days[$d],
                    'hour' => sprintf('%02d', $h),
                    'value' => $val,
                ];
            }
        }

        return [
            'days' => $days,
            'hours' => array_map(fn($h) => sprintf('%02d', $h), range(0, 23)),
            'grid' => $matrix,
            'items' => $flatHeatmapData,
            'max_value' => $maxVal,
        ];
    }

    /**
     * Usage by plan breakdown.
     */
    public function getUsageByPlan(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null
    ): array {
        // Return structured plans or clean empty state if traffic per-plan is not explicitly isolated
        return [];
    }

    /**
     * Formats bytes into clean download/upload payload.
     */
    protected function formatBandwidthPayload(float $uploadBytes, float $downloadBytes): array
    {
        $totalBytes = $uploadBytes + $downloadBytes;
        $totalGb = round($totalBytes / 1073741824, 1);
        $downGb = round($downloadBytes / 1073741824, 1);
        $upGb = round($uploadBytes / 1073741824, 1);

        $downPct = $totalBytes > 0 ? round(($downloadBytes / $totalBytes) * 100) : 0;
        $upPct = $totalBytes > 0 ? (100 - $downPct) : 0;

        return [
            'total_bytes' => $totalBytes,
            'total_gb' => $totalGb,
            'total_formatted' => "{$totalGb} GB",
            'download_bytes' => $downloadBytes,
            'download_gb' => $downGb,
            'download_pct' => $downPct,
            'download_formatted' => "{$downGb} GB",
            'upload_bytes' => $uploadBytes,
            'upload_gb' => $upGb,
            'upload_pct' => $upPct,
            'upload_formatted' => "{$upGb} GB",
        ];
    }

    /**
     * Resolves all FreeRADIUS usernames belonging to a tenant.
     */
    protected function getTenantRadiusUsernames(Tenant $tenant, ?int $routerId = null, string $service = 'all'): array
    {
        $pppoeUsernames = [];
        if ($service === 'all' || $service === 'pppoe') {
            $pppoeQuery = RadiusIdentity::where('tenant_id', $tenant->id);
            if ($routerId) {
                $pppoeQuery->whereExists(function ($q) use ($routerId) {
                    $q->select(DB::raw(1))
                        ->from('network_services')
                        ->whereColumn('network_services.id', 'radius_identities.network_service_id')
                        ->where('network_services.router_id', $routerId);
                });
            }
            $pppoeUsernames = $pppoeQuery->pluck('username')->all();
        }

        $hotspotUsernames = [];
        if ($service === 'all' || $service === 'hotspot') {
            $hotspotQuery = HotspotAccess::where('tenant_id', $tenant->id);
            if ($routerId) {
                $hotspotQuery->where('router_id', $routerId);
            }
            $hotspotUsernames = $hotspotQuery->pluck('username')->all();
        }

        return array_unique(array_filter(array_merge($pppoeUsernames, $hotspotUsernames)));
    }

    /**
     * Resolves the NAS IP address for a router ID.
     */
    protected function getRouterNasIp(?int $routerId): ?string
    {
        if (!$routerId) return null;
        $router = Router::find($routerId);
        return $router?->management_ip ?: $router?->hostname;
    }

    /**
     * Helper to count active sessions in a window.
     */
    protected function countSessionsInWindow(array $usernames, ?string $nasIp, Carbon $start, Carbon $end): int
    {
        if (empty($usernames)) return 0;
        try {
            $query = DB::connection('radius')->table('radacct')
                ->whereIn('username', $usernames)
                ->where(function ($q) use ($start, $end) {
                    $q->whereBetween('acctstarttime', [$start, $end])
                      ->orWhereBetween('acctstoptime', [$start, $end])
                      ->orWhere(function ($openQ) use ($start, $end) {
                          $openQ->whereNull('acctstoptime')
                                ->where('acctstarttime', '<=', $end);
                      });
                });

            if ($nasIp) {
                $query->where('nasipaddress', $nasIp);
            }

            return (int) $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Helper to sum bytes in a window.
     */
    protected function sumBytesInWindow(array $usernames, ?string $nasIp, Carbon $start, Carbon $end): float
    {
        if (empty($usernames)) return 0.0;
        try {
            $query = DB::connection('radius')->table('radacct')
                ->whereIn('username', $usernames)
                ->where(function ($q) use ($start, $end) {
                    $q->whereBetween('acctstarttime', [$start, $end])
                      ->orWhereBetween('acctstoptime', [$start, $end]);
                });

            if ($nasIp) {
                $query->where('nasipaddress', $nasIp);
            }

            return (float) $query->sum(DB::raw('COALESCE(acctinputoctets, 0) + COALESCE(acctoutputoctets, 0)'));
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Get count of currently active sessions in FreeRADIUS.
     */
    public function getOnlineNow(Tenant $tenant, ?int $routerId = null, string $service = 'all'): int
    {
        $usernames = $this->getTenantRadiusUsernames($tenant, $routerId, $service);
        $nasIp = $this->getRouterNasIp($routerId);

        if (empty($usernames)) {
            return 0;
        }

        try {
            $query = DB::connection('radius')->table('radacct')
                ->whereIn('username', $usernames)
                ->whereNull('acctstoptime');

            if ($nasIp) {
                $query->where('nasipaddress', $nasIp);
            }

            return (int) $query->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
