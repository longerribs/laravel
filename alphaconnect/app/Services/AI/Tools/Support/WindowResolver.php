<?php

namespace App\Services\AI\Tools\Support;

use App\Services\Analytics\DateWindowHelper;
use Carbon\Carbon;
use InvalidArgumentException;

final class WindowResolver
{
    public const PERIODS = ['daily', 'weekly', 'monthly', 'yearly', 'last_year', 'custom'];

    public function resolve(
        string $period,
        ?string $startDate,
        ?string $endDate,
        Carbon $now,
        string $timezone
    ): array {
        $localNow = $now->copy()->setTimezone($timezone);
        $clampedFuture = false;

        switch ($period) {
            case 'daily':
                $start = $localNow->copy()->startOfDay();
                $end = $localNow->copy()->endOfDay();
                $label = 'Today (' . $start->toDateString() . ')';
                $helperPeriod = 'daily';
                break;

            case 'weekly':
                $start = $localNow->copy()->startOfWeek();
                $end = $localNow->copy()->endOfDay();
                $label = 'This week (' . $start->toDateString() . ' to ' . $end->toDateString() . ')';
                $helperPeriod = 'weekly';
                break;

            case 'yearly':
                $start = $localNow->copy()->startOfYear();
                $end = $localNow->copy()->endOfDay();
                $label = 'Year ' . $localNow->year;
                $helperPeriod = 'year';
                break;

            case 'last_year':
                $prevYear = $localNow->copy()->subYear();
                $start = $prevYear->copy()->startOfYear();
                $end = $prevYear->copy()->endOfYear();
                $label = 'Year ' . $prevYear->year;
                $helperPeriod = 'year';
                break;

            case 'custom':
                if ($startDate === null || $endDate === null) {
                    throw new InvalidArgumentException('custom period requires start_date and end_date.');
                }
                $start = Carbon::createFromFormat('Y-m-d', $startDate, $timezone)->startOfDay();
                $end = Carbon::createFromFormat('Y-m-d', $endDate, $timezone)->endOfDay();
                if ($start->greaterThan($end)) {
                    throw new InvalidArgumentException('start_date must be on or before end_date.');
                }
                if ($start->diffInDays($end) > 366) {
                    throw new InvalidArgumentException('custom date range cannot exceed 366 days.');
                }
                if ($end->greaterThan($localNow->copy()->endOfDay())) {
                    $end = $localNow->copy()->endOfDay();
                    $clampedFuture = true;
                }
                if ($start->greaterThan($end)) {
                    $start = $end->copy()->startOfDay();
                }
                $label = $start->toDateString() . ' to ' . $end->toDateString();
                $helperPeriod = $start->diffInDays($end) <= 45 ? 'daily' : 'monthly';
                break;

            case 'monthly':
            default:
                $start = $localNow->copy()->startOfMonth();
                $end = $localNow->copy()->endOfDay();
                $label = $localNow->format('F Y');
                $helperPeriod = 'monthly';
                break;
        }

        $currentIntervals = DateWindowHelper::buildIntervals(
            $helperPeriod,
            $start->toDateString(),
            $end->toDateString(),
            $timezone
        );

        $spanDays = max(1, (int) $start->diffInDays($end) + 1);
        $prevEnd = $start->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays($spanDays - 1)->startOfDay();

        $previousIntervals = DateWindowHelper::buildIntervals(
            $helperPeriod,
            $prevStart->toDateString(),
            $prevEnd->toDateString(),
            $timezone
        );

        return [
            'period' => $period,
            'helper_period' => $helperPeriod,
            'label' => $label,
            'start' => $start,
            'end' => $end,
            'timezone' => $timezone,
            'clamped_future' => $clampedFuture,
            'current_intervals' => $currentIntervals,
            'previous_intervals' => $previousIntervals,
        ];
    }
}

