<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Services\DTR\EmployeeScheduleResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeaveWorkdayCalculator
{
    public function __construct(private readonly EmployeeScheduleResolver $scheduleResolver)
    {
    }

    /**
     * The schedule resolver remains the sole authority for work/rest
     * classification. Half-day units are derived only from a valid scheduled
     * segment; no weekday or fixed-minute fallback is used.
     *
     * @return array{number_of_working_days: float, days: array<int, array<string, mixed>>, from: string, to: string, duration_type:string}
     */
    public function calculate(EmployeeModel $employee, string $from, string $to, string $durationType = LeaveDurationService::WHOLE_DAY): array
    {
        $durationType = (new LeaveDurationService())->normalize($durationType);
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();
        if ($end->lessThan($start)) {
            throw new \InvalidArgumentException('Inclusive To must be on or after Inclusive From.');
        }
        if ($durationType !== LeaveDurationService::WHOLE_DAY && ! $start->isSameDay($end)) {
            throw new \InvalidArgumentException('Half-day leave must cover one date.');
        }

        $totalUnits = 0;
        $days = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $dateString = $date->toDateString();
            $schedule = $this->scheduleResolver->resolve($employee, $dateString);
            $holiday = $this->holidayFor($employee, $dateString);
            $isWorkday = ($schedule['day_type'] ?? 'rest') === 'work' && $holiday === null;
            $selectedSegment = (new LeaveDurationService())->selectedSegment($schedule, $durationType);
            $hasValidHalf = $durationType === LeaveDurationService::WHOLE_DAY
                || ($isWorkday && $selectedSegment !== null);
            $units = $durationType === LeaveDurationService::WHOLE_DAY
                ? ($isWorkday ? 1000 : 0)
                : ($hasValidHalf ? 500 : 0);
            $totalUnits += $units;

            $days[] = [
                'date' => $dateString,
                'day' => $date->format('D'),
                'schedule_source' => $schedule['source'] ?? 'weekly',
                'day_type' => $schedule['day_type'] ?? 'rest',
                'is_workday' => $isWorkday,
                'eligible_days' => $units / 1000,
                'duration_type' => $durationType,
                'selected_segment' => $selectedSegment,
                'has_valid_duration' => $hasValidHalf,
                'holiday' => $holiday !== null,
                'holiday_title' => $holiday?->title,
                'schedule' => $schedule,
            ];
        }

        return [
            'number_of_working_days' => $totalUnits / 1000,
            'days' => $days,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'duration_type' => $durationType,
        ];
    }

    public function preview(EmployeeModel $employee, string $from, string $to, string $durationType = LeaveDurationService::WHOLE_DAY): array
    {
        return $this->calculate($employee, $from, $to, $durationType);
    }

    private function holidayFor(EmployeeModel $employee, string $date): ?object
    {
        if (! Schema::hasTable('holiday')) {
            return null;
        }

        $columns = Schema::getColumnListing('holiday');
        if (! in_array('ddate', $columns, true) || ! in_array('branchhol', $columns, true)) {
            return null;
        }

        return DB::table('holiday')
            ->whereDate('ddate', $date)
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->orderByDesc('branchhol')
            ->first(['ddate', ...array_intersect(['title', 'holiday_type', 'typehol'], $columns)]);
    }
}
