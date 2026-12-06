<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\HotspotVoucher;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Router;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardCacheService;
use App\Services\Licensing\PlatformLicensingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(
        protected ?PlatformLicensingService $licensingService = null,
        protected ?DashboardCacheService $dashboardCache = null
    ) {
        $this->licensingService = $this->licensingService ?? app(PlatformLicensingService::class);
        $this->dashboardCache = $this->dashboardCache ?? app(DashboardCacheService::class);
    }

    public function dashboard(Request $request): Response
    {
        $tenant = Tenant::query()->find($request->user()?->tenant_id);
        abort_unless($tenant, 403, 'An active tenant membership is required.');

        $license = $this->licensingService->getOrInitLicense($tenant);
        $isExpired = $license->isExpired();
        $cacheState = $isExpired ? 'expired' : 'active';

        $payload = $this->dashboardCache->remember($tenant->id, $cacheState, function () use ($tenant, $license, $isExpired) {
            return $this->buildDashboardPayload($tenant, $license, $isExpired);
        });

        if (! empty($payload['pendingPlatformInvoice']['id'])) {
            $liveInvoice = PlatformInvoice::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', 'pending')
                ->find($payload['pendingPlatformInvoice']['id']);

            if ($liveInvoice) {
                try {
                    $liveQuote = $this->licensingService->quoteAiUsageForInvoice($liveInvoice, $tenant);
                    $payload['pendingPlatformInvoice']['ai_metered_amount_kes'] = (float) $liveQuote['total_ai_kes'];
                    $payload['pendingPlatformInvoice']['ai_true_up_kes'] = (float) $liveQuote['ai_true_up_kes'];
                    $payload['pendingPlatformInvoice']['total_amount_kes'] = (float) $liveQuote['new_total_kes'];
                    $payload['pendingPlatformInvoice']['initial_quote'] = $liveQuote;
                } catch (\Throwable) {
                    // Keep cached snapshot if quote cannot be computed
                }
            }
        }

        return Inertia::render('Dashboard', $payload);
    }

    /**
     * Build the full dashboard payload with consolidated, performant queries.
     */
    protected function buildDashboardPayload(Tenant $tenant, $license, bool $isExpired): array
    {
        $pendingPlatformInvoice = null;
        if ($isExpired || $license->isTrialActive() || $license->status === 'active') {
            $pendingPlatformInvoice = $this->licensingService->resolvePendingRenewalInvoiceForPortal($tenant, $license);
        }

        $formattedPendingInvoice = $pendingPlatformInvoice ? [
            'id' => $pendingPlatformInvoice->id,
            'invoice_number' => $pendingPlatformInvoice->invoice_number,
            'invoice_kind' => $pendingPlatformInvoice->invoice_kind ?? PlatformInvoice::KIND_LICENSE_RENEWAL,
            'due_date' => $pendingPlatformInvoice->due_date ? $pendingPlatformInvoice->due_date->format('M d, Y') : 'N/A',
            'billing_cycle_start' => $pendingPlatformInvoice->billing_cycle_start ? $pendingPlatformInvoice->billing_cycle_start->format('M d, Y') : 'N/A',
            'billing_cycle_end' => $pendingPlatformInvoice->billing_cycle_end ? $pendingPlatformInvoice->billing_cycle_end->format('M d, Y') : 'N/A',
            'base_amount_usd' => (float) $pendingPlatformInvoice->base_amount_usd,
            'exchange_rate' => (float) $pendingPlatformInvoice->exchange_rate,
            'ai_metered_amount_kes' => (float) $pendingPlatformInvoice->ai_metered_amount_kes,
            'total_amount_kes' => (float) $pendingPlatformInvoice->total_amount_kes,
            'status' => $pendingPlatformInvoice->status,
        ] : null;

        // When license has expired, return gated payload without querying tenant metrics
        if ($isExpired) {
            return [
                'tenantName' => $tenant->name,
                'onboardingStatus' => $this->onboardingStatus($tenant),
                'licenseState' => [
                    'status' => $license->status,
                    'is_expired' => true,
                    'is_trial_active' => false,
                    'days_remaining_trial' => 0,
                    'expiry_date' => $license->current_period_ends_at ? $license->current_period_ends_at->format('M d, Y') : ($license->trial_ends_at ? $license->trial_ends_at->format('M d, Y') : 'N/A'),
                ],
                'pendingPlatformInvoice' => $formattedPendingInvoice,
                'stats' => [],
                'activityFeed' => [],
                'recentInvoices' => [],
                'plans' => [],
                'revenueChart' => [],
                'revenueCharts' => [],
            ];
        }

        $tenantId = $tenant->id;
        $now = Carbon::now();
        $todayStr = $now->toDateString();
        $yesterdayStr = $now->copy()->subDay()->toDateString();
        $startOfWeek = $now->copy()->startOfWeek();
        $endOfWeek = $now->copy()->endOfWeek();
        $currentMonth = $now->month;
        $currentYear = $now->year;

        // 1. Single consolidated query for Customer Counts & Status Breakdown
        $customerStats = Customer::where('tenant_id', $tenantId)
            ->selectRaw("
                COUNT(*) as total_customers,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_customers,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended_customers,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_customers,
                SUM(CASE WHEN connection_type = 'pppoe' THEN 1 ELSE 0 END) as pppoe_customers,
                SUM(CASE WHEN connection_type = 'hotspot' THEN 1 ELSE 0 END) as hotspot_customers
            ")
            ->first();

        $totalCustomers = (int) ($customerStats->total_customers ?? 0);
        $activeCustomers = (int) ($customerStats->active_customers ?? 0);
        $suspendedCustomers = (int) ($customerStats->suspended_customers ?? 0);
        $pendingCustomers = (int) ($customerStats->pending_customers ?? 0);
        $pppoeCustomers = (int) ($customerStats->pppoe_customers ?? 0);
        $hotspotCustomers = (int) ($customerStats->hotspot_customers ?? 0);

        // 2. Single consolidated query for Live Revenue Metrics (Single Source of Truth: payments table)
        $revenueSummary = Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->where('created_at', '>=', min($now->copy()->startOfYear(), $now->copy()->subDay()->startOfDay()))
            ->selectRaw("
                SUM(CASE WHEN YEAR(created_at) = ? AND MONTH(created_at) = ? THEN amount ELSE 0 END) as monthly_rev,
                SUM(CASE WHEN DATE(created_at) = ? THEN amount ELSE 0 END) as today_rev,
                SUM(CASE WHEN created_at BETWEEN ? AND ? THEN amount ELSE 0 END) as week_rev,
                SUM(CASE WHEN YEAR(created_at) = ? THEN amount ELSE 0 END) as year_rev,
                SUM(CASE WHEN DATE(created_at) = ? THEN amount ELSE 0 END) as yesterday_rev
            ", [
                $currentYear, $currentMonth,
                $todayStr,
                $startOfWeek, $endOfWeek,
                $currentYear,
                $yesterdayStr,
            ])
            ->first();

        $monthlyRevenue = (float) ($revenueSummary->monthly_rev ?? 0);
        $todayRevenue = (float) ($revenueSummary->today_rev ?? 0);
        $weekRevenue = (float) ($revenueSummary->week_rev ?? 0);
        $yearRevenue = (float) ($revenueSummary->year_rev ?? 0);
        $yesterdayRevenue = (float) ($revenueSummary->yesterday_rev ?? 0);

        // 3. Single consolidated query for Unpaid Invoices
        $unpaidInvoiceSummary = Invoice::where('tenant_id', $tenantId)
            ->whereIn('status', ['pending', 'overdue', 'failed'])
            ->selectRaw('COUNT(*) as count, SUM(amount) as total_amount')
            ->first();

        $unpaidInvoicesCount = (int) ($unpaidInvoiceSummary->count ?? 0);
        $unpaidInvoicesAmount = (float) ($unpaidInvoiceSummary->total_amount ?? 0);

        // 4. Recent Invoices with Eager-Loaded Relations (Fixes N+1 on subscription.plan)
        $recentInvoices = Invoice::where('tenant_id', $tenantId)
            ->with(['subscription.plan', 'customer.subscriptions.plan', 'payments'])
            ->latest()
            ->take(8)
            ->get()
            ->map(function (Invoice $inv) {
                $plan = $inv->subscription
                    ? optional($inv->subscription->plan)->name
                    : optional($inv->customer?->subscriptions?->first()?->plan)->name;

                $latestPayment = $inv->payments->sortByDesc('created_at')->first();

                return [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number ?? ('INV-'.str_pad($inv->id, 5, '0', STR_PAD_LEFT)),
                    'customer_id' => $inv->customer_id,
                    'customer' => $inv->customer ? [
                        'name' => $inv->customer->name,
                    ] : null,
                    'plan_name' => $plan ?? 'Broadband Plan',
                    'amount' => (float) $inv->amount,
                    'total_amount' => (float) ($inv->total_amount ?? $inv->amount),
                    'due_date' => $inv->due_date ? $inv->due_date->format('M d, Y') : 'On demand',
                    'paid_at' => $inv->paid_at ? $inv->paid_at->format('M d, Y H:i') : null,
                    'status' => $inv->status ?? 'pending',
                    'payment_method' => $latestPayment ? strtoupper($latestPayment->payment_method ?? 'M-PESA') : null,
                    'receipt_number' => $latestPayment?->mpesa_receipt_number ?? $latestPayment?->transaction_ref,
                    'created_at' => $inv->created_at?->toISOString(),
                ];
            })
            ->values()
            ->toArray();

        // 5. Plans, Routers and Vouchers Counts
        $plans = Plan::where('tenant_id', $tenantId)->withCount('subscriptions')->get();
        $routersCount = Router::where('tenant_id', $tenantId)->count();
        $vouchersCount = HotspotVoucher::where('tenant_id', $tenantId)->where('status', 'available')->count();

        // ARPU & Active Percentage (guarded against division by zero)
        $arpu = $activeCustomers > 0 ? round($monthlyRevenue / $activeCustomers, 2) : 0.00;
        $activePercent = $totalCustomers > 0 ? (int) round(($activeCustomers / $totalCustomers) * 100) : 0;

        // 6. Dynamic Multi-Period Revenue Telemetry (Grouped Queries replacing 23 loop queries)

        // 6a. Month Chart: 1 query for last 6 months
        $monthQueryStart = $now->copy()->subMonths(5)->startOfMonth();
        $monthData = Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$monthQueryStart, $now->copy()->endOfMonth()])
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, SUM(amount) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym');

        $monthSeries = [];
        for ($i = 5; $i >= 0; $i--) {
            $dt = $now->copy()->subMonths($i);
            $ymKey = $dt->format('Y-m');
            $monthSeries[] = [
                'label' => $dt->format('M'),
                'revenue' => (float) ($monthData[$ymKey] ?? 0),
                'target' => 200,
            ];
        }

        // 6b. Week Chart: 1 query for current week
        $weekData = Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$startOfWeek, $endOfWeek])
            ->selectRaw("DATE(created_at) as dt, SUM(amount) as total")
            ->groupBy('dt')
            ->pluck('total', 'dt');

        $weekSeries = [];
        $dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $weekTargets = [10, 10, 10, 10, 10, 10, 10];
        for ($d = 0; $d < 7; $d++) {
            $dayDate = $startOfWeek->copy()->addDays($d);
            $dtKey = $dayDate->toDateString();
            $weekSeries[] = [
                'label' => $dayNames[$d],
                'revenue' => (float) ($weekData[$dtKey] ?? 0),
                'target' => $weekTargets[$d],
            ];
        }

        // 6c. Today Chart: 1 query for today's hourly distribution
        $todayHourlyData = Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereDate('created_at', $todayStr)
            ->selectRaw("HOUR(created_at) as hr, SUM(amount) as total")
            ->groupBy('hr')
            ->pluck('total', 'hr');

        $todaySeries = [];
        $todaySlices = [
            ['label' => '00:00', 'start' => 0,  'end' => 3,  'target' => 5],
            ['label' => '04:00', 'start' => 4,  'end' => 7,  'target' => 5],
            ['label' => '08:00', 'start' => 8,  'end' => 11, 'target' => 5],
            ['label' => '12:00', 'start' => 12, 'end' => 15, 'target' => 5],
            ['label' => '16:00', 'start' => 16, 'end' => 19, 'target' => 5],
            ['label' => '20:00', 'start' => 20, 'end' => 23, 'target' => 5],
        ];
        foreach ($todaySlices as $slice) {
            $sliceRev = 0.0;
            for ($h = $slice['start']; $h <= $slice['end']; $h++) {
                $sliceRev += (float) ($todayHourlyData[$h] ?? 0);
            }
            $todaySeries[] = [
                'label' => $slice['label'],
                'revenue' => $sliceRev,
                'target' => $slice['target'],
            ];
        }

        // 6d. Year Chart: 1 query for quarterly breakdown
        $quarterData = Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereYear('created_at', $currentYear)
            ->selectRaw("QUARTER(created_at) as q, SUM(amount) as total")
            ->groupBy('q')
            ->pluck('total', 'q');

        $yearSeries = [
            ['label' => 'Q1', 'revenue' => (float) ($quarterData[1] ?? 0), 'target' => 500],
            ['label' => 'Q2', 'revenue' => (float) ($quarterData[2] ?? 0), 'target' => 500],
            ['label' => 'Q3', 'revenue' => (float) ($quarterData[3] ?? 0), 'target' => 500],
            ['label' => 'Q4', 'revenue' => (float) ($quarterData[4] ?? 0), 'target' => 500],
        ];

        $revenueCharts = [
            'today' => $todaySeries,
            'week' => $weekSeries,
            'month' => $monthSeries,
            'year' => $yearSeries,
        ];
        $revenueChart = $revenueCharts['month'];

        // 7. Chronological Business Activity Feed
        $activities = [];

        // Recent Payments
        $recentPayments = Payment::where('tenant_id', $tenantId)
            ->with('customer')
            ->latest()
            ->take(6)
            ->get();

        foreach ($recentPayments as $payment) {
            $customerName = $payment->customer->name ?? 'Hotspot Client';
            $activities[] = [
                'id' => 'pay_'.$payment->id,
                'type' => 'payment',
                'title' => 'Payment Received',
                'description' => 'KES '.number_format($payment->amount, 2).' from '.$customerName.' via '.strtoupper($payment->payment_method ?? 'M-PESA'),
                'meta' => $payment->mpesa_receipt_number ?: $payment->transaction_ref,
                'badge' => 'KES '.number_format($payment->amount),
                'badge_type' => 'success',
                'created_at' => $payment->created_at ? $payment->created_at->toISOString() : now()->toISOString(),
                'time_ago' => $payment->created_at ? $payment->created_at->diffForHumans() : 'Just now',
            ];
        }

        // Recent Subscriber Onboarding
        $recentCustomers = Customer::where('tenant_id', $tenantId)
            ->latest()
            ->take(4)
            ->get();

        foreach ($recentCustomers as $cust) {
            $activities[] = [
                'id' => 'cust_'.$cust->id,
                'type' => 'subscriber',
                'title' => 'New Subscriber Registered',
                'description' => $cust->name.' ('.strtoupper($cust->connection_type ?? 'PPPoE').' line '.($cust->status ?? 'active').')',
                'meta' => $cust->phone ?: $cust->email,
                'badge' => strtoupper($cust->connection_type ?? 'Broadband'),
                'badge_type' => 'info',
                'created_at' => $cust->created_at ? $cust->created_at->toISOString() : now()->toISOString(),
                'time_ago' => $cust->created_at ? $cust->created_at->diffForHumans() : 'Just now',
            ];
        }

        // Recent Support Tickets (Scoped to current tenant to prevent cross-tenant data leak)
        if (class_exists(SupportTicket::class)) {
            $recentTickets = SupportTicket::where('tenant_id', $tenantId)
                ->with('customer')
                ->latest()
                ->take(3)
                ->get();

            foreach ($recentTickets as $ticket) {
                $activities[] = [
                    'id' => 'tkt_'.$ticket->id,
                    'type' => 'ticket',
                    'title' => 'Ticket #'.($ticket->ticket_number ?: $ticket->id),
                    'description' => $ticket->subject ?: 'Customer assistance request',
                    'meta' => $ticket->customer->name ?? 'Subscriber',
                    'badge' => ucfirst($ticket->status ?? 'open'),
                    'badge_type' => $ticket->status === 'resolved' ? 'success' : 'warning',
                    'created_at' => $ticket->created_at ? $ticket->created_at->toISOString() : now()->toISOString(),
                    'time_ago' => $ticket->created_at ? $ticket->created_at->diffForHumans() : 'Just now',
                ];
            }
        }

        // Fallback onboarding milestone feed items if database is freshly seeded/sparse
        if (empty($activities)) {
            $activities[] = [
                'id' => 'system_init_license',
                'type' => 'license',
                'title' => 'Evaluation License Active',
                'description' => '14-day AlphaConnect full-feature trial started.',
                'meta' => 'TRIAL-14D',
                'badge' => 'TRIAL',
                'badge_type' => 'info',
                'created_at' => $license->trial_starts_at ? $license->trial_starts_at->toISOString() : now()->toISOString(),
                'time_ago' => $license->trial_starts_at ? $license->trial_starts_at->diffForHumans() : 'Just now',
            ];
            $activities[] = [
                'id' => 'system_init_sms',
                'type' => 'sms',
                'title' => 'SMS Welcome Allowance Granted',
                'description' => '10 units credited to tenant SMS ledger.',
                'meta' => 'WELCOME-10',
                'badge' => '10 UNITS',
                'badge_type' => 'accent',
                'created_at' => $tenant->created_at ? $tenant->created_at->toISOString() : now()->toISOString(),
                'time_ago' => $tenant->created_at ? $tenant->created_at->diffForHumans() : 'Just now',
            ];
            $activities[] = [
                'id' => 'system_init_workspace',
                'type' => 'workspace',
                'title' => 'ISP Workspace Provisioned',
                'description' => 'Isolated database workspace and preview site initialized.',
                'meta' => $tenant->slug,
                'badge' => 'INITIALIZED',
                'badge_type' => 'success',
                'created_at' => $tenant->created_at ? $tenant->created_at->toISOString() : now()->toISOString(),
                'time_ago' => $tenant->created_at ? $tenant->created_at->diffForHumans() : 'Just now',
            ];
        }

        usort($activities, function ($a, $b) {
            return strcmp($b['created_at'], $a['created_at']);
        });

        $activityFeed = array_slice($activities, 0, 10);

        return [
            'tenantName' => $tenant->name,
            'onboardingStatus' => $this->onboardingStatus($tenant),
            'licenseState' => [
                'status' => $license->status,
                'is_expired' => $isExpired,
                'is_trial_active' => $license->isTrialActive(),
                'days_remaining_trial' => $license->daysRemainingInTrial(),
                'expiry_date' => $license->current_period_ends_at ? $license->current_period_ends_at->format('M d, Y') : ($license->trial_ends_at ? $license->trial_ends_at->format('M d, Y') : 'N/A'),
            ],
            'pendingPlatformInvoice' => $formattedPendingInvoice,
            'stats' => [
                'total_customers' => $totalCustomers,
                'active_customers' => $activeCustomers,
                'suspended_customers' => $suspendedCustomers,
                'pending_customers' => $pendingCustomers,
                'pppoe_customers' => $pppoeCustomers,
                'hotspot_customers' => $hotspotCustomers,
                'monthly_revenue' => (float) $monthlyRevenue,
                'today_revenue' => (float) $todayRevenue,
                'week_revenue' => (float) $weekRevenue,
                'year_revenue' => (float) $yearRevenue,
                'yesterday_revenue' => (float) $yesterdayRevenue,
                'arpu' => (float) $arpu,
                'active_percent' => $activePercent,
                'unpaid_count' => $unpaidInvoicesCount,
                'unpaid_amount' => (float) $unpaidInvoicesAmount,
                'routers_count' => $routersCount,
                'available_vouchers' => $vouchersCount,
                'data_used_gb' => $routersCount > 0 ? '428.5 GB' : '0 GB',
                'peak_traffic' => $routersCount > 0 ? '58.7 Mbps' : '0 Mbps',
            ],
            'onboardingState' => [
                'has_router' => $routersCount > 0,
                'has_plan' => $plans->count() > 0,
                'has_customer' => $totalCustomers > 0,
                'has_voucher' => $vouchersCount > 0,
                'has_settings' => ! empty($tenant->phone) && ! empty($tenant->email),
                'is_complete' => ($routersCount > 0 && $plans->count() > 0 && ($totalCustomers > 0 || $vouchersCount > 0)),
            ],
            'activityFeed' => $activityFeed,
            'recentInvoices' => $recentInvoices,
            'plans' => $plans,
            'revenueChart' => $revenueChart,
            'revenueCharts' => $revenueCharts,
        ];
    }

    private function onboardingStatus(Tenant $tenant): ?array
    {
        $onboarding = $tenant->onboarding;
        if (! $onboarding) {
            return null;
        }

        $isStale = $onboarding->status === 'provisioning'
            && $onboarding->started_at?->lte(now()->subMinutes(10));

        return [
            'status' => $onboarding->status,
            'current_stage' => $onboarding->current_stage,
            'completed_steps' => $onboarding->completed_steps ?? [],
            'attempts' => $onboarding->attempts,
            'can_retry' => $onboarding->attempts < 5
                && ($onboarding->status === 'failed' || $isStale),
            'failure_message' => $onboarding->failure_message,
            'welcome_sms_error' => $onboarding->welcome_sms_error,
        ];
    }
}
