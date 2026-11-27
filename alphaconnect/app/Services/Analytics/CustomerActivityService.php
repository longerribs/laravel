<?php

namespace App\Services\Analytics;

use App\Models\Customer;
use App\Models\Tenant;
use App\Models\TransActionKe;
use Carbon\Carbon;

class CustomerActivityService
{
    /**
     * Compute customer activity and acquisition breakdown for a tenant.
     *
     * @return array{
     *     service: string,
     *     period: string,
     *     timezone: string,
     *     definition: string,
     *     identity_definition: string,
     *     series: array<int, array{
     *         label: string,
     *         full_label: string,
     *         period_start: string,
     *         period_end: string,
     *         active_count: int,
     *         new_count: int,
     *         returning_count: int,
     *         reactivated_count: int,
     *         breakdown_reconciled: bool,
     *         status: string,
     *         is_provisional: bool
     *     }>,
     *     summary: array{
     *         peak_active_count: int,
     *         total_new_acquisitions: int,
     *         total_reactivations: int,
     *         current_active: int,
     *         data_completeness: string
     *     }
     * }
     */
    public function getActivityData(
        Tenant $tenant,
        string $service = 'hotspot',
        string $period = 'monthly',
        ?string $startDate = null,
        ?string $endDate = null,
        int $inactivityDays = 60
    ): array {
        $tz = $tenant->timezone ?: 'Africa/Nairobi';
        $intervals = DateWindowHelper::buildIntervals($period, $startDate, $endDate, $tz);

        $service = strtolower($service) === 'pppoe' ? 'pppoe' : 'hotspot';

        if ($service === 'pppoe') {
            return $this->calculatePppoeActivity($tenant, $intervals, $period, $tz);
        }

        return $this->calculateHotspotActivity($tenant, $intervals, $period, $tz, $inactivityDays);
    }

    /**
     * Hotspot Activity & Acquisition Breakdown:
     * - Active: Unique identifiable customer accounts making >= 1 qualifying purchase in [wStart, wEnd].
     * - New: Identities making their first-ever purchase in history during [wStart, wEnd].
     * - Reactivated: Identities with prior history whose last purchase before wStart was > 60d ago.
     * - Returning/Existing: Active identities whose prior purchase before wStart was <= 60d ago.
     * Disjoint partition: Active = New + Returning + Reactivated.
     */
    protected function calculateHotspotActivity(
        Tenant $tenant,
        array $intervals,
        string $period,
        string $timezone,
        int $inactivityDays = 60
    ): array {
        $series = [];
        $totalNew = 0;
        $totalReactivated = 0;
        $peakActive = 0;
        $currentActive = 0;
        $validPoints = 0;

        $phoneMap = AnalyticsIdentityHelper::getTenantPhoneMap($tenant->id);

        // Fetch completed transactions for this tenant
        $transactions = TransActionKe::where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->where('trans_amount', '>', 0)
            ->select(['customer_id', 'msisdn', 'trans_time', 'created_at'])
            ->get();

        // Map identity timestamps
        $identityTimestamps = [];
        foreach ($transactions as $tx) {
            $key = AnalyticsIdentityHelper::resolveIdentityKey(
                $tenant->id,
                $tx->customer_id ? (int) $tx->customer_id : null,
                $tx->msisdn,
                $phoneMap
            );
            if (!$key) {
                continue;
            }
            $time = $tx->trans_time ? Carbon::parse($tx->trans_time, $timezone) : Carbon::parse($tx->created_at, $timezone);
            $identityTimestamps[$key][] = $time;
        }

        foreach ($identityTimestamps as $key => $times) {
            usort($times, fn ($a, $b) => $a->timestamp <=> $b->timestamp);
            $identityTimestamps[$key] = $times;
        }

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            $thresholdDate = $wStart->copy()->subDays($inactivityDays);

            $activeInPeriod = [];
            $newInPeriod = [];
            $reactivatedInPeriod = [];
            $returningInPeriod = [];

            foreach ($identityTimestamps as $key => $times) {
                // Check if bought in this interval
                $hasPurchaseInInterval = false;
                foreach ($times as $t) {
                    if ($t->between($wStart, $wEnd)) {
                        $hasPurchaseInInterval = true;
                        break;
                    }
                }

                if (!$hasPurchaseInInterval) {
                    continue;
                }

                $activeInPeriod[] = $key;

                // Check prior purchases before wStart
                $firstEver = $times[0];
                if ($firstEver->greaterThanOrEqualTo($wStart)) {
                    // First ever purchase in history occurred in this interval
                    $newInPeriod[] = $key;
                } else {
                    // Has history prior to wStart. Find the last purchase prior to wStart
                    $lastPrior = null;
                    foreach ($times as $t) {
                        if ($t->lessThan($wStart)) {
                            $lastPrior = $t;
                        } else {
                            break;
                        }
                    }

                    if ($lastPrior && $lastPrior->lessThan($thresholdDate)) {
                        // Inactivity gap exceeded 60 days before returning
                        $reactivatedInPeriod[] = $key;
                    } else {
                        // Purchased recently within 60 days
                        $returningInPeriod[] = $key;
                    }
                }
            }

            $activeCount = count($activeInPeriod);
            $newCount = count($newInPeriod);
            $reactivatedCount = count($reactivatedInPeriod);
            $returningCount = count($returningInPeriod);

            $peakActive = max($peakActive, $activeCount);
            if ($interval['is_current']) {
                $currentActive = $activeCount;
            }

            $series[] = [
                'label'                => $interval['label'],
                'full_label'           => $interval['full_label'],
                'period_start'         => $wStart->toDateString(),
                'period_end'           => $wEnd->toDateString(),
                'active_count'         => $activeCount,
                'new_count'            => $newCount,
                'returning_count'      => $returningCount,
                'reactivated_count'    => $reactivatedCount,
                'breakdown_reconciled' => ($activeCount === ($newCount + $returningCount + $reactivatedCount)),
                'status'               => $isProvisional ? 'provisional' : 'complete',
                'is_provisional'       => $isProvisional,
            ];

            if (!$isProvisional) {
                $totalNew += $newCount;
                $totalReactivated += $reactivatedCount;
                $validPoints++;
            }
        }

        if ($currentActive === 0 && !empty($series)) {
            $lastItem = end($series);
            $currentActive = $lastItem['active_count'] ?? 0;
        }

        return [
            'service'             => 'hotspot',
            'period'              => $period,
            'timezone'            => $timezone,
            'definition'          => "Hotspot Customer Activity & Acquisition: Tracks unique purchasing accounts categorised into New (first purchase ever), Returning (active within last {$inactivityDays} days), and Reactivated (returned after >{$inactivityDays} days inactivity).",
            'identity_definition' => 'Unique Customer Identity: Customer Account ID > Phone (MSISDN)',
            'series'              => $series,
            'summary'             => [
                'peak_active_count'      => $peakActive,
                'total_new_acquisitions' => $totalNew,
                'total_reactivations'    => $totalReactivated,
                'current_active'         => $currentActive,
                'data_completeness'      => $validPoints > 0 ? 'verified_historical' : 'insufficient_history',
            ],
        ];
    }

    /**
     * PPPoE Activity & Acquisition Breakdown:
     * - Active: Subscribers with active broadband subscription coverage during or covering [wStart, wEnd].
     * - New: Subscribers whose first broadband subscription was activated in [wStart, wEnd].
     * - Reactivated: Subscribers previously lapsed before wStart who reconnected with a new subscription in [wStart, wEnd].
     * - Returning/Existing: Subscribers active prior to wStart who maintained service.
     */
    protected function calculatePppoeActivity(
        Tenant $tenant,
        array $intervals,
        string $period,
        string $timezone
    ): array {
        $series = [];
        $totalNew = 0;
        $totalReactivated = 0;
        $peakActive = 0;
        $currentActive = 0;
        $validPoints = 0;

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            // 1. Total Active during period: subscribers with active broadband coverage covering any point in [wStart, wEnd]
            $activeCustomers = Customer::where('tenant_id', $tenant->id)
                ->whereIn('connection_type', ['pppoe', 'both'])
                ->where('created_at', '<=', $wEnd)
                ->where('status', '!=', 'terminated')
                ->whereHas('subscriptions', function ($sq) use ($wStart, $wEnd) {
                    $sq->where('starts_at', '<=', $wEnd)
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

            $activeCount = count($activeCustomers);

            // 2. New: First subscription in history started in [wStart, wEnd]
            $newCustomers = Customer::where('tenant_id', $tenant->id)
                ->whereIn('id', $activeCustomers)
                ->whereDoesntHave('subscriptions', function ($sq) use ($wStart) {
                    $sq->where('starts_at', '<', $wStart);
                })
                ->pluck('id')
                ->toArray();

            $newCount = count($newCustomers);

            // 3. Reactivated: Had prior subscriptions before wStart, was NOT active right before wStart, but has subscription starting in [wStart, wEnd]
            $reactivatedCustomers = Customer::where('tenant_id', $tenant->id)
                ->whereIn('id', $activeCustomers)
                ->whereNotIn('id', $newCustomers)
                ->whereDoesntHave('subscriptions', function ($sq) use ($wStart) {
                    // Was NOT active at wStart
                    $sq->where('starts_at', '<=', $wStart)
                       ->where(function ($ssq) use ($wStart) {
                           $ssq->whereNull('expires_at')
                               ->orWhere('expires_at', '>=', $wStart);
                       })
                       ->whereNotIn('status', ['cancelled']);
                })
                ->whereHas('subscriptions', function ($sq) use ($wStart, $wEnd) {
                    $sq->whereBetween('starts_at', [$wStart, $wEnd])
                       ->whereNotIn('status', ['cancelled']);
                })
                ->pluck('id')
                ->toArray();

            $reactivatedCount = count($reactivatedCustomers);

            // 4. Returning: Active customers who are neither New nor Reactivated
            $returningCount = max(0, $activeCount - $newCount - $reactivatedCount);

            $peakActive = max($peakActive, $activeCount);
            if ($interval['is_current']) {
                $currentActive = $activeCount;
            }

            $series[] = [
                'label'                => $interval['label'],
                'full_label'           => $interval['full_label'],
                'period_start'         => $wStart->toDateString(),
                'period_end'           => $wEnd->toDateString(),
                'active_count'         => $activeCount,
                'new_count'            => $newCount,
                'returning_count'      => $returningCount,
                'reactivated_count'    => $reactivatedCount,
                'breakdown_reconciled' => ($activeCount === ($newCount + $returningCount + $reactivatedCount)),
                'status'               => $isProvisional ? 'provisional' : 'complete',
                'is_provisional'       => $isProvisional,
            ];

            if (!$isProvisional) {
                $totalNew += $newCount;
                $totalReactivated += $reactivatedCount;
                $validPoints++;
            }
        }

        if ($currentActive === 0 && !empty($series)) {
            $lastItem = end($series);
            $currentActive = $lastItem['active_count'] ?? 0;
        }

        return [
            'service'             => 'pppoe',
            'period'              => $period,
            'timezone'            => $timezone,
            'definition'          => 'PPPoE Customer Activity & Acquisition: Tracks unique active broadband subscribers categorized into New (first activation in period), Existing/Returning (continuous service), and Reactivated (reconnected after prior lapse).',
            'identity_definition' => 'Verified PPPoE Subscriber Accounts with Active Subscriptions',
            'series'              => $series,
            'summary'             => [
                'peak_active_count'      => $peakActive,
                'total_new_acquisitions' => $totalNew,
                'total_reactivations'    => $totalReactivated,
                'current_active'         => $currentActive,
                'data_completeness'      => $validPoints > 0 ? 'verified_historical' : 'insufficient_history',
            ],
        ];
    }
}
