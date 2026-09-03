<?php

namespace App\Services\DTR;

use App\Models\EmployeeModel;
use Carbon\Carbon;

class OvertimeRegularScheduleService
{
    public function __construct(private readonly EmployeeScheduleResolver $scheduleResolver)
    {
    }

    public function clipRangesOutsideRegularSchedule(EmployeeModel $employee, array $ranges): array
    {
        $clipped = [];

        foreach ($ranges as $range) {
            $start = $range['start'] instanceof Carbon ? $range['start']->copy() : Carbon::parse($range['start']);
            $end = $range['end'] instanceof Carbon ? $range['end']->copy() : Carbon::parse($range['end']);

            if ($end->lessThanOrEqualTo($start)) {
                continue;
            }

            $pieces = [['start' => $start, 'end' => $end]];
            foreach ($this->regularWindowsForRange($employee, $start, $end) as $regularWindow) {
                $pieces = $this->subtractWindow($pieces, $regularWindow['start'], $regularWindow['end']);
            }

            foreach ($pieces as $piece) {
                if ($piece['end']->greaterThan($piece['start'])) {
                    $clipped[] = $piece;
                }
            }
        }

        return $clipped;
    }

    public function hasPayableOvertimeOutsideRegularSchedule(EmployeeModel $employee, array $ranges): bool
    {
        return $this->clipRangesOutsideRegularSchedule($employee, $ranges) !== [];
    }

    public function timeWindowsOutsideRegularSchedule(EmployeeModel $employee, string $date, array $windows): array
    {
        $ranges = [];
        foreach ($windows as $window) {
            [$startTime, $endTime] = $window;
            $start = Carbon::parse($date . ' ' . $startTime);
            $end = Carbon::parse($date . ' ' . $endTime);
            if ($end->lessThanOrEqualTo($start)) {
                $end->addDay();
            }

            $ranges[] = ['start' => $start, 'end' => $end];
        }

        return collect($this->clipRangesOutsideRegularSchedule($employee, $ranges))
            ->filter(fn ($range) => $range['start']->toDateString() === $date)
            ->map(fn ($range) => [
                $range['start']->format('H:i:s'),
                $range['end']->format('H:i:s'),
            ])
            ->values()
            ->all();
    }

    private function regularWindowsForRange(EmployeeModel $employee, Carbon $start, Carbon $end): array
    {
        $windows = [];
        $date = $start->copy()->startOfDay();
        $lastDate = $end->copy()->startOfDay();

        while ($date->lessThanOrEqualTo($lastDate)) {
            foreach ($this->regularWindowsForDate($employee, $date->toDateString()) as $window) {
                $windows[] = $window;
            }

            $date->addDay();
        }

        return $windows;
    }

    private function regularWindowsForDate(EmployeeModel $employee, string $date): array
    {
        $schedule = $this->scheduleResolver->resolve($employee, $date);
        if ($schedule['is_rest_day']) {
            return [];
        }

        $startTime = $schedule['am_in'] ?: $schedule['pm_in'];
        $endTime = $schedule['pm_out'] ?: $schedule['am_out'];

        if (empty($startTime) || empty($endTime)) {
            return [];
        }

        $start = Carbon::parse($date . ' ' . $startTime);
        $end = Carbon::parse($date . ' ' . $endTime);
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [['start' => $start, 'end' => $end]];
    }

    private function subtractWindow(array $pieces, Carbon $removeStart, Carbon $removeEnd): array
    {
        $result = [];

        foreach ($pieces as $piece) {
            $start = $piece['start'];
            $end = $piece['end'];

            if ($removeEnd->lessThanOrEqualTo($start) || $removeStart->greaterThanOrEqualTo($end)) {
                $result[] = $piece;
                continue;
            }

            if ($removeStart->greaterThan($start)) {
                $result[] = ['start' => $start, 'end' => $removeStart->copy()];
            }

            if ($removeEnd->lessThan($end)) {
                $result[] = ['start' => $removeEnd->copy(), 'end' => $end];
            }
        }

        return $result;
    }

}
