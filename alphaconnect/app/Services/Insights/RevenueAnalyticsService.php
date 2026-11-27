<?php

namespace App\Services\Insights;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TransActionKe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RevenueAnalyticsService
{
    /**
     * Compute Payments Trend dual-series comparison (Current Period vs Previous Period).
     */
    public function getPaymentsTrend(
        Tenant $tenant,
        string $service,
        array $currentIntervals,
        array $previousIntervals,
        ?int $routerId = null
    ): array {
        $currentSeries = [];
        $previousSeries = [];
        $totalCurrent = 0.0;
        $totalPrevious = 0.0;

        foreach ($currentIntervals as $idx => $interval) {
            $amount = $this->queryRevenueInWindow($tenant, $service, $interval['start'], $interval['end'], $routerId);
            $totalCurrent += $amount;
            $currentSeries[] = [
                'label' => $interval['label'],
                'full_label' => $interval['full_label'],
                'amount' => round($amount, 2),
            ];
        }

        foreach ($previousIntervals as $idx => $interval) {
            $amount = $this->queryRevenueInWindow($tenant, $service, $interval['start'], $interval['end'], $routerId);
            $totalPrevious += $amount;
            $previousSeries[] = [
                'label' => $interval['label'],
                'full_label' => $interval['full_label'],
                'amount' => round($amount, 2),
            ];
        }

        $growthDelta = 0.0;
        if ($totalPrevious > 0) {
            $growthDelta = round((($totalCurrent - $totalPrevious) / $totalPrevious) * 100, 1);
        } elseif ($totalCurrent > 0) {
            $growthDelta = 100.0;
        }

        return [
            'current' => $currentSeries,
            'previous' => $previousSeries,
            'total_current' => round($totalCurrent, 2),
            'total_previous' => round($totalPrevious, 2),
            'growth_delta' => $growthDelta,
            'growth_direction' => $growthDelta >= 0 ? 'up' : 'down',
        ];
    }

    /**
     * Get ranked top packages by revenue and subscriber count.
     */
    public function getTopPackages(
        Tenant $tenant,
        string $service = 'all',
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?int $routerId = null,
        int $limit = 6
    ): array {
        $start = $start ?? Carbon::now()->startOfMonth();
        $end = $end ?? Carbon::now()->endOfMonth();

        // Hotspot plan transactions
        $hotspotStats = collect();
        if ($service === 'all' || $service === 'hotspot') {
            $hotspotQuery = TransActionKe::query()
                ->join('plans', 'trans_actions_ke.plan_id', '=', 'plans.id')
                ->where('trans_actions_ke.tenant_id', $tenant->id)
                ->where('trans_actions_ke.status', 'completed')
                ->whereBetween('trans_actions_ke.trans_time', [$start, $end]);

            if ($routerId) {
                $hotspotQuery->where('trans_actions_ke.router_id', $routerId);
            }

            $hotspotStats = $hotspotQuery
                ->select(
                    'plans.id as plan_id',
                    'plans.name as plan_name',
                    DB::raw('COUNT(trans_actions_ke.id) as tx_count'),
                    DB::raw('COUNT(DISTINCT trans_actions_ke.customer_id) as sub_count'),
                    DB::raw('SUM(trans_actions_ke.trans_amount) as total_revenue')
                )
                ->groupBy('plans.id', 'plans.name')
                ->get();
        }

        // PPPoE plan payments
        $pppoeStats = collect();
        if ($service === 'all' || $service === 'pppoe') {
            $pppoeQuery = Payment::query()
                ->join('invoices', 'payments.invoice_id', '=', 'invoices.id')
                ->join('subscriptions', 'invoices.customer_id', '=', 'subscriptions.customer_id')
                ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
                ->where('payments.tenant_id', $tenant->id)
                ->where('payments.status', 'completed')
                ->whereBetween('payments.paid_at', [$start, $end]);

            if ($routerId) {
                $pppoeQuery->join('network_services', 'subscriptions.id', '=', 'network_services.subscription_id')
                    ->where('network_services.router_id', $routerId);
            }

            $pppoeStats = $pppoeQuery
                ->select(
                    'plans.id as plan_id',
                    'plans.name as plan_name',
                    DB::raw('COUNT(payments.id) as tx_count'),
                    DB::raw('COUNT(DISTINCT payments.customer_id) as sub_count'),
                    DB::raw('SUM(payments.amount) as total_revenue')
                )
                ->groupBy('plans.id', 'plans.name')
                ->get();
        }

        // Combine and consolidate by plan_id
        $consolidated = [];
        foreach ($hotspotStats as $item) {
            $consolidated[$item->plan_id] = [
                'plan_id' => $item->plan_id,
                'name' => $item->plan_name ?: 'Unnamed Plan',
                'revenue' => (float) $item->total_revenue,
                'sub_count' => (int) $item->sub_count,
            ];
        }

        foreach ($pppoeStats as $item) {
            if (isset($consolidated[$item->plan_id])) {
                $consolidated[$item->plan_id]['revenue'] += (float) $item->total_revenue;
                $consolidated[$item->plan_id]['sub_count'] += (int) $item->sub_count;
            } else {
                $consolidated[$item->plan_id] = [
                    'plan_id' => $item->plan_id,
                    'name' => $item->plan_name ?: 'Unnamed Plan',
                    'revenue' => (float) $item->total_revenue,
                    'sub_count' => (int) $item->sub_count,
                ];
            }
        }

        uasort($consolidated, fn($a, $b) => $b['revenue'] <=> $a['revenue']);

        $maxRevenue = !empty($consolidated) ? max(array_column($consolidated, 'revenue')) : 1;
        if ($maxRevenue <= 0) $maxRevenue = 1;

        $ranked = [];
        $rank = 1;
        foreach (array_slice($consolidated, 0, $limit) as $item) {
            $fillPct = round(($item['revenue'] / $maxRevenue) * 100);
            $ranked[] = [
                'rank' => $rank++,
                'name' => $item['name'],
                'revenue' => round($item['revenue'], 2),
                'revenue_formatted' => 'Ksh ' . number_format($item['revenue']),
                'sub_count' => $item['sub_count'],
                'sub_label' => $item['sub_count'] . ' subs',
                'percentage' => $fillPct,
            ];
        }

        return $ranked;
    }

    /**
     * Get top-paying customers rank list.
     */
    public function getTopCustomers(
        Tenant $tenant,
        string $service = 'all',
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?int $routerId = null,
        int $limit = 6
    ): array {
        $start = $start ?? Carbon::now()->startOfMonth();
        $end = $end ?? Carbon::now()->endOfMonth();

        $customerSpends = [];

        // PPPoE Customer Payments
        if ($service === 'all' || $service === 'pppoe') {
            $query = Payment::query()
                ->join('customers', 'payments.customer_id', '=', 'customers.id')
                ->where('payments.tenant_id', $tenant->id)
                ->where('payments.status', 'completed')
                ->whereBetween('payments.paid_at', [$start, $end]);

            if ($routerId) {
                $query->leftJoin('network_services', 'customers.id', '=', 'network_services.customer_id')
                    ->where('network_services.router_id', $routerId);
            }

            $pppoeResults = $query
                ->select(
                    'customers.id as customer_id',
                    'customers.name as customer_name',
                    'customers.username as customer_username',
                    'customers.phone as customer_phone',
                    'customers.account_number',
                    DB::raw('COUNT(payments.id) as payment_count'),
                    DB::raw('SUM(payments.amount) as total_spent')
                )
                ->groupBy('customers.id', 'customers.name', 'customers.username', 'customers.phone', 'customers.account_number')
                ->get();

            foreach ($pppoeResults as $item) {
                $displayName = $item->customer_username 
                    ?: ($item->customer_name ?: ($item->customer_phone ?: $item->account_number));
                $customerSpends[$item->customer_id] = [
                    'customer_id' => $item->customer_id,
                    'name' => $displayName,
                    'spent' => (float) $item->total_spent,
                    'payment_count' => (int) $item->payment_count,
                ];
            }
        }

        // Hotspot Customer Transactions
        if ($service === 'all' || $service === 'hotspot') {
            $hotspotQuery = TransActionKe::query()
                ->join('customers', 'trans_actions_ke.customer_id', '=', 'customers.id')
                ->where('trans_actions_ke.tenant_id', $tenant->id)
                ->where('trans_actions_ke.status', 'completed')
                ->whereBetween('trans_actions_ke.trans_time', [$start, $end]);

            if ($routerId) {
                $hotspotQuery->where('trans_actions_ke.router_id', $routerId);
            }

            $hotspotResults = $hotspotQuery
                ->select(
                    'customers.id as customer_id',
                    'customers.name as customer_name',
                    'customers.username as customer_username',
                    'customers.phone as customer_phone',
                    'customers.account_number',
                    DB::raw('COUNT(trans_actions_ke.id) as payment_count'),
                    DB::raw('SUM(trans_actions_ke.trans_amount) as total_spent')
                )
                ->groupBy('customers.id', 'customers.name', 'customers.username', 'customers.phone', 'customers.account_number')
                ->get();

            foreach ($hotspotResults as $item) {
                $displayName = $item->customer_username 
                    ?: ($item->customer_name ?: ($item->customer_phone ?: $item->account_number));
                if (isset($customerSpends[$item->customer_id])) {
                    $customerSpends[$item->customer_id]['spent'] += (float) $item->total_spent;
                    $customerSpends[$item->customer_id]['payment_count'] += (int) $item->payment_count;
                } else {
                    $customerSpends[$item->customer_id] = [
                        'customer_id' => $item->customer_id,
                        'name' => $displayName,
                        'spent' => (float) $item->total_spent,
                        'payment_count' => (int) $item->payment_count,
                    ];
                }
            }
        }

        uasort($customerSpends, fn($a, $b) => $b['spent'] <=> $a['spent']);
        $topList = array_slice($customerSpends, 0, $limit);

        $maxSpent = !empty($topList) ? max(array_column($topList, 'spent')) : 1.0;
        if ($maxSpent <= 0) $maxSpent = 1.0;

        $ranked = [];
        $rank = 1;
        foreach ($topList as $item) {
            $spent = (float) $item['spent'];
            $fillPct = round(($spent / $maxSpent) * 100);

            $ranked[] = [
                'rank' => '#' . $rank++,
                'customer_id' => $item['customer_id'],
                'name' => $item['name'],
                'spent' => round($spent, 2),
                'spent_formatted' => 'Ksh ' . number_format($spent),
                'payments_count' => (int) $item['payment_count'],
                'payments_label' => $item['payment_count'] . ' payments',
                'percentage' => $fillPct,
            ];
        }

        return $ranked;
    }

    /**
     * Compute Revenue Mix (Hotspot vs PPPoE breakdown).
     */
    public function getRevenueMix(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null,
        string $service = 'all'
    ): array {
        // Hotspot payments
        $hotspotRevenue = 0.0;
        $hotspotCount = 0;
        if ($service === 'all' || $service === 'hotspot') {
            $hotspotQuery = TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$start, $end]);

            if ($routerId) {
                $hotspotQuery->where('router_id', $routerId);
            }

            $hotspotRevenue = (float) $hotspotQuery->sum('trans_amount');
            $hotspotCount = (int) $hotspotQuery->count();
        }

        // PPPoE payments
        $pppoeRevenue = 0.0;
        $pppoeCount = 0;
        if ($service === 'all' || $service === 'pppoe') {
            $pppoeQuery = Payment::query()
                ->join('invoices', 'payments.invoice_id', '=', 'invoices.id')
                ->where('payments.tenant_id', $tenant->id)
                ->where('payments.status', 'completed')
                ->whereBetween('payments.paid_at', [$start, $end]);

            if ($routerId) {
                $pppoeQuery->join('network_services', 'invoices.customer_id', '=', 'network_services.customer_id')
                    ->where('network_services.router_id', $routerId);
            }

            $pppoeRevenue = (float) $pppoeQuery->sum('payments.amount');
            $pppoeCount = (int) $pppoeQuery->count();
        }

        $totalRevenue = $hotspotRevenue + $pppoeRevenue;
        $hotspotPct = $totalRevenue > 0 ? round(($hotspotRevenue / $totalRevenue) * 100) : 0;
        $pppoePct = $totalRevenue > 0 ? (100 - $hotspotPct) : 0;

        $hotspotAvg = $hotspotCount > 0 ? round($hotspotRevenue / $hotspotCount) : 0;
        $pppoeAvg = $pppoeCount > 0 ? round($pppoeRevenue / $pppoeCount) : 0;

        return [
            'total_revenue' => round($totalRevenue, 2),
            'total_revenue_formatted' => 'Ksh ' . number_format($totalRevenue),
            'hotspot' => [
                'revenue' => round($hotspotRevenue, 2),
                'percentage' => $hotspotPct,
                'count' => $hotspotCount,
                'avg_ticket' => $hotspotAvg,
                'subtext' => "{$hotspotPct}% · {$hotspotCount} payments · Ksh {$hotspotAvg} avg",
            ],
            'pppoe' => [
                'revenue' => round($pppoeRevenue, 2),
                'percentage' => $pppoePct,
                'count' => $pppoeCount,
                'avg_ticket' => $pppoeAvg,
                'subtext' => "{$pppoePct}% · {$pppoeCount} payments · Ksh {$pppoeAvg} avg",
            ],
        ];
    }

    /**
     * Compute Payment Methods distribution (Mobile Money vs Voucher vs Other).
     */
    public function getPaymentMethods(
        Tenant $tenant,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null,
        string $service = 'all'
    ): array {
        $mobileMoney = 0.0;
        $mobileCount = 0;
        $voucher = 0.0;
        $voucherCount = 0;
        $other = 0.0;
        $otherCount = 0;

        // PPPoE Payments
        if ($service === 'all' || $service === 'pppoe') {
            $query = Payment::where('payments.tenant_id', $tenant->id)
                ->where('payments.status', 'completed')
                ->whereBetween('payments.paid_at', [$start, $end]);

            if ($routerId) {
                $query->join('network_services', 'payments.customer_id', '=', 'network_services.customer_id')
                    ->where('network_services.router_id', $routerId);
            }

            $payments = $query->get(['payments.amount', 'payments.payment_method']);
            foreach ($payments as $p) {
                $amt = (float) $p->amount;
                $method = strtolower($p->payment_method ?? '');

                if (str_contains($method, 'mpesa') || str_contains($method, 'mobile') || str_contains($method, 'm-pesa') || empty($method)) {
                    $mobileMoney += $amt;
                    $mobileCount++;
                } elseif (str_contains($method, 'voucher')) {
                    $voucher += $amt;
                    $voucherCount++;
                } else {
                    $other += $amt;
                    $otherCount++;
                }
            }
        }

        // Hotspot Payments (TransActionKe are mobile money / M-Pesa transactions)
        if ($service === 'all' || $service === 'hotspot') {
            $hotspotQuery = TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$start, $end]);

            if ($routerId) {
                $hotspotQuery->where('router_id', $routerId);
            }

            $hotspotTotal = (float) $hotspotQuery->sum('trans_amount');
            $hotspotCount = (int) $hotspotQuery->count();
            $mobileMoney += $hotspotTotal;
            $mobileCount += $hotspotCount;
        }

        $total = $mobileMoney + $voucher + $other;
        $mobilePct = $total > 0 ? round(($mobileMoney / $total) * 100) : 0;
        $voucherPct = $total > 0 ? round(($voucher / $total) * 100) : 0;
        $otherPct = $total > 0 ? (100 - $mobilePct - $voucherPct) : 0;

        return [
            'total' => round($total, 2),
            'mobile_money' => [
                'amount' => round($mobileMoney, 2),
                'percentage' => $mobilePct,
                'count' => $mobileCount,
                'subtext' => "{$mobilePct}% · {$mobileCount} payments",
            ],
            'voucher' => [
                'amount' => round($voucher, 2),
                'percentage' => $voucherPct,
                'count' => $voucherCount,
                'subtext' => "{$voucherPct}% · {$voucherCount} payments",
            ],
            'other' => [
                'amount' => round($other, 2),
                'percentage' => $otherPct,
                'count' => $otherCount,
                'subtext' => "{$otherPct}% · {$otherCount} payments",
            ],
        ];
    }

    /**
     * Compute Executive Commercial KPIs (MRR, ARPU, Revenue, Pace).
     */
    public function getCommercialKpis(
        Tenant $tenant,
        string $service = 'all',
        Carbon $start = null,
        Carbon $end = null,
        ?int $routerId = null
    ): array {
        $now = Carbon::now($tenant->timezone ?? 'Africa/Nairobi');
        $start = $start ?? $now->copy()->startOfMonth();
        $end = $end ?? $now->copy()->endOfMonth();

        // Revenue in selected period
        $revenue = $this->queryRevenueInWindow($tenant, $service, $start, $end, $routerId);

        // MRR (Monthly Recurring Revenue from active recurring PPPoE subscriptions)
        $mrr = 0.0;
        if ($service === 'all' || $service === 'pppoe') {
            $mrrQuery = Subscription::query()
                ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
                ->where('subscriptions.tenant_id', $tenant->id)
                ->where('subscriptions.status', 'active');

            if ($routerId) {
                $mrrQuery->join('network_services', 'subscriptions.id', '=', 'network_services.subscription_id')
                    ->where('network_services.router_id', $routerId);
            }

            $mrr = (float) $mrrQuery->sum('plans.price');
        }

        // Distinct paying customers count
        $payingCustomersList = [];
        if ($service === 'all' || $service === 'pppoe') {
            $pppoePayers = Payment::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('paid_at', [$start, $end])
                ->pluck('customer_id')
                ->toArray();
            $payingCustomersList = array_merge($payingCustomersList, $pppoePayers);
        }

        if ($service === 'all' || $service === 'hotspot') {
            $hotspotPayers = TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$start, $end])
                ->pluck('customer_id')
                ->toArray();
            $payingCustomersList = array_merge($payingCustomersList, $hotspotPayers);
        }

        $payingCustomersCount = count(array_unique(array_filter($payingCustomersList)));
        $arpu = $payingCustomersCount > 0 ? round($revenue / $payingCustomersCount) : 0;

        // Current Month Revenue & Pace Projection
        $monthStart = $now->copy()->startOfMonth();
        $revenueThisMonth = $this->queryRevenueInWindow($tenant, $service, $monthStart, $now, $routerId);

        $daysElapsed = max(1, $now->day);
        $totalDaysInMonth = $now->daysInMonth;
        $projectedMonthRevenue = round(($revenueThisMonth / $daysElapsed) * $totalDaysInMonth);

        // Last month revenue for pace comparison
        $lastMonthStart = $now->copy()->subMonth()->startOfMonth();
        $lastMonthEnd = $now->copy()->subMonth()->endOfMonth();
        $revenueLastMonth = $this->queryRevenueInWindow($tenant, $service, $lastMonthStart, $lastMonthEnd, $routerId);

        $pacePct = 0;
        if ($revenueLastMonth > 0) {
            $pacePct = round((($projectedMonthRevenue - $revenueLastMonth) / $revenueLastMonth) * 100);
        } elseif ($projectedMonthRevenue > 0) {
            $pacePct = 100;
        }

        // Total payments count in selected window
        $paymentCount = 0;
        if ($service === 'all' || $service === 'pppoe') {
            $paymentCount += Payment::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('paid_at', [$start, $end])
                ->count();
        }
        if ($service === 'all' || $service === 'hotspot') {
            $paymentCount += TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$start, $end])
                ->count();
        }

        return [
            'revenue' => round($revenue, 2),
            'revenue_formatted' => 'Ksh ' . number_format($revenue),
            'mrr' => round($mrr, 2),
            'mrr_formatted' => 'KES ' . number_format($mrr),
            'arpu' => $arpu,
            'arpu_formatted' => 'Ksh ' . number_format($arpu),
            'arpu_subtext' => "last 30 days, per paying subscriber",
            'revenue_this_month' => round($revenueThisMonth, 2),
            'revenue_this_month_formatted' => 'KES ' . number_format($revenueThisMonth),
            'projected_month_revenue' => $projectedMonthRevenue,
            'projected_formatted' => '≈ KES ' . number_format($projectedMonthRevenue) . ' projected',
            'pace_pct' => $pacePct,
            'pace_direction' => $pacePct >= 0 ? 'up' : 'down',
            'pace_formatted' => ($pacePct >= 0 ? '▲ ' : '▼ ') . abs($pacePct) . '% pace vs last mo',
            'payment_count' => $paymentCount,
        ];
    }

    /**
     * Helper to query revenue across payments and hotspot transactions within a window.
     */
    protected function queryRevenueInWindow(
        Tenant $tenant,
        string $service,
        Carbon $start,
        Carbon $end,
        ?int $routerId = null
    ): float {
        $total = 0.0;

        if ($service === 'all' || $service === 'pppoe') {
            $pppoeQuery = Payment::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('paid_at', [$start, $end]);

            if ($routerId) {
                $pppoeQuery->whereExists(function ($q) use ($routerId) {
                    $q->select(DB::raw(1))
                        ->from('network_services')
                        ->whereColumn('network_services.customer_id', 'payments.customer_id')
                        ->where('network_services.router_id', $routerId);
                });
            }

            $total += (float) $pppoeQuery->sum('amount');
        }

        if ($service === 'all' || $service === 'hotspot') {
            $hotspotQuery = TransActionKe::where('tenant_id', $tenant->id)
                ->where('status', 'completed')
                ->whereBetween('trans_time', [$start, $end]);

            if ($routerId) {
                $hotspotQuery->where('router_id', $routerId);
            }

            $total += (float) $hotspotQuery->sum('trans_amount');
        }

        return $total;
    }
}
