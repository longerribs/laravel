<?php

namespace App\Services\Analytics;

use App\Models\Customer;
use App\Models\Tenant;
use Carbon\Carbon;

class CustomerGrowthService
{
    /**
     * Compute customer growth analytics and population movements for a tenant.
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
     *         opening_population: int,
     *         closing_population: int,
     *         net_additions: int,
     *         new_acquisitions: int,
     *         reactivations: int,
     *         churned_count: int,
     *         growth_rate: float|null,
     *         status: string,
     *         is_provisional: bool,
     *         reconciliation: array{
     *             expected_closing: int,
     *             is_reconciled: bool,
     *             unaccounted_variance: int
     *         }
     *     }>,
     *     summary: array{
     *         net_period_growth: int,
     *         overall_growth_rate: float|null,
     *         total_new_acquisitions: int,
     *         total_reactivations: int,
     *         total_churned: int,
     *         current_active_base: int
     *     }
     * }
     */
    public function getGrowthData(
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
            return $this->calculatePppoeGrowth($tenant, $intervals, $period, $tz);
        }

        return $this->calculateHotspotGrowth($tenant, $intervals, $period, $tz);
    }

    /**
     * PPPoE Subscriber Growth & Independent Population Reconciliation.
     */
    protected function calculatePppoeGrowth(Tenant $tenant, array $intervals, string $period, string $timezone): array
    {
        $series = [];
        $totalNew = 0;
        $totalReactivated = 0;
        $totalChurned = 0;

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            // 1. Opening Active Population (at wStart)
            $openingCustomerIds = Customer::where('tenant_id', $tenant->id)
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

            $openingPopulation = count($openingCustomerIds);

            // 2. Closing Active Population (at wEnd)
            $closingCustomerIds = Customer::where('tenant_id', $tenant->id)
                ->whereIn('connection_type', ['pppoe', 'both'])
                ->where('created_at', '<=', $wEnd)
                ->where('status', '!=', 'terminated')
                ->whereHas('subscriptions', function ($sq) use ($wEnd) {
                    $sq->where('starts_at', '<=', $wEnd)
                       ->where(function ($ssq) use ($wEnd) {
                           $ssq->whereNull('expires_at')
                               ->orWhere('expires_at', '>=', $wEnd);
                       })
                       ->whereNotIn('status', ['cancelled']);
                })
                ->pluck('id')
                ->unique()
                ->values()
                ->toArray();

            $closingPopulation = count($closingCustomerIds);

            // 3. New Acquisitions: First subscription start in [wStart, wEnd] with no prior subscriptions before wStart
            $newAcquisitionIds = Customer::where('tenant_id', $tenant->id)
                ->whereIn('connection_type', ['pppoe', 'both'])
                ->whereIn('id', $closingCustomerIds)
                ->whereDoesntHave('subscriptions', function ($sq) use ($wStart) {
                    $sq->where('starts_at', '<', $wStart);
                })
                ->pluck('id')
                ->unique()
                ->values()
                ->toArray();

            $newAcquisitions = count($newAcquisitionIds);

            // 4. Reactivations: Active at wEnd, was NOT active at wStart, and had historical subscriptions prior to wStart
            $reactivationIds = array_values(array_diff(
                array_diff($closingCustomerIds, $openingCustomerIds),
                $newAcquisitionIds
            ));
            $reactivations = count($reactivationIds);

            // 5. Churned: Active at wStart, but lost active subscription coverage at wEnd
            $churnedIds = array_values(array_diff($openingCustomerIds, $closingCustomerIds));
            $churnedCount = count($churnedIds);

            // Net additions calculated directly
            $netAdditions = $closingPopulation - $openingPopulation;

            // Mathematical Growth Rate:
            // When opening population is 0, growth rate is null (marked 'new_customer_base' or 'zero_base')
            $growthRate = null;
            $status = 'normal';
            if ($openingPopulation > 0) {
                $growthRate = round(($netAdditions / $openingPopulation) * 100, 1);
            } elseif ($netAdditions > 0) {
                $status = 'new_customer_base';
            } else {
                $status = 'zero_base';
            }

            // True Independent Reconciliation check: opening + new + reactivations - churn
            $expectedClosing = $openingPopulation + $newAcquisitions + $reactivations - $churnedCount;
            $variance = $closingPopulation - $expectedClosing;

            $series[] = [
                'label'              => $interval['label'],
                'full_label'         => $interval['full_label'],
                'period_start'       => $wStart->toDateString(),
                'period_end'         => $wEnd->toDateString(),
                'opening_population' => $openingPopulation,
                'closing_population' => $closingPopulation,
                'net_additions'      => $netAdditions,
                'new_acquisitions'   => $newAcquisitions,
                'reactivations'      => $reactivations,
                'churned_count'      => $churnedCount,
                'growth_rate'        => $growthRate,
                'status'             => $isProvisional ? 'provisional' : $status,
                'is_provisional'     => $isProvisional,
                'reconciliation'     => [
                    'expected_closing'     => $expectedClosing,
                    'is_reconciled'        => $variance === 0,
                    'unaccounted_variance' => $variance,
                ],
            ];

            if (!$isProvisional) {
                $totalNew += $newAcquisitions;
                $totalReactivated += $reactivations;
                $totalChurned += $churnedCount;
            }
        }

        $firstOpening = $series[0]['opening_population'] ?? 0;
        $lastClosing = end($series)['closing_population'] ?? 0;
        $overallNet = $lastClosing - $firstOpening;
        $overallGrowthRate = $firstOpening > 0 ? round(($overallNet / $firstOpening) * 100, 1) : null;

        return [
            'service'    => 'pppoe',
            'period'     => $period,
            'timezone'   => $timezone,
            'definition' => 'PPPoE Customer Growth: Net change in active broadband subscribers between period boundaries. Growth rate = (Closing − Opening) / Opening × 100.',
            'series'     => $series,
            'summary'    => [
                'net_period_growth'      => $overallNet,
                'overall_growth_rate'    => $overallGrowthRate,
                'total_new_acquisitions' => $totalNew,
                'total_reactivations'    => $totalReactivated,
                'total_churned'          => $totalChurned,
                'current_active_base'    => $lastClosing,
            ],
        ];
    }

    /**
     * Hotspot Customer Growth & Independent Population Reconciliation.
     * Inactivity threshold: 60 days inactivity window defines active user base.
     */
    protected function calculateHotspotGrowth(Tenant $tenant, array $intervals, string $period, string $timezone): array
    {
        $inactivityDays = 60;
        $series = [];
        $totalNew = 0;
        $totalReactivated = 0;
        $totalChurned = 0;

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            // Boundary 1: Opening Active Population (unique purchasers in the 60 days prior to wStart)
            $openCutoff = $wStart->copy()->subDays($inactivityDays);
            $openingIdentities = AnalyticsIdentityHelper::getHotspotPurchaserIdentities($tenant->id, $openCutoff, $wStart);
            $openingPopulation = count($openingIdentities);

            // Boundary 2: Closing Active Population (unique purchasers in the 60 days prior to wEnd)
            $closeCutoff = $wEnd->copy()->subDays($inactivityDays);
            $closingIdentities = AnalyticsIdentityHelper::getHotspotPurchaserIdentities($tenant->id, $closeCutoff, $wEnd);
            $closingPopulation = count($closingIdentities);

            // Boundary 3: Period Purchasers & Historical Prior Purchasers
            $periodPurchasers = AnalyticsIdentityHelper::getHotspotPurchaserIdentities($tenant->id, $wStart, $wEnd);
            $historicalPriorPurchasers = AnalyticsIdentityHelper::getHotspotPurchaserIdentities(
                $tenant->id,
                Carbon::createFromTimestamp(0),
                $wStart->copy()->subSecond()
            );

            // Boundary 4: New Customers: Made their first qualifying purchase EVER within [wStart, wEnd]
            $newCustomers = array_values(array_diff($periodPurchasers, $historicalPriorPurchasers));
            $newCount = count($newCustomers);

            // Boundary 5: Reactivations: Purchased in [wStart, wEnd], were NOT active in [wStart - 60d, wStart], but DID exist historically
            $inactiveAtStart = array_values(array_diff($historicalPriorPurchasers, $openingIdentities));
            $reactivatedCustomers = array_values(array_intersect($periodPurchasers, $inactiveAtStart));
            $reactivationsCount = count($reactivatedCustomers);

            // Boundary 6: Churned: Active at wStart, but exceeded 60-day threshold without purchasing during the window
            $churnedIdentities = array_values(array_diff($openingIdentities, $closingIdentities));
            $churnedCount = count($churnedIdentities);

            $netAdditions = $closingPopulation - $openingPopulation;

            $growthRate = null;
            $status = 'normal';
            if ($openingPopulation > 0) {
                $growthRate = round(($netAdditions / $openingPopulation) * 100, 1);
            } elseif ($netAdditions > 0) {
                $status = 'new_customer_base';
            } else {
                $status = 'zero_base';
            }

            // Independent reconciliation calculation
            $expectedClosing = $openingPopulation + $newCount + $reactivationsCount - $churnedCount;
            $variance = $closingPopulation - $expectedClosing;

            $series[] = [
                'label'              => $interval['label'],
                'full_label'         => $interval['full_label'],
                'period_start'       => $wStart->toDateString(),
                'period_end'         => $wEnd->toDateString(),
                'opening_population' => $openingPopulation,
                'closing_population' => $closingPopulation,
                'net_additions'      => $netAdditions,
                'new_acquisitions'   => $newCount,
                'reactivations'      => $reactivationsCount,
                'churned_count'      => $churnedCount,
                'growth_rate'        => $growthRate,
                'status'             => $isProvisional ? 'provisional' : $status,
                'is_provisional'     => $isProvisional,
                'reconciliation'     => [
                    'expected_closing'     => $expectedClosing,
                    'is_reconciled'        => $variance === 0,
                    'unaccounted_variance' => $variance,
                ],
            ];

            if (!$isProvisional) {
                $totalNew += $newCount;
                $totalReactivated += $reactivationsCount;
                $totalChurned += $churnedCount;
            }
        }

        $firstOpening = $series[0]['opening_population'] ?? 0;
        $lastClosing = end($series)['closing_population'] ?? 0;
        $overallNet = $lastClosing - $firstOpening;
        $overallGrowthRate = $firstOpening > 0 ? round(($overallNet / $firstOpening) * 100, 1) : null;

        return [
            'service'    => 'hotspot',
            'period'     => $period,
            'timezone'   => $timezone,
            'definition' => "Hotspot Customer Growth: Net expansion in unique active purchasing customers (60-day activity window). Growth rate = (Closing − Opening) / Opening × 100.",
            'series'     => $series,
            'summary'    => [
                'net_period_growth'      => $overallNet,
                'overall_growth_rate'    => $overallGrowthRate,
                'total_new_acquisitions' => $totalNew,
                'total_reactivations'    => $totalReactivated,
                'total_churned'          => $totalChurned,
                'current_active_base'    => $lastClosing,
            ],
        ];
    }
}
