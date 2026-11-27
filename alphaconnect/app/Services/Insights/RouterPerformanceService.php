<?php

namespace App\Services\Insights;

use App\Models\NetworkService;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\TransActionKe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RouterPerformanceService
{
    /**
     * Compute MikroTik Router Performance table breakdown and unlinked metrics.
     */
    public function getPerformanceTable(
        Tenant $tenant,
        Carbon $start,
        Carbon $end
    ): array {
        $routers = Router::where('tenant_id', $tenant->id)->get();

        $rows = [];
        $totalNetworkRevenue = 0.0;
        $totalNetworkDataBytes = 0.0;

        // Global revenue in window for comparison
        $globalRevenue = (float) Payment::where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount');
        
        $globalHotspotRevenue = (float) TransActionKe::where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->whereBetween('trans_time', [$start, $end])
            ->sum('trans_amount');
        
        $totalAllRevenue = $globalRevenue + $globalHotspotRevenue;
        $assignedRevenueSum = 0.0;

        foreach ($routers as $router) {
            // Active subscribers count on this router
            $subsCount = NetworkService::where('tenant_id', $tenant->id)
                ->where('router_id', $router->id)
                ->where('status', 'active')
                ->distinct('customer_id')
                ->count('customer_id');

            // Revenue linked to this router via hotspot or pppoe
            $hotspotRev = (float) TransActionKe::where('tenant_id', $tenant->id)
                ->where('router_id', $router->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$start, $end])
                ->sum('trans_amount');

            $pppoeRev = (float) Payment::query()
                ->join('invoices', 'payments.invoice_id', '=', 'invoices.id')
                ->join('network_services', 'invoices.customer_id', '=', 'network_services.customer_id')
                ->where('payments.tenant_id', $tenant->id)
                ->where('network_services.router_id', $router->id)
                ->where('payments.status', 'completed')
                ->whereBetween('payments.paid_at', [$start, $end])
                ->sum('payments.amount');

            $routerRevenue = $hotspotRev + $pppoeRev;
            $assignedRevenueSum += $routerRevenue;

            // Sessions & data from FreeRADIUS
            $nasIp = $router->management_ip ?: $router->hostname;
            $sessionCount = 0;
            $dataBytes = 0.0;

            if ($nasIp) {
                try {
                    $radStats = DB::connection('radius')->table('radacct')
                        ->where('nasipaddress', $nasIp)
                        ->where(function ($q) use ($start, $end) {
                            $q->whereBetween('acctstarttime', [$start, $end])
                              ->orWhereBetween('acctstoptime', [$start, $end]);
                        })
                        ->select(
                            DB::raw('COUNT(radacctid) as session_count'),
                            DB::raw('COALESCE(SUM(acctinputoctets + acctoutputoctets), 0) as total_bytes')
                        )
                        ->first();

                    if ($radStats) {
                        $sessionCount = (int) $radStats->session_count;
                        $dataBytes = (float) $radStats->total_bytes;
                    }
                } catch (\Throwable $e) {}
            }

            $totalNetworkDataBytes += $dataBytes;
            $dataGb = round($dataBytes / 1073741824);

            $rows[] = [
                'id' => $router->id,
                'name' => $router->name ?: 'Router #' . $router->id,
                'status' => $router->status ?: 'offline',
                'subs' => $subsCount,
                'revenue' => round($routerRevenue, 2),
                'revenue_formatted' => 'Ksh ' . number_format($routerRevenue),
                'sessions' => $sessionCount,
                'data_gb' => $dataGb,
                'data_formatted' => "{$dataGb} GB",
                'is_unassigned' => false,
            ];
        }

        // Calculate unlinked revenue
        $unlinkedRevenue = max(0, round($totalAllRevenue - $assignedRevenueSum, 2));

        // Calculate percentage share
        $baseTotalForShare = $totalAllRevenue > 0 ? $totalAllRevenue : 1;

        foreach ($rows as &$row) {
            $sharePct = round(($row['revenue'] / $baseTotalForShare) * 100);
            $row['share_pct'] = $sharePct;
            $row['share_formatted'] = "{$sharePct}%";
        }
        unset($row);

        // Add "Not linked to a router" row if unlinked revenue exists or if there are routers
        $unlinkedSharePct = round(($unlinkedRevenue / $baseTotalForShare) * 100);
        $rows[] = [
            'id' => null,
            'name' => 'Not linked to a router',
            'status' => '—',
            'subs' => '—',
            'revenue' => $unlinkedRevenue,
            'revenue_formatted' => 'Ksh ' . number_format($unlinkedRevenue),
            'sessions' => '—',
            'data_gb' => null,
            'data_formatted' => '—',
            'share_pct' => $unlinkedSharePct,
            'share_formatted' => "{$unlinkedSharePct}%",
            'is_unassigned' => true,
        ];

        return [
            'rows' => $rows,
            'unlinked_revenue' => $unlinkedRevenue,
            'unlinked_revenue_formatted' => 'Ksh ' . number_format($unlinkedRevenue),
            'note' => "Revenue, sessions, and data per router · Ksh " . number_format($unlinkedRevenue) . " not linked to a router",
        ];
    }
}
