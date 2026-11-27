<?php

namespace App\Services\Analytics;

use App\Models\Customer;
use App\Models\Tenant;
use Carbon\Carbon;

class CustomerRetentionService
{
    /**
     * Compute retention analytics for a specific tenant, service mode, and period.
     *
     * @return array{
     *     service: string,
     *     period: string,
     *     timezone: string,
     *     definition: string,
     *     series: array<int, array{
     *         label: string,
     *         full_label: string,
     *         period_start: string,
     *         period_end: string,
     *         starting_cohort_count: int,
     *         retained_count: int,
     *         retention_rate: float|null,
     *         status: string,
     *         is_provisional: bool
     *     }>,
     *     summary: array{
     *         average_retention_rate: float|null,
     *         total_eligible_cohorts: int,
     *         total_retained: int,
     *         data_completeness: string
     *     }
     * }
     */
    public function getRetentionData(
        Tenant $tenant,
        string $service = 'hotspot',
        string $period = 'monthly',
        ?string $startDate = null,
        ?string $endDate = null
    ): array {
        $tz = $tenant->timezone ?: 'Africa/Nairobi';
        $intervals = DateWindowHelper::buildIntervals($period, $startDate, $endDate, $tz);

        $service = strtolower($service) === 'pppoe' ? 'pppoe' : 'hotspot';

        if ($service === 'pppoe') {
            return $this->calculatePppoeRetention($tenant, $intervals, $period, $tz);
        }

        return $this->calculateHotspotRetention($tenant, $intervals, $period, $tz);
    }

    /**
     * PPPoE Subscription Survival Retention:
     * Starting cohort: Unique subscribers with verified active broadband subscription coverage at period start.
     * Retained: Members of that starting cohort whose broadband subscription coverage remained active through period end.
     */
    protected function calculatePppoeRetention(Tenant $tenant, array $intervals, string $period, string $timezone): array
    {
        $series = [];
        $totalStarting = 0;
        $totalRetained = 0;
        $validRatePoints = 0;

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            // 1. Starting cohort: subscribers created on/before period start with valid broadband subscription covering wStart
            $startingCustomers = Customer::where('tenant_id', $tenant->id)
                ->whereIn('connection_type', ['pppoe', 'both'])
                ->where('created_at', '<=', $wStart)
                ->whereHas('subscriptions', function ($sq) use ($wStart) {
                    $sq->where('starts_at', '<=', $wStart)
                       ->where(function ($ssq) use ($wStart) {
                           $ssq->whereNull('expires_at')
                               ->orWhere('expires_at', '>=', $wStart);
                       })
                       ->whereNotIn('status', ['cancelled']);
                })
                ->pluck('id')
                ->unique()
                ->values()
                ->toArray();

            $startingCount = count($startingCustomers);

            if ($startingCount === 0) {
                $series[] = [
                    'label'                 => $interval['label'],
                    'full_label'            => $interval['full_label'],
                    'period_start'          => $wStart->toDateString(),
                    'period_end'            => $wEnd->toDateString(),
                    'starting_cohort_count' => 0,
                    'retained_count'        => 0,
                    'retention_rate'        => null,
                    'status'                => 'unavailable_no_cohort',
                    'is_provisional'        => $isProvisional,
                ];
                continue;
            }

            // 2. Retained: starting cohort members who maintained active broadband service coverage covering wEnd
            $retainedCount = Customer::where('tenant_id', $tenant->id)
                ->whereIn('id', $startingCustomers)
                ->where('status', '!=', 'terminated')
                ->whereHas('subscriptions', function ($sq) use ($wEnd) {
                    $sq->where('starts_at', '<=', $wEnd)
                       ->where(function ($ssq) use ($wEnd) {
                           $ssq->whereNull('expires_at')
                               ->orWhere('expires_at', '>=', $wEnd);
                       })
                       ->whereNotIn('status', ['cancelled']);
                })
                ->count();

            $retainedCount = min($retainedCount, $startingCount);
            $rate = round(($retainedCount / $startingCount) * 100, 1);

            $series[] = [
                'label'                 => $interval['label'],
                'full_label'            => $interval['full_label'],
                'period_start'          => $wStart->toDateString(),
                'period_end'            => $wEnd->toDateString(),
                'starting_cohort_count' => $startingCount,
                'retained_count'        => $retainedCount,
                'retention_rate'        => $rate,
                'status'                => $isProvisional ? 'provisional' : 'complete',
                'is_provisional'        => $isProvisional,
            ];

            if (!$isProvisional) {
                $totalStarting += $startingCount;
                $totalRetained += $retainedCount;
                $validRatePoints++;
            }
        }

        $overallRate = $totalStarting > 0 ? round(($totalRetained / $totalStarting) * 100, 1) : null;

        return [
            'service'    => 'pppoe',
            'period'     => $period,
            'timezone'   => $timezone,
            'definition' => 'PPPoE Cohort Retention: Percentage of subscribers active at the beginning of the period who maintained active broadband service through period end.',
            'series'     => $series,
            'summary'    => [
                'average_retention_rate' => $overallRate,
                'total_eligible_cohorts' => $totalStarting,
                'total_retained'         => $totalRetained,
                'data_completeness'      => $validRatePoints > 0 ? 'verified_historical' : 'insufficient_history',
            ],
        ];
    }

    /**
     * Hotspot Repurchase Retention:
     * Starting cohort: Unique identifiable purchasing accounts in the baseline window.
     * Retained: Members of that starting cohort who returned to make >= 1 purchase in the observation period.
     */
    protected function calculateHotspotRetention(Tenant $tenant, array $intervals, string $period, string $timezone): array
    {
        $series = [];
        $totalStarting = 0;
        $totalRetained = 0;
        $validRatePoints = 0;

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            // Define the cohort baseline window (immediately preceding cycle)
            $cohortStart = match ($period) {
                'daily'  => $wStart->copy()->subDay()->startOfDay(),
                'weekly' => $wStart->copy()->subWeek()->startOfWeek(),
                'year'   => $wStart->copy()->subYear()->startOfYear(),
                default  => $wStart->copy()->subMonth()->startOfMonth(),
            };
            $cohortEnd = match ($period) {
                'daily'  => $wStart->copy()->subDay()->endOfDay(),
                'weekly' => $wStart->copy()->subWeek()->endOfWeek(),
                'year'   => $wStart->copy()->subYear()->endOfYear(),
                default  => $wStart->copy()->subMonth()->endOfMonth(),
            };

            // 1. Identify distinct customer identities in the baseline cohort window
            $startingIdentities = AnalyticsIdentityHelper::getHotspotPurchaserIdentities($tenant->id, $cohortStart, $cohortEnd);
            $startingCount = count($startingIdentities);

            if ($startingCount === 0) {
                $series[] = [
                    'label'                 => $interval['label'],
                    'full_label'            => $interval['full_label'],
                    'period_start'          => $wStart->toDateString(),
                    'period_end'            => $wEnd->toDateString(),
                    'starting_cohort_count' => 0,
                    'retained_count'        => 0,
                    'retention_rate'        => null,
                    'status'                => 'unavailable_no_cohort',
                    'is_provisional'        => $isProvisional,
                ];
                continue;
            }

            // 2. Identify purchasers in the observation window, then intersect with starting cohort
            $returnIdentities = AnalyticsIdentityHelper::getHotspotPurchaserIdentities($tenant->id, $wStart, $wEnd);
            $retained = array_intersect($returnIdentities, $startingIdentities);
            $retainedCount = count($retained);
            $rate = round(($retainedCount / $startingCount) * 100, 1);

            $series[] = [
                'label'                 => $interval['label'],
                'full_label'            => $interval['full_label'],
                'period_start'          => $wStart->toDateString(),
                'period_end'            => $wEnd->toDateString(),
                'starting_cohort_count' => $startingCount,
                'retained_count'        => $retainedCount,
                'retention_rate'        => $rate,
                'status'                => $isProvisional ? 'provisional' : 'complete',
                'is_provisional'        => $isProvisional,
            ];

            if (!$isProvisional) {
                $totalStarting += $startingCount;
                $totalRetained += $retainedCount;
                $validRatePoints++;
            }
        }

        $overallRate = $totalStarting > 0 ? round(($totalRetained / $totalStarting) * 100, 1) : null;

        return [
            'service'    => 'hotspot',
            'period'     => $period,
            'timezone'   => $timezone,
            'definition' => 'Hotspot Repurchase Retention: Percentage of unique identifiable purchasing customers from the baseline cohort window who returned to make a qualifying purchase during the observation period.',
            'series'     => $series,
            'summary'    => [
                'average_retention_rate' => $overallRate,
                'total_eligible_cohorts' => $totalStarting,
                'total_retained'         => $totalRetained,
                'data_completeness'      => $validRatePoints > 0 ? 'verified_historical' : 'insufficient_history',
            ],
        ];
    }
}
