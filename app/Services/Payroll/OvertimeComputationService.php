<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeModel;
use App\Models\Holiday;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OvertimeComputationService
{
    private const LEGACY_OT_RATE_PERCENT = 130.00;

    public function computeDailyAmount(EmployeeModel $employee, string $date, int $minutes, float $hourlyRate): array
    {
        $rate = $this->rateForDate($employee, $date);
        $hours = round($minutes / 60, 3);
        $amount = round(($minutes / 60) * $hourlyRate * ($rate['rate_percent'] / 100), 2);

        return array_merge($rate, [
            'date' => $date,
            'minutes' => $minutes,
            'hours' => $hours,
            'rate_per_hour' => round($hourlyRate, 2),
            'total' => $amount,
        ]);
    }

    public function computeDateTimeSpan(EmployeeModel $employee, CarbonInterface $start, CarbonInterface $end, float $hourlyRate): Collection
    {
        $segments = collect();
        $cursor = Carbon::instance($start)->copy();
        $finish = Carbon::instance($end)->copy();

        while ($cursor->lt($finish)) {
            $nextBoundary = $cursor->copy()->endOfDay()->addSecond();
            $segmentEnd = $nextBoundary->lt($finish) ? $nextBoundary : $finish->copy();
            $minutes = (int) round($cursor->diffInMinutes($segmentEnd));

            if ($minutes > 0) {
                $segments->push($this->computeDailyAmount(
                    $employee,
                    $cursor->toDateString(),
                    $minutes,
                    $hourlyRate
                ));
            }

            $cursor = $segmentEnd;
        }

        return $segments;
    }

    private function rateForDate(EmployeeModel $employee, string $date): array
    {
        $holiday = $this->holidayForDate($employee, $date);
        $isRestDay = $this->isRestDay($employee, $date);
        $holidayAdditional = 0.0;
        $restDayAdditional = 0.0;

        if ($holiday && $this->isHolidayPayEligible($employee) && ($holiday->is_paid ?? true)) {
            $holidayAdditional = (float) ($holiday->ot_percentage ?? $holiday->pay_percentage ?? 0);
            if ($isRestDay) {
                $restDayAdditional = (float) ($holiday->rest_day_percentage ?? 0);
            }
        }

        return [
            'holiday_id' => $holiday?->id,
            'holiday_name' => $holiday?->title,
            'holiday_type' => $holiday?->holiday_type,
            'is_rest_day' => $isRestDay,
            'holiday_pay_eligible' => $this->isHolidayPayEligible($employee),
            'holiday_percentage' => $holidayAdditional,
            'rest_day_percentage' => $restDayAdditional,
            'rate_percent' => round(self::LEGACY_OT_RATE_PERCENT + $holidayAdditional + $restDayAdditional, 2),
        ];
    }

    private function isHolidayPayEligible(EmployeeModel $employee): bool
    {
        return (string) ($employee->work_category ?? 'office') !== 'non_office';
    }

    private function holidayForDate(EmployeeModel $employee, string $date): ?Holiday
    {
        if (! Schema::hasTable('holiday')) {
            return null;
        }

        return Holiday::query()
            ->whereDate('ddate', $date)
            ->whereIn('branchhol', [0, (int) ($employee->branch ?? 0)])
            ->orderByDesc('branchhol')
            ->first();
    }

    private function isRestDay(EmployeeModel $employee, string $date): bool
    {
        if (! Schema::hasTable('emsched')) {
            return Carbon::parse($date)->isSunday();
        }

        $day = Carbon::parse($date)->dayOfWeekIso;
        $schedule = DB::table('emsched')
            ->where('emid', $employee->id)
            ->where('sday', $day)
            ->first();

        if (! $schedule) {
            return true;
        }

        return blank($schedule->sinam ?? null)
            && blank($schedule->soutam ?? null)
            && blank($schedule->sinpm ?? null)
            && blank($schedule->soutpm ?? null);
    }
}
