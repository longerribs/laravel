<?php

namespace App\Services\Packages;

use App\Models\Plan;
use App\Models\TransActionKe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Computes deterministic commercial package metrics and auto-tags
 * (BEST SELLER, POPULAR, BEST VALUE) based on actual 30-day transaction history.
 */
class PackageMetricService
{
    /**
     * Compute and enrich an iterable collection of packages with dynamic tags and monthly sales stats.
     *
     * @param iterable|Collection $packages
     * @param int|null $tenantId
     * @return Collection
     */
    public function enrichPackages(iterable $packages, ?int $tenantId = null): Collection
    {
        $packagesCol = $packages instanceof Collection ? $packages : collect($packages);
        if ($packagesCol->isEmpty()) {
            return $packagesCol;
        }

        $tenantId = $tenantId ?: $packagesCol->first()->tenant_id ?? null;
        $stats = $this->calculateTenantMetrics($tenantId);

        return $packagesCol->map(function ($plan) use ($stats) {
            $planId = is_array($plan) ? ($plan['id'] ?? null) : $plan->id;
            $planStats = $stats['by_plan'][$planId] ?? [
                'tag' => null,
                'sold_count' => 0,
                'revenue' => 0.0,
                'percent_of_tab' => 0,
                'repeat_rate' => 0.0,
            ];

            if (is_array($plan)) {
                $plan['auto_tag'] = $planStats['tag'];
                $plan['sold_this_month'] = $planStats['sold_count'];
                $plan['revenue_this_month'] = $planStats['revenue'];
                $plan['percent_of_tab'] = $planStats['percent_of_tab'];
                $plan['shared_users'] = $plan['shared_users'] ?? 1;
                $plan['shared_users_label'] = ($plan['shared_users'] ?? 1) > 1 ? ($plan['shared_users'] . ' Devices') : '1 Device';
                return $plan;
            }

            $plan->auto_tag = $planStats['tag'];
            $plan->sold_this_month = $planStats['sold_count'];
            $plan->revenue_this_month = $planStats['revenue'];
            $plan->percent_of_tab = $planStats['percent_of_tab'];
            return $plan;
        });
    }

    /**
     * Get computed metrics and tag for a single package.
     *
     * @param Plan|mixed $plan
     * @param int|null $tenantId
     * @return array
     */
    public function getMetricsForPackage($plan, ?int $tenantId = null): array
    {
        $planId = is_array($plan) ? ($plan['id'] ?? null) : ($plan->id ?? null);
        $tenantId = $tenantId ?: (is_array($plan) ? ($plan['tenant_id'] ?? null) : ($plan->tenant_id ?? null));

        $stats = $this->calculateTenantMetrics($tenantId);
        $planStats = $stats['by_plan'][$planId] ?? null;

        if (!$planStats) {
            return [
                'tag' => null,
                'sales_this_month' => 0,
                'revenue_this_month' => 0.0,
                'percent_of_tab' => 0,
                'repeat_rate' => 0.0,
            ];
        }

        return [
            'tag' => $planStats['tag'] ?? null,
            'sales_this_month' => $planStats['sold_count'] ?? 0,
            'revenue_this_month' => $planStats['revenue'] ?? 0.0,
            'percent_of_tab' => $planStats['percent_of_tab'] ?? 0,
            'repeat_rate' => $planStats['repeat_rate'] ?? 0.0,
        ];
    }


    /**
     * Calculate all metrics for a tenant over a 30-day sliding window.
     * Results are cached for 15 minutes to guarantee sub-millisecond portal rendering.
     */
    public function calculateTenantMetrics(?int $tenantId): array
    {
        $cacheKey = 'package_metrics_tenant_' . ($tenantId ?? 'all');

        return Cache::remember($cacheKey, Carbon::now()->addMinutes(15), function () use ($tenantId) {
            $startDate = Carbon::now()->subDays(30);

            // Fetch completed transactions in the last 30 days
            $txQuery = TransActionKe::query()
                ->where('status', 'completed')
                ->where('created_at', '>=', $startDate)
                ->whereNotNull('plan_id');

            if ($tenantId) {
                $txQuery->where('tenant_id', $tenantId);
            }

            $transactions = $txQuery->select([
                'plan_id',
                'msisdn',
                'trans_amount',
                'created_at',
            ])->get();

            $totalRevenue = (float) $transactions->sum('trans_amount');
            $totalSalesCount = $transactions->count();

            // Group by plan_id
            $grouped = $transactions->groupBy('plan_id');
            $plans = Plan::when($tenantId, fn($q) => $q->where('tenant_id', $tenantId))->get()->keyBy('id');

            $planMetrics = [];
            $bestSellerCandidate = null;
            $highestSoldCount = 0;

            $popularCandidates = [];
            $valueScores = [];

            foreach ($plans as $id => $plan) {
                $planTxs = $grouped->get($id, collect());
                $soldCount = $planTxs->count();
                $revenue = (float) $planTxs->sum('trans_amount');
                $uniqueUsers = $planTxs->pluck('msisdn')->filter()->unique()->count();
                $repeatRate = $soldCount > 0 ? (float) (($soldCount - $uniqueUsers) / $soldCount) : 0.0;
                $percentOfTab = $totalRevenue > 0 ? (int) round(($revenue / $totalRevenue) * 100) : 0;

                // Value metric calculation:
                // (duration_hours / price) * (1 + repeat_rate)
                $hours = (float) ($plan->duration_hours ?: 24);
                $price = max(1.0, (float) $plan->price);
                $valueScore = ($hours / $price) * (1.0 + $repeatRate);

                $planMetrics[$id] = [
                    'plan_id' => $id,
                    'tag' => null,
                    'sold_count' => $soldCount,
                    'revenue' => $revenue,
                    'unique_users' => $uniqueUsers,
                    'repeat_rate' => $repeatRate,
                    'percent_of_tab' => $percentOfTab,
                    'value_score' => $valueScore,
                ];

                if ($soldCount >= 2 && $soldCount > $highestSoldCount) {
                    $highestSoldCount = $soldCount;
                    $bestSellerCandidate = $id;
                }

                if ($soldCount >= 1) {
                    $popularCandidates[$id] = $soldCount;
                    $valueScores[$id] = $valueScore;
                }
            }

            // Assign BEST SELLER
            if ($bestSellerCandidate && isset($planMetrics[$bestSellerCandidate])) {
                $planMetrics[$bestSellerCandidate]['tag'] = 'BEST SELLER';
                unset($popularCandidates[$bestSellerCandidate]);
                unset($valueScores[$bestSellerCandidate]);
            }

            // Assign BEST VALUE (highest value score with at least 1 purchase)
            if (!empty($valueScores)) {
                arsort($valueScores);
                $bestValueId = array_key_first($valueScores);
                if ($bestValueId && isset($planMetrics[$bestValueId])) {
                    $planMetrics[$bestValueId]['tag'] = 'BEST VALUE';
                    unset($popularCandidates[$bestValueId]);
                }
            }

            // Assign POPULAR (highest remaining velocity)
            if (!empty($popularCandidates)) {
                arsort($popularCandidates);
                $popularId = array_key_first($popularCandidates);
                if ($popularId && isset($planMetrics[$popularId])) {
                    $planMetrics[$popularId]['tag'] = 'POPULAR';
                }
            }

            return [
                'total_revenue' => $totalRevenue,
                'total_sales_count' => $totalSalesCount,
                'by_plan' => $planMetrics,
            ];
        });
    }

    /**
     * Clear metric cache for a tenant.
     */
    public function clearCache(?int $tenantId = null): void
    {
        Cache::forget('package_metrics_tenant_' . ($tenantId ?? 'all'));
    }
}
