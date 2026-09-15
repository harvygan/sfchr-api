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

    /**
     * Return the configured holiday/rate details for a date, if the date is a holiday.
     * This is used by HR screens that need to preview the same rate used by OT posting.
     */
    public function holidayRateDetails(EmployeeModel $employee, string $date): ?array
    {
        $details = $this->rateForDate($employee, $date);

        if (empty($details['holiday_id'])) {
            return null;
        }

        return $details;
    }

    private function rateForDate(EmployeeModel $employee, string $date): array
    {
        $holiday = $this->holidayForDate($employee, $date);
        $isRestDay = $this->isRestDay($employee, $date);
        $holidayPayPercent = 0.0;
        $otFactorPercent = 0.0;
        $holidayOtRate = 0.0;
        $restDayRatePercent = 0.0;

        // No-work pay and worked/OT pay are separate rules. A holiday may be
        // unpaid when nobody works, but still has a premium rate when OT is
        // actually worked.
        if ($holiday && $this->isHolidayPayEligible($employee)) {
            $holidayPayPercent = (float) ($holiday->pay_percentage ?? 0);
            $otFactorPercent = (float) ($holiday->ot_percentage ?? self::LEGACY_OT_RATE_PERCENT);
            $holidayOtRate = $holidayPayPercent > 0
                ? ($holidayPayPercent * $otFactorPercent / 100)
                : self::LEGACY_OT_RATE_PERCENT;

            if ($isRestDay) {
                $restDayRatePercent = max(0.0, (float) ($holiday->rest_day_percentage ?? 0));
                if ($restDayRatePercent > 0 && $holidayPayPercent > 0) {
                    if ((string) ($holiday->holiday_type ?? '') === 'regular') {
                        // Regular holiday + rest-day OT:
                        // 200% holiday x 130% rest-day x 130% OT = 338%.
                        $holidayOtRate = $holidayPayPercent
                            * $restDayRatePercent / 100
                            * $otFactorPercent / 100;
                    } elseif ((string) ($holiday->holiday_type ?? '') === 'special_non_working') {
                        // Special non-working holiday + rest-day OT:
                        // 150% rest-day rate x 130% OT = 195%.
                        $holidayOtRate = $restDayRatePercent * $otFactorPercent / 100;
                    }
                }
            }
        }

        return [
            'holiday_id' => $holiday?->id,
            'holiday_name' => $holiday?->title,
            'holiday_type' => $holiday?->holiday_type,
            'is_rest_day' => $isRestDay,
            'holiday_pay_eligible' => $this->isHolidayPayEligible($employee),
            'holiday_percentage' => $holidayPayPercent,
            'ot_factor_percentage' => $otFactorPercent,
            // This is the total first-eight-hours rest-day work rate used by
            // the holiday rule (130% for regular holidays, 150% for SNW).
            'rest_day_percentage' => $restDayRatePercent,
            'no_work_pay_mode' => $holiday?->no_work_pay_mode
                ?: (($holiday?->is_paid ?? true) ? 'regular_rate' : 'no_pay'),
            'no_work_pay_percentage' => $holiday?->no_work_pay_percentage,
            'rate_percent' => round(
                ($holidayOtRate > 0 ? $holidayOtRate : self::LEGACY_OT_RATE_PERCENT),
                2
            ),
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
