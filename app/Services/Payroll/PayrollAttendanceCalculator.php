<?php

namespace App\Services\Payroll;

class PayrollAttendanceCalculator
{
    private const ABSENT_HALF_DAY_MINUTES = 240;

    public function daysWorked(iterable $evaluationRows): float
    {
        $daysWorked = 0.0;

        foreach ($evaluationRows as $row) {
            if ($this->halfDayWasWorked($row->nlateam ?? 0, $row->nlateoutam ?? 0)) {
                $daysWorked += 0.5;
            }

            if ($this->halfDayWasWorked($row->nlatepm ?? 0, $row->nlateoutpm ?? 0)) {
                $daysWorked += 0.5;
            }
        }

        return $daysWorked;
    }

    public function halfDayWasWorked(mixed $lateMinutes, mixed $undertimeMinutes): bool
    {
        $lateMinutes = max(0, (int) $lateMinutes);
        $undertimeMinutes = max(0, (int) $undertimeMinutes);

        return ($lateMinutes + $undertimeMinutes) < self::ABSENT_HALF_DAY_MINUTES;
    }
}
