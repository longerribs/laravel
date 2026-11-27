<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\NetworkService;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TransActionKe;
use App\Services\Analytics\DateWindowHelper;
use App\Services\Insights\InsightsTargetService;
use App\Services\Insights\NetworkTelemetryService;
use App\Services\Insights\RevenueAnalyticsService;
use App\Services\Insights\RouterPerformanceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InsightsController extends Controller
{
    public function __construct(
        protected RevenueAnalyticsService $revenueService,
        protected NetworkTelemetryService $telemetryService,
        protected RouterPerformanceService $routerService,
        protected InsightsTargetService $targetService
    ) {}

    /**
     * Render or return JSON for the Insights Command Center.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        if (!$tenant) {
            abort(404, 'No active tenant account configured for insights.');
        }

        $timezone = $tenant->timezone ?? 'Africa/Nairobi';
        $now = Carbon::now($timezone);

        $period = in_array(strtolower($request->query('period')), ['daily', 'weekly', 'monthly', 'yearly', 'last_year', 'custom'])
            ? strtolower($request->query('period'))
            : 'monthly';

        $service = in_array(strtolower($request->query('service')), ['all', 'hotspot', 'pppoe'])
            ? strtolower($request->query('service'))
            : 'all';

        $routerId = $request->filled('router_id') && is_numeric($request->query('router_id'))
            ? (int) $request->query('router_id')
            : null;

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        // Build intervals and date window based on duration period
        switch ($period) {
            case 'daily':
                $currentIntervals = DateWindowHelper::buildIntervals('daily', null, null, $timezone);
                $periodStart = $currentIntervals[0]['start'];
                $periodEnd = end($currentIntervals)['end'];
                $prevStart = $periodStart->copy()->subDays(30);
                $prevEnd = $periodStart->copy()->subSecond();
                $previousIntervals = DateWindowHelper::buildIntervals('daily', $prevStart->toDateString(), $prevEnd->toDateString(), $timezone);
                break;

            case 'weekly':
                $currentIntervals = DateWindowHelper::buildIntervals('weekly', null, null, $timezone);
                $periodStart = $currentIntervals[0]['start'];
                $periodEnd = end($currentIntervals)['end'];
                $prevStart = $periodStart->copy()->subWeeks(12);
                $prevEnd = $periodStart->copy()->subSecond();
                $previousIntervals = DateWindowHelper::buildIntervals('weekly', $prevStart->toDateString(), $prevEnd->toDateString(), $timezone);
                break;

            case 'yearly':
                // Current year 12 months (Jan - Dec)
                $yearStart = $now->copy()->startOfYear();
                $yearEnd = $now->copy()->endOfYear();
                $currentIntervals = DateWindowHelper::buildIntervals('monthly', $yearStart->toDateString(), $yearEnd->toDateString(), $timezone);
                $periodStart = $yearStart;
                $periodEnd = $yearEnd;
                $prevStart = $yearStart->copy()->subYear();
                $prevEnd = $yearEnd->copy()->subYear();
                $previousIntervals = DateWindowHelper::buildIntervals('monthly', $prevStart->toDateString(), $prevEnd->toDateString(), $timezone);
                break;

            case 'last_year':
                // Last year 12 months (Jan - Dec of previous year)
                $lastYearStart = $now->copy()->subYear()->startOfYear();
                $lastYearEnd = $now->copy()->subYear()->endOfYear();
                $currentIntervals = DateWindowHelper::buildIntervals('monthly', $lastYearStart->toDateString(), $lastYearEnd->toDateString(), $timezone);
                $periodStart = $lastYearStart;
                $periodEnd = $lastYearEnd;
                $prevStart = $lastYearStart->copy()->subYear();
                $prevEnd = $lastYearEnd->copy()->subYear();
                $previousIntervals = DateWindowHelper::buildIntervals('monthly', $prevStart->toDateString(), $prevEnd->toDateString(), $timezone);
                break;

            case 'custom':
                $cStart = $startDate ? Carbon::parse($startDate, $timezone)->startOfDay() : $now->copy()->subDays(29)->startOfDay();
                $cEnd = $endDate ? Carbon::parse($endDate, $timezone)->endOfDay() : $now->copy()->endOfDay();
                if ($cStart->greaterThan($cEnd)) {
                    $tmp = $cStart;
                    $cStart = $cEnd->copy()->startOfDay();
                    $cEnd = $tmp->copy()->endOfDay();
                }
                $diffDays = $cStart->diffInDays($cEnd) + 1;
                $customGranularity = 'daily';
                if ($diffDays > 120) {
                    $customGranularity = 'monthly';
                } elseif ($diffDays > 31) {
                    $customGranularity = 'weekly';
                }
                $currentIntervals = DateWindowHelper::buildIntervals($customGranularity, $cStart->toDateString(), $cEnd->toDateString(), $timezone);
                $periodStart = $cStart;
                $periodEnd = $cEnd;
                $prevStart = $cStart->copy()->subDays($diffDays);
                $prevEnd = $cEnd->copy()->subDays($diffDays);
                $previousIntervals = DateWindowHelper::buildIntervals($customGranularity, $prevStart->toDateString(), $prevEnd->toDateString(), $timezone);
                break;

            case 'monthly':
            default:
                $currentIntervals = DateWindowHelper::buildIntervals('monthly', null, null, $timezone);
                $periodStart = $currentIntervals[0]['start'];
                $periodEnd = end($currentIntervals)['end'];
                $prevStart = $periodStart->copy()->subMonths(12);
                $prevEnd = $periodStart->copy()->subSecond();
                $previousIntervals = DateWindowHelper::buildIntervals('monthly', $prevStart->toDateString(), $prevEnd->toDateString(), $timezone);
                break;
        }

        // 1. Commercial KPIs & Targets
        $commercialKpis = $this->revenueService->getCommercialKpis($tenant, $service, $periodStart, $periodEnd, $routerId);
        $targetsData = $this->targetService->getTargets($tenant, $now->year, $now->month);
        $trailingAverages = $this->targetService->getTrailing3MonthAverages($tenant, $now);

        // Current Month Progress for Targets
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();
        $revQuery = Payment::where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->whereBetween('paid_at', [$monthStart, $now]);
        if ($service === 'hotspot') {
            $currentMonthRevenue = (float) TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$monthStart, $now])
                ->sum('trans_amount');
        } elseif ($service === 'pppoe') {
            $currentMonthRevenue = (float) $revQuery->sum('amount');
        } else {
            $hotspotRev = (float) TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$monthStart, $now])
                ->sum('trans_amount');
            $currentMonthRevenue = (float) $revQuery->sum('amount') + $hotspotRev;
        }

        $custQuery = Customer::where('tenant_id', $tenant->id)
            ->whereBetween('created_at', [$monthStart, $now]);
        if ($service === 'pppoe') {
            $custQuery->where('connection_type', 'pppoe');
        } elseif ($service === 'hotspot') {
            $custQuery->where('connection_type', 'hotspot');
        }
        $currentMonthNewSubscribers = (int) $custQuery->count();

        // 2. Subscriber Demographics & 8-Card Grid
        $totalPppoeSubs = Customer::where('tenant_id', $tenant->id)
            ->where('connection_type', 'pppoe')
            ->count();

        $totalHotspotSubs = Customer::where('tenant_id', $tenant->id)
            ->where('connection_type', 'hotspot')
            ->count();

        if ($service === 'pppoe') {
            $totalSubscribers = $totalPppoeSubs;
        } elseif ($service === 'hotspot') {
            $totalSubscribers = $totalHotspotSubs;
        } else {
            $totalSubscribers = $totalPppoeSubs + $totalHotspotSubs;
            if ($totalSubscribers === 0) {
                $totalSubscribers = Customer::where('tenant_id', $tenant->id)->count();
            }
        }

        $activePppoe = ($service === 'hotspot') ? 0 : Subscription::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->count();

        // Online Now (Active live sessions in FreeRADIUS filtered by service and router)
        $onlineNow = $this->telemetryService->getOnlineNow($tenant, $routerId, $service);

        // New in 30 days
        $thirtyDaysAgo = $now->copy()->subDays(30);
        $newSubsQuery = Customer::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', $thirtyDaysAgo);
        if ($service === 'pppoe') {
            $newSubsQuery->where('connection_type', 'pppoe');
        } elseif ($service === 'hotspot') {
            $newSubsQuery->where('connection_type', 'hotspot');
        }
        $new30Days = $newSubsQuery->count();

        // Churned in 30 days
        $churned30Days = 0;
        if ($service !== 'hotspot') {
            $churned30Days = Subscription::where('tenant_id', $tenant->id)
                ->whereIn('status', ['cancelled', 'expired'])
                ->where('updated_at', '>=', $thirtyDaysAgo)
                ->count();
        }

        $churnRate = $totalSubscribers > 0 ? round(($churned30Days / $totalSubscribers) * 100, 1) : 0;
        $net30Days = $new30Days - $churned30Days;

        // Expiring in 7 days
        $expiringIn7Days = 0;
        if ($service !== 'hotspot') {
            $sevenDaysFromNow = $now->copy()->addDays(7);
            $expiringIn7Days = Subscription::where('tenant_id', $tenant->id)
                ->where('status', 'active')
                ->whereBetween('expires_at', [$now, $sevenDaysFromNow])
                ->count();
        }

        // Overdue invoices
        $overdueAmount = 0.0;
        $overdueCount = 0;
        if ($service !== 'hotspot') {
            $overdueInvoices = Invoice::where('tenant_id', $tenant->id)
                ->whereIn('status', ['unpaid', 'pending', 'overdue'])
                ->where('due_date', '<', $now)
                ->get(['amount']);

            $overdueAmount = (float) $overdueInvoices->sum('amount');
            $overdueCount = $overdueInvoices->count();
        }

        // 3. Trends & Rankings
        $paymentTrends = $this->revenueService->getPaymentsTrend($tenant, $service, $currentIntervals, $previousIntervals, $routerId);
        $topPackages = $this->revenueService->getTopPackages($tenant, $service, $periodStart, $periodEnd, $routerId, 6);
        $topCustomers = $this->revenueService->getTopCustomers($tenant, $service, $periodStart, $periodEnd, $routerId, 6);
        $revenueMix = $this->revenueService->getRevenueMix($tenant, $periodStart, $periodEnd, $routerId, $service);
        $paymentMethods = $this->revenueService->getPaymentMethods($tenant, $periodStart, $periodEnd, $routerId, $service);

        // 4. Network Telemetry
        $bandwidthDistribution = $this->telemetryService->getBandwidthDistribution($tenant, $periodStart, $periodEnd, $routerId, $service);
        $activeSessionsTrend = $this->telemetryService->getActiveSessionsTrend($tenant, $currentIntervals, $previousIntervals, $routerId, $service);
        $dataUsageTrend = $this->telemetryService->getDataUsageTrend($tenant, $currentIntervals, $previousIntervals, $routerId, $service);
        $topTalkers = $this->telemetryService->getTopTalkers($tenant, $periodStart, $periodEnd, $routerId, 10, $service);
        $trafficHeatmap = $this->telemetryService->getTrafficHeatmap($tenant, $periodStart, $periodEnd, $routerId, $service);
        $usageByPlan = $this->telemetryService->getUsageByPlan($tenant, $periodStart, $periodEnd, $routerId);

        // 5. MikroTik Performance Table
        $routerPerformance = $this->routerService->getPerformanceTable($tenant, $periodStart, $periodEnd);

        // 6. Router list for filter dropdown
        $routersList = Router::where('tenant_id', $tenant->id)
            ->select('id', 'name', 'status')
            ->get();

        // New subscribers trend
        $newSubsTrend = [];
        foreach ($currentIntervals as $intv) {
            $q = Customer::where('tenant_id', $tenant->id)
                ->whereBetween('created_at', [$intv['start'], $intv['end']]);
            if ($service === 'pppoe') {
                $q->where('connection_type', 'pppoe');
            } elseif ($service === 'hotspot') {
                $q->where('connection_type', 'hotspot');
            }
            $count = $q->count();
            $newSubsTrend[] = [
                'label' => $intv['label'],
                'full_label' => $intv['full_label'],
                'count' => $count,
            ];
        }

        $prevSubsQ = Customer::where('tenant_id', $tenant->id)
            ->whereBetween('created_at', [$prevStart, $prevEnd]);
        if ($service === 'pppoe') {
            $prevSubsQ->where('connection_type', 'pppoe');
        } elseif ($service === 'hotspot') {
            $prevSubsQ->where('connection_type', 'hotspot');
        }
        $prevSubsCount = $prevSubsQ->count();

        $currentSubsCount = array_sum(array_column($newSubsTrend, 'count'));
        $subsGrowthDelta = 0.0;
        if ($prevSubsCount > 0) {
            $subsGrowthDelta = round((($currentSubsCount - $prevSubsCount) / $prevSubsCount) * 100);
        } elseif ($currentSubsCount > 0) {
            $subsGrowthDelta = 100.0;
        }

        $payload = [
            'kpiSummary' => [
                'total_subscribers' => $totalSubscribers,
                'subscribers_subtext' => "{$totalPppoeSubs} PPPoE · {$totalHotspotSubs} Hotspot",
                'active_pppoe' => $activePppoe,
                'active_pppoe_subtext' => "{$onlineNow} online now",
                'mrr' => $commercialKpis['mrr'],
                'mrr_formatted' => $commercialKpis['mrr_formatted'],
                'arpu' => $commercialKpis['arpu'],
                'arpu_formatted' => $commercialKpis['arpu_formatted'],
                'arpu_subtext' => "ARPU {$commercialKpis['arpu_formatted']}",
                'revenue_this_month' => $commercialKpis['revenue_this_month'],
                'revenue_this_month_formatted' => $commercialKpis['revenue_this_month_formatted'],
                'revenue_pace_subtext' => "{$commercialKpis['projected_formatted']} · {$commercialKpis['pace_formatted']}",
                'new_30_days' => $new30Days,
                'new_30_days_subtext' => "gross additions",
                'churned_30_days' => $churned30Days,
                'churned_subtext' => "{$churnRate}% churn rate",
                'net_30_days' => ($net30Days >= 0 ? "+{$net30Days}" : (string) $net30Days),
                'net_30_days_subtext' => "new minus churned",
                'expiring_7_days' => $expiringIn7Days,
                'expiring_subtext' => "active, renew soon",
                'overdue_amount' => $overdueAmount,
                'overdue_formatted' => 'Ksh ' . number_format($overdueAmount),
                'overdue_subtext' => "{$overdueCount} invoices",
                'sessions_count' => $activeSessionsTrend['peak'],
                'data_transferred_gb' => $dataUsageTrend['total_current_gb'],
                'data_transferred_formatted' => $dataUsageTrend['total_current_formatted'],
                'data_download_formatted' => $bandwidthDistribution['download_formatted'] . ' down',
            ],
            'targets' => [
                'revenue' => [
                    'current' => round($currentMonthRevenue, 2),
                    'current_formatted' => 'Ksh ' . number_format($currentMonthRevenue),
                    'target' => $targetsData['target_revenue'],
                    'target_formatted' => 'Ksh ' . number_format($targetsData['target_revenue']),
                    'progress_pct' => $targetsData['target_revenue'] > 0 
                        ? min(100, round(($currentMonthRevenue / $targetsData['target_revenue']) * 100))
                        : 0,
                    'average_context' => "You averaged Ksh " . number_format($trailingAverages['avg_monthly_revenue']) . " a month {$trailingAverages['window_label']}.",
                    'month_label' => $now->format('F Y'),
                ],
                'subscribers' => [
                    'current' => $currentMonthNewSubscribers,
                    'target' => $targetsData['target_subscribers'],
                    'progress_pct' => $targetsData['target_subscribers'] > 0
                        ? min(100, round(($currentMonthNewSubscribers / $targetsData['target_subscribers']) * 100))
                        : 0,
                    'average_context' => "You averaged {$trailingAverages['avg_monthly_subscribers']} a month {$trailingAverages['window_label']}.",
                    'month_label' => $now->format('F Y'),
                ],
            ],
            'paymentTrends' => $paymentTrends,
            'topPackages' => $topPackages,
            'topCustomers' => $topCustomers,
            'revenueMix' => $revenueMix,
            'paymentMethods' => $paymentMethods,
            'subscribersBreakdown' => [
                'total' => $totalSubscribers,
                'hotspot' => $totalHotspotSubs,
                'pppoe' => $totalPppoeSubs,
                'new_trend' => $newSubsTrend,
                'growth_delta' => $subsGrowthDelta,
                'growth_formatted' => ($subsGrowthDelta >= 0 ? '▲ ' : '▼ ') . abs($subsGrowthDelta) . '%',
                'this_period_count' => $currentSubsCount,
                'prev_period_count' => $prevSubsCount,
            ],
            'networkTelemetry' => [
                'bandwidth' => $bandwidthDistribution,
                'sessions_trend' => $activeSessionsTrend,
                'data_trend' => $dataUsageTrend,
                'top_talkers' => $topTalkers,
                'traffic_heatmap' => $trafficHeatmap,
                'usage_by_plan' => $usageByPlan,
            ],
            'routerPerformance' => $routerPerformance,
            'routersList' => $routersList,
            'filters' => [
                'period' => $period,
                'service' => $service,
                'router_id' => $routerId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'period_label' => $periodStart->format('M j') . ' – ' . $periodEnd->format('M j, Y'),
                'updated_at' => $now->format('M j, Y, g:i A'),
            ],
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'timezone' => $timezone,
                'currency' => $tenant->currency ?: 'KES',
            ],
        ];

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                ...$payload,
            ]);
        }

        return Inertia::render('Insights/Index', $payload);
    }

    /**
     * Save target values for revenue and subscribers.
     */
    public function saveTargets(Request $request): JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        if (!$tenant) {
            return response()->json(['success' => false, 'message' => 'Unauthorized tenant'], 401);
        }

        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2040',
            'month' => 'required|integer|min:1|max:12',
            'target_revenue' => 'required|numeric|min:0',
            'target_subscribers' => 'required|integer|min:0',
        ]);

        $target = $this->targetService->saveTargets(
            $tenant,
            $validated['year'],
            $validated['month'],
            (float) $validated['target_revenue'],
            (int) $validated['target_subscribers']
        );

        return response()->json([
            'success' => true,
            'message' => 'Monthly targets updated successfully.',
            'target' => $target,
        ]);
    }

    /**
     * Export analytics/insights metrics as a downloadable CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $tenant = $this->resolveTenant($request);
        if (!$tenant) {
            abort(401);
        }

        $period = $request->query('period', 'monthly');
        $fileName = "insights-{$tenant->id}-{$period}-" . now()->format('Ymd-His') . ".csv";

        return response()->streamDownload(function () use ($tenant, $request) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Metric Category', 'Parameter', 'Value', 'Unit / Currency']);

            // Summary metrics
            $revenue = Payment::where('tenant_id', $tenant->id)->where('status', 'completed')->sum('amount');
            $subscribers = Customer::where('tenant_id', $tenant->id)->count();

            fputcsv($handle, ['Executive Summary', 'Total Gross Revenue', number_format($revenue, 2), 'KES']);
            fputcsv($handle, ['Executive Summary', 'Total Registered Subscribers', $subscribers, 'Accounts']);

            // Routers breakdown
            fputcsv($handle, []);
            fputcsv($handle, ['Router Performance', 'Router Name', 'Status', 'Active Subscribers']);
            $routers = Router::where('tenant_id', $tenant->id)->get();
            foreach ($routers as $r) {
                $subs = NetworkService::where('router_id', $r->id)->where('status', 'active')->count();
                fputcsv($handle, ['Router Performance', $r->name, $r->status, $subs]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Get top 50 packages for modal drawer.
     */
    public function topPackages(Request $request): JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        $timezone = $tenant->timezone ?? 'Africa/Nairobi';
        $now = Carbon::now($timezone);
        $service = in_array(strtolower($request->query('service')), ['all', 'hotspot', 'pppoe'])
            ? strtolower($request->query('service'))
            : 'all';
        $start = $request->filled('start_date') ? Carbon::parse($request->query('start_date'), $timezone)->startOfDay() : $now->copy()->startOfMonth();
        $end = $request->filled('end_date') ? Carbon::parse($request->query('end_date'), $timezone)->endOfDay() : $now->copy()->endOfMonth();

        $packages = $this->revenueService->getTopPackages($tenant, $service, $start, $end, null, 50);

        return response()->json([
            'success' => true,
            'packages' => $packages,
        ]);
    }

    /**
     * Get top 50 customers for modal drawer.
     */
    public function topCustomers(Request $request): JsonResponse
    {
        $tenant = $this->resolveTenant($request);
        $timezone = $tenant->timezone ?? 'Africa/Nairobi';
        $now = Carbon::now($timezone);
        $service = in_array(strtolower($request->query('service')), ['all', 'hotspot', 'pppoe'])
            ? strtolower($request->query('service'))
            : 'all';
        $start = $request->filled('start_date') ? Carbon::parse($request->query('start_date'), $timezone)->startOfDay() : $now->copy()->startOfMonth();
        $end = $request->filled('end_date') ? Carbon::parse($request->query('end_date'), $timezone)->endOfDay() : $now->copy()->endOfMonth();

        $customers = $this->revenueService->getTopCustomers($tenant, $service, $start, $end, null, 50);

        return response()->json([
            'success' => true,
            'customers' => $customers,
        ]);
    }

    /**
     * Resolve the active tenant context for the authenticated user.
     */
    protected function resolveTenant(Request $request): ?Tenant
    {
        $user = $request->user();
        $tenantId = $user?->current_tenant_id ?? $user?->tenant_id;

        if ($tenantId) {
            $tenant = Tenant::find($tenantId);
            if ($tenant) {
                return $tenant;
            }
        }

        if ($user) {
            $tenantUser = \App\Models\TenantUser::where('user_id', $user->id)->first();
            if ($tenantUser?->tenant_id) {
                $tenant = Tenant::find($tenantUser->tenant_id);
                if ($tenant) {
                    return $tenant;
                }
            }
        }

        return Tenant::first();
    }
}
