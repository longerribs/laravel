<?php

namespace App\Services\Insights;

use App\Models\Customer;
use App\Models\InsightsTarget;
use App\Models\Payment;
use App\Models\Tenant;
use Carbon\Carbon;

class InsightsTargetService
{
    /**
     * Get the targets for a given tenant, year, and month.
     */
    public function getTargets(Tenant $tenant, int $year, int $month): array
    {
        $target = InsightsTarget::where('tenant_id', $tenant->id)
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        return [
            'target_revenue' => $target ? (float) $target->target_revenue : 0.0,
            'target_subscribers' => $target ? (int) $target->target_subscribers : 0,
            'is_configured' => $target !== null && ($target->target_revenue > 0 || $target->target_subscribers > 0),
        ];
    }

    /**
     * Save or update the target for a given tenant, year, and month.
     */
    public function saveTargets(Tenant $tenant, int $year, int $month, float $targetRevenue, int $targetSubscribers): InsightsTarget
    {
        return InsightsTarget::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'year' => $year,
                'month' => $month,
            ],
            [
                'target_revenue' => max(0, $targetRevenue),
                'target_subscribers' => max(0, $targetSubscribers),
            ]
        );
    }

    /**
     * Compute trailing 3-month averages for revenue and new subscriber additions.
     */
    public function getTrailing3MonthAverages(Tenant $tenant, Carbon $currentDate): array
    {
        // 3 preceding months excluding current month
        $startWindow = $currentDate->copy()->subMonths(3)->startOfMonth();
        $endWindow = $currentDate->copy()->subMonth()->endOfMonth();

        // Historical revenue average across 3 months
        $total3MonthRevenue = (float) Payment::where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->whereBetween('paid_at', [$startWindow, $endWindow])
            ->sum('amount');

        $avgRevenue = round($total3MonthRevenue / 3, 2);

        // Historical new subscribers additions average across 3 months
        $total3MonthSubscribers = (int) Customer::where('tenant_id', $tenant->id)
            ->whereBetween('created_at', [$startWindow, $endWindow])
            ->count();

        $avgSubscribers = (int) round($total3MonthSubscribers / 3);

        return [
            'avg_monthly_revenue' => $avgRevenue,
            'avg_monthly_subscribers' => $avgSubscribers,
            'window_label' => 'over the last 3 months',
        ];
    }
}
