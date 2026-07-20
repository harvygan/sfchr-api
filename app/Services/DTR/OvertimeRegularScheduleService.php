<?php

namespace App\Services\DTR;

use App\Models\EmployeeModel;
use App\Models\EmSched;
use Carbon\Carbon;

class OvertimeRegularScheduleService
{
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
        $schedule = $this->resolveScheduleForDate($employee, $date);
        if ($schedule === null) {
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

    private function resolveScheduleForDate(EmployeeModel $employee, string $date): ?array
    {
        $weekdayMap = [
            'Mon' => 1,
            'Tue' => 2,
            'Wed' => 3,
            'Thu' => 4,
            'Fri' => 5,
            'Sat' => 6,
            'Sun' => 7,
        ];

        $row = EmSched::query()
            ->where('emid', (int) $employee->id)
            ->where('sday', $weekdayMap[date('D', strtotime($date))] ?? 0)
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_date')
                    ->orWhereDate('effective_date', '<=', $date);
            })
            ->where(function ($query) use ($date) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $date);
            })
            ->orderByRaw('CASE WHEN effective_date IS NULL THEN 0 ELSE 1 END DESC')
            ->orderByDesc('effective_date')
            ->first();

        if (! $row) {
            return null;
        }

        return [
            'am_in' => $this->normalizeTime($row->sinam ?? null),
            'am_out' => $this->normalizeTime($row->soutam ?? null),
            'pm_in' => $this->normalizeTime($row->sinpm ?? null),
            'pm_out' => $this->normalizeTime($row->soutpm ?? null),
        ];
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

    private function normalizeTime($value): ?string
    {
        if (empty($value) || $value === '00:00:00' || $value === '0') {
            return null;
        }

        $time = date('H:i:s', strtotime((string) $value));

        return $time === '00:00:00' ? null : $time;
    }
}
