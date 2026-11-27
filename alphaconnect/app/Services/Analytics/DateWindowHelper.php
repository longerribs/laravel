<?php

namespace App\Services\Analytics;

use Carbon\Carbon;
use Carbon\CarbonPeriod;

class DateWindowHelper
{
    /**
     * Generate chronological time windows based on the requested period mode and timezone.
     *
     * @return array<int, array{label: string, full_label: string, start: Carbon, end: Carbon, is_current: bool, is_future: bool}>
     */
    public static function buildIntervals(
        string $period = 'monthly',
        ?string $startDate = null,
        ?string $endDate = null,
        string $timezone = 'Africa/Nairobi'
    ): array {
        $now = Carbon::now($timezone);

        $end = $endDate 
            ? Carbon::parse($endDate, $timezone)->endOfDay() 
            : $now->copy()->endOfDay();

        $start = match ($period) {
            'daily' => $startDate 
                ? Carbon::parse($startDate, $timezone)->startOfDay() 
                : $end->copy()->subDays(29)->startOfDay(),
            'weekly' => $startDate 
                ? Carbon::parse($startDate, $timezone)->startOfWeek() 
                : $end->copy()->subWeeks(11)->startOfWeek(),
            'year' => $startDate 
                ? Carbon::parse($startDate, $timezone)->startOfYear() 
                : $end->copy()->subYears(4)->startOfYear(),
            default => $startDate // 'monthly'
                ? Carbon::parse($startDate, $timezone)->startOfMonth() 
                : $end->copy()->subMonths(11)->startOfMonth(),
        };

        if ($start->greaterThan($end)) {
            $start = $end->copy()->subMonth();
        }

        $intervals = [];

        switch ($period) {
            case 'daily':
                $curr = $start->copy();
                while ($curr->lessThanOrEqualTo($end)) {
                    $wStart = $curr->copy()->startOfDay();
                    $wEnd = $curr->copy()->endOfDay();
                    $intervals[] = [
                        'label'      => $wStart->format('M d'),
                        'full_label' => $wStart->format('D, M d, Y'),
                        'start'      => $wStart,
                        'end'        => $wEnd,
                        'is_current' => $now->isSameDay($wStart),
                        'is_future'  => $wStart->greaterThan($now),
                    ];
                    $curr->addDay();
                }
                break;

            case 'weekly':
                $curr = $start->copy()->startOfWeek();
                while ($curr->lessThanOrEqualTo($end)) {
                    $wStart = $curr->copy()->startOfWeek();
                    $wEnd = $curr->copy()->endOfWeek();
                    $intervals[] = [
                        'label'      => 'Wk ' . $wStart->weekOfYear . ' (' . $wStart->format('M d') . ')',
                        'full_label' => 'Week ' . $wStart->weekOfYear . ' (' . $wStart->format('M d') . ' - ' . $wEnd->format('M d, Y') . ')',
                        'start'      => $wStart,
                        'end'        => $wEnd,
                        'is_current' => $now->between($wStart, $wEnd),
                        'is_future'  => $wStart->greaterThan($now),
                    ];
                    $curr->addWeek();
                }
                break;

            case 'year':
                $curr = $start->copy()->startOfYear();
                while ($curr->lessThanOrEqualTo($end)) {
                    $wStart = $curr->copy()->startOfYear();
                    $wEnd = $curr->copy()->endOfYear();
                    $intervals[] = [
                        'label'      => $wStart->format('Y'),
                        'full_label' => 'Year ' . $wStart->format('Y'),
                        'start'      => $wStart,
                        'end'        => $wEnd,
                        'is_current' => $now->isSameYear($wStart),
                        'is_future'  => $wStart->greaterThan($now),
                    ];
                    $curr->addYear();
                }
                break;

            case 'monthly':
            default:
                $curr = $start->copy()->startOfMonth();
                while ($curr->lessThanOrEqualTo($end)) {
                    $wStart = $curr->copy()->startOfMonth();
                    $wEnd = $curr->copy()->endOfMonth();
                    $intervals[] = [
                        'label'      => $wStart->format('M Y'),
                        'full_label' => $wStart->format('F Y'),
                        'start'      => $wStart,
                        'end'        => $wEnd,
                        'is_current' => $now->isSameMonth($wStart),
                        'is_future'  => $wStart->greaterThan($now),
                    ];
                    $curr->addMonth();
                }
                break;
        }

        return $intervals;
    }
}
