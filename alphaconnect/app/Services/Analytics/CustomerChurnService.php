<?php

namespace App\Services\Analytics;

use App\Models\Customer;
use App\Models\Tenant;
use App\Models\TransActionKe;
use Carbon\Carbon;

class CustomerChurnService
{
    /**
     * Compute customer churn analytics for a tenant.
     *
     * @return array{
     *     service: string,
     *     period: string,
     *     timezone: string,
     *     inactivity_threshold_days: int,
     *     definition: string,
     *     series: array<int, array{
     *         label: string,
     *         full_label: string,
     *         period_start: string,
     *         period_end: string,
     *         starting_cohort_count: int,
     *         churned_count: int,
     *         churn_rate: float|null,
     *         reactivated_count: int,
     *         effective_churn_window: string,
     *         status: string,
     *         is_provisional: bool
     *     }>,
     *     summary: array{
     *         average_churn_rate: float|null,
     *         total_starting_cohort: int,
     *         total_churned: int,
     *         total_reactivated: int,
     *         data_completeness: string
     *     }
     * }
     */
    public function getChurnData(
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
            $smsSetting = \App\Models\SmsSetting::where('tenant_id', $tenant->id)->first();
            $pppoeChurnDays = (int) ($smsSetting?->settings['pppoe_churn_days'] ?? 90);
            $pppoeGraceDays = (int) ($smsSetting?->settings['pppoe_grace_days'] ?? 7);

            return $this->calculatePppoeChurn($tenant, $intervals, $period, $tz, $pppoeChurnDays, $pppoeGraceDays);
        }

        return $this->calculateHotspotChurn($tenant, $intervals, $period, $tz, $inactivityDays);
    }

    /**
     * Hotspot Churn Calculation:
     * - Configurable operational inactivity threshold (default 60 days).
     * - Starting cohort: unique identifiable customers active at period start (purchased in [wStart - 60d, wStart]).
     * - Churned: members of starting cohort whose last purchase + 60d matures in [wStart, wEnd] without returning.
     * - Reactivations: prior customers inactive > 60d who made a purchase in [wStart, wEnd].
     */
    protected function calculateHotspotChurn(
        Tenant $tenant,
        array $intervals,
        string $period,
        string $timezone,
        int $inactivityDays = 60
    ): array {
        $series = [];
        $totalStarting = 0;
        $totalChurned = 0;
        $totalReactivated = 0;
        $validPoints = 0;

        $phoneMap = AnalyticsIdentityHelper::getTenantPhoneMap($tenant->id);

        // Fetch completed transactions for this tenant
        $transactions = TransActionKe::where('tenant_id', $tenant->id)
            ->where('status', 'completed')
            ->where('trans_amount', '>', 0)
            ->select(['customer_id', 'msisdn', 'trans_time', 'created_at'])
            ->get();

        // Build identity transaction timestamps: [ identity_key => [Carbon, Carbon, ...] sorted asc ]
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

            $thresholdStart = $wStart->copy()->subDays($inactivityDays);
            $thresholdEnd = $wEnd->copy()->subDays($inactivityDays);

            // Starting Cohort: identities active immediately before wStart (purchased in [wStart - 60d, wStart])
            $startingCohort = [];
            foreach ($identityTimestamps as $key => $times) {
                $lastBeforeStart = null;
                foreach ($times as $t) {
                    if ($t->lessThan($wStart)) {
                        $lastBeforeStart = $t;
                    } else {
                        break;
                    }
                }

                if ($lastBeforeStart && $lastBeforeStart->greaterThanOrEqualTo($thresholdStart)) {
                    $startingCohort[$key] = $lastBeforeStart;
                }
            }

            $startingCount = count($startingCohort);

            if ($startingCount === 0) {
                $series[] = [
                    'label'                  => $interval['label'],
                    'full_label'             => $interval['full_label'],
                    'period_start'           => $wStart->toDateString(),
                    'period_end'             => $wEnd->toDateString(),
                    'starting_cohort_count'  => 0,
                    'churned_count'          => 0,
                    'churn_rate'             => null,
                    'at_risk_count'          => 0,
                    'at_risk_rate'           => null,
                    'reactivated_count'      => 0,
                    'effective_churn_window' => "Inactivity threshold {$inactivityDays}d reached in period",
                    'status'                 => 'unavailable_no_cohort',
                    'is_provisional'         => $isProvisional,
                ];
                continue;
            }

            // Churned: members of startingCohort whose last purchase before wStart falls in [thresholdStart, thresholdEnd]
            // (meaning last_purchase + 60d matures within [wStart, wEnd]), AND who made no purchases in [wStart, wEnd]
            $churnedCount = 0;
            foreach ($startingCohort as $key => $lastBeforeStart) {
                if ($lastBeforeStart->between($thresholdStart, $thresholdEnd)) {
                    $boughtInPeriod = false;
                    foreach ($identityTimestamps[$key] as $t) {
                        if ($t->between($wStart, $wEnd)) {
                            $boughtInPeriod = true;
                            break;
                        }
                    }
                    if (!$boughtInPeriod) {
                        $churnedCount++;
                    }
                }
            }

            // Reactivated: identities that bought in [wStart, wEnd], but whose prior purchase was > 60d before wStart
            // or who had no purchase in [wStart - 60d, wStart] but had purchased earlier in history
            $reactivatedCount = 0;
            foreach ($identityTimestamps as $key => $times) {
                $boughtInPeriod = false;
                foreach ($times as $t) {
                    if ($t->between($wStart, $wEnd)) {
                        $boughtInPeriod = true;
                        break;
                    }
                }
                if ($boughtInPeriod) {
                    $hasPreCohortHistory = false;
                    $hasStartingCohort = false;
                    foreach ($times as $t) {
                        if ($t->lessThan($thresholdStart)) {
                            $hasPreCohortHistory = true;
                        }
                        if ($t->between($thresholdStart, $wStart->copy()->subSecond())) {
                            $hasStartingCohort = true;
                        }
                    }
                    if ($hasPreCohortHistory && !$hasStartingCohort) {
                        $reactivatedCount++;
                    }
                }
            }

            $rate = round(($churnedCount / $startingCount) * 100, 1);

            $series[] = [
                'label'                  => $interval['label'],
                'full_label'             => $interval['full_label'],
                'period_start'           => $wStart->toDateString(),
                'period_end'             => $wEnd->toDateString(),
                'starting_cohort_count'  => $startingCount,
                'churned_count'          => $churnedCount,
                'churn_rate'             => $rate,
                'at_risk_count'          => 0,
                'at_risk_rate'           => null,
                'reactivated_count'      => $reactivatedCount,
                'effective_churn_window' => "Effective churn for last purchase between {$thresholdStart->toDateString()} and {$thresholdEnd->toDateString()}",
                'status'                 => $isProvisional ? 'provisional' : 'complete',
                'is_provisional'         => $isProvisional,
            ];

            if (!$isProvisional) {
                $totalStarting += $startingCount;
                $totalChurned += $churnedCount;
                $totalReactivated += $reactivatedCount;
                $validPoints++;
            }
        }

        $overallRate = $totalStarting > 0 ? round(($totalChurned / $totalStarting) * 100, 1) : null;

        return [
            'service'                   => 'hotspot',
            'period'                    => $period,
            'timezone'                  => $timezone,
            'inactivity_threshold_days' => $inactivityDays,
            'definition'                => "Hotspot Churn Rate: Percentage of starting active cohort (purchased within preceding {$inactivityDays} days) whose inactivity reached {$inactivityDays} days during the observation period without a qualifying return purchase.",
            'series'                    => $series,
            'summary'                   => [
                'average_churn_rate'    => $overallRate,
                'total_starting_cohort' => $totalStarting,
                'total_churned'         => $totalChurned,
                'total_at_risk'         => 0,
                'total_reactivated'     => $totalReactivated,
                'data_completeness'     => $validPoints > 0 ? 'verified_historical' : 'insufficient_history',
            ],
        ];
    }

    /**
     * PPPoE Churn Calculation:
     * - Starting cohort: Subscribers with verified active broadband coverage at wStart.
     * - Confirmed Churned: Starting cohort members who at wEnd have been unrenewed for 90+ days
     *   (churnCutoff = wEnd - 90d) without active coverage, OR whose account became explicitly terminated/cancelled.
     * - At-Risk: Starting cohort members with no active broadband coverage at wEnd whose subscription expired
     *   within the last 90 days (1 to 89 days ago) — still in Grace, Suspended, or Dormant stage.
     * - Reactivated: Subscribers previously inactive/lapsed before wStart who activated service in [wStart, wEnd].
     */
    protected function calculatePppoeChurn(
        Tenant $tenant,
        array $intervals,
        string $period,
        string $timezone,
        int $pppoeChurnDays = 90,
        int $pppoeGraceDays = 7
    ): array {
        $series = [];
        $totalStarting = 0;
        $totalChurned = 0;
        $totalAtRisk = 0;
        $totalReactivated = 0;
        $validPoints = 0;

        foreach ($intervals as $interval) {
            /** @var Carbon $wStart */
            $wStart = $interval['start'];
            /** @var Carbon $wEnd */
            $wEnd = $interval['end'];
            $isProvisional = $interval['is_current'] || $interval['is_future'];

            // 1. Eligible Starting Cohort: active PPPoE subscribers at wStart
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
                    'label'                  => $interval['label'],
                    'full_label'             => $interval['full_label'],
                    'period_start'           => $wStart->toDateString(),
                    'period_end'             => $wEnd->toDateString(),
                    'starting_cohort_count'  => 0,
                    'churned_count'          => 0,
                    'churn_rate'             => null,
                    'at_risk_count'          => 0,
                    'at_risk_rate'           => null,
                    'reactivated_count'      => 0,
                    'effective_churn_window' => 'Active subscribers at period start',
                    'status'                 => 'unavailable_no_cohort',
                    'is_provisional'         => $isProvisional,
                ];
                continue;
            }

            $churnCutoff = $wEnd->copy()->subDays($pppoeChurnDays);

            // 2. Confirmed Churn: Members of starting cohort who at wEnd:
            // - are explicitly terminated
            // - OR have no active uncancelled subscription covering wEnd AND their latest uncancelled subscription expired > pppoeChurnDays before wEnd (or all subscriptions cancelled)
            $churnedCount = Customer::where('tenant_id', $tenant->id)
                ->whereIn('id', $startingCustomers)
                ->where(function ($q) use ($wEnd, $churnCutoff) {
                    $q->where('status', 'terminated')
                      ->orWhere(function ($q2) use ($wEnd, $churnCutoff) {
                          $q2->whereDoesntHave('subscriptions', function ($sq) use ($wEnd) {
                              $sq->where('starts_at', '<=', $wEnd)
                                 ->where(function ($ssq) use ($wEnd) {
                                     $ssq->whereNull('expires_at')
                                         ->orWhere('expires_at', '>=', $wEnd);
                                 })
                                 ->whereNotIn('status', ['cancelled']);
                          })
                          ->where(function ($q3) use ($churnCutoff, $wEnd) {
                              $q3->whereHas('subscriptions', function ($sq) use ($churnCutoff) {
                                  $sq->where('expires_at', '<', $churnCutoff)
                                     ->whereNotIn('status', ['cancelled']);
                              })
                              ->orWhereHas('subscriptions', function ($sq) use ($wEnd) {
                                  $sq->where('status', 'cancelled')
                                     ->where('updated_at', '<=', $wEnd);
                              });
                          });
                      });
                })
                ->count();

            // 3. At-Risk (Grace, Suspended, Dormant): Members of starting cohort who:
            // - are NOT terminated
            // - have no active uncancelled subscription covering wEnd
            // - and their latest subscription expired within the churn window (between churnCutoff and wEnd)
            $atRiskCount = Customer::where('tenant_id', $tenant->id)
                ->whereIn('id', $startingCustomers)
                ->where('status', '!=', 'terminated')
                ->whereDoesntHave('subscriptions', function ($sq) use ($wEnd) {
                    $sq->where('starts_at', '<=', $wEnd)
                       ->where(function ($ssq) use ($wEnd) {
                           $ssq->whereNull('expires_at')
                               ->orWhere('expires_at', '>=', $wEnd);
                       })
                       ->whereNotIn('status', ['cancelled']);
                })
                ->whereHas('subscriptions', function ($sq) use ($churnCutoff, $wEnd) {
                    $sq->whereBetween('expires_at', [$churnCutoff, $wEnd])
                       ->whereNotIn('status', ['cancelled']);
                })
                ->count();

            $atRiskRate = $startingCount > 0 ? round(($atRiskCount / $startingCount) * 100, 1) : null;

            // 4. Reactivated: Previously inactive/lapsed customers who activated a subscription during [wStart, wEnd]
            $reactivatedCount = Customer::where('tenant_id', $tenant->id)
                ->whereIn('connection_type', ['pppoe', 'both'])
                ->where('created_at', '<', $wStart)
                ->whereNotIn('id', $startingCustomers)
                ->where('status', '!=', 'terminated')
                ->whereHas('subscriptions', function ($sq) use ($wStart, $wEnd) {
                    $sq->whereBetween('starts_at', [$wStart, $wEnd])
                       ->whereNotIn('status', ['cancelled']);
                })
                ->count();

            $rate = round(($churnedCount / $startingCount) * 100, 1);

            $series[] = [
                'label'                  => $interval['label'],
                'full_label'             => $interval['full_label'],
                'period_start'           => $wStart->toDateString(),
                'period_end'             => $wEnd->toDateString(),
                'starting_cohort_count'  => $startingCount,
                'churned_count'          => $churnedCount,
                'churn_rate'             => $rate,
                'at_risk_count'          => $atRiskCount,
                'at_risk_rate'           => $atRiskRate,
                'reactivated_count'      => $reactivatedCount,
                'effective_churn_window' => "Confirmed: {$pppoeChurnDays}d post-expiry without renewal | At-risk: < {$pppoeChurnDays}d",
                'status'                 => $isProvisional ? 'provisional' : 'complete',
                'is_provisional'         => $isProvisional,
            ];

            if (!$isProvisional) {
                $totalStarting += $startingCount;
                $totalChurned += $churnedCount;
                $totalAtRisk += $atRiskCount;
                $totalReactivated += $reactivatedCount;
                $validPoints++;
            }
        }

        // If all evaluated points are provisional (e.g. current calendar month), summarize using latest point
        if ($validPoints === 0 && !empty($series)) {
            $lastItem = end($series);
            $totalStarting = $lastItem['starting_cohort_count'] ?? 0;
            $totalChurned = $lastItem['churned_count'] ?? 0;
            $totalAtRisk = $lastItem['at_risk_count'] ?? 0;
            $totalReactivated = $lastItem['reactivated_count'] ?? 0;
        }

        $overallRate = $totalStarting > 0 ? round(($totalChurned / $totalStarting) * 100, 1) : null;

        return [
            'service'                   => 'pppoe',
            'period'                    => $period,
            'timezone'                  => $timezone,
            'inactivity_threshold_days' => $pppoeChurnDays,
            'pppoe_churn_days'          => $pppoeChurnDays,
            'pppoe_grace_days'          => $pppoeGraceDays,
            'definition'                => "PPPoE Churn Rate: Percentage of subscribers active at period start who reached {$pppoeChurnDays}+ days without active broadband coverage or explicitly cancelled. Grace period: {$pppoeGraceDays} days. Expired < {$pppoeChurnDays} days are tracked as at-risk.",
            'series'                    => $series,
            'summary'                   => [
                'average_churn_rate'    => $overallRate,
                'total_starting_cohort' => $totalStarting,
                'total_churned'         => $totalChurned,
                'total_at_risk'         => $totalAtRisk,
                'total_reactivated'     => $totalReactivated,
                'data_completeness'     => $validPoints > 0 ? 'verified_historical' : 'insufficient_history',
            ],
        ];
    }
}
