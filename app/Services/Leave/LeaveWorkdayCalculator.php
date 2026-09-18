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
     * Leave filing currently supports whole working days only.  The schedule
     * resolver remains the sole authority for weekly/monthly work or rest
     * classification; this calculator deliberately has no weekday or 480
     * minute fallback.
     *
     * @return array{number_of_working_days: float, days: array<int, array<string, mixed>>, from: string, to: string}
     */
    public function calculate(EmployeeModel $employee, string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();
        if ($end->lessThan($start)) {
            throw new \InvalidArgumentException('Inclusive To must be on or after Inclusive From.');
        }

        $totalUnits = 0;
        $days = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $dateString = $date->toDateString();
            $schedule = $this->scheduleResolver->resolve($employee, $dateString);
            $holiday = $this->holidayFor($employee, $dateString);
            $isWorkday = ($schedule['day_type'] ?? 'rest') === 'work' && $holiday === null;
            $units = $isWorkday ? 1000 : 0;
            $totalUnits += $units;

            $days[] = [
                'date' => $dateString,
                'day' => $date->format('D'),
                'schedule_source' => $schedule['source'] ?? 'weekly',
                'day_type' => $schedule['day_type'] ?? 'rest',
                'is_workday' => $isWorkday,
                'eligible_days' => $units / 1000,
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
        ];
    }

    public function preview(EmployeeModel $employee, string $from, string $to): array
    {
        return $this->calculate($employee, $from, $to);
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
