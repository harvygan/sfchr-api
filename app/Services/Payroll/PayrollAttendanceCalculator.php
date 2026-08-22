<?php

namespace App\Services\Payroll;

class PayrollAttendanceCalculator
{
    private const ABSENT_HALF_DAY_MINUTES = 240;

    public function daysWorked(iterable $evaluationRows, string $halfDayMode = 'half'): float
    {
        $daysWorked = 0.0;
        $halfDayMode = $this->normalizeHalfDayMode($halfDayMode);

        foreach ($evaluationRows as $row) {
            $workedHalves = 0;
            $workedHalves += $this->halfDayWasWorked($row->nlateam ?? 0, $row->nlateoutam ?? 0) ? 1 : 0;
            $workedHalves += $this->halfDayWasWorked($row->nlatepm ?? 0, $row->nlateoutpm ?? 0) ? 1 : 0;

            if ($workedHalves === 2) {
                $daysWorked += 1.0;
            } elseif ($workedHalves === 1) {
                $daysWorked += match ($halfDayMode) {
                    'exclude' => 0.0,
                    'whole' => 1.0,
                    default => 0.5,
                };
            }
        }

        return $daysWorked;
    }

    private function normalizeHalfDayMode(string $mode): string
    {
        return in_array($mode, ['exclude', 'half', 'whole'], true) ? $mode : 'half';
    }

    public function halfDayWasWorked(mixed $lateMinutes, mixed $undertimeMinutes): bool
    {
        $lateMinutes = max(0, (int) $lateMinutes);
        $undertimeMinutes = max(0, (int) $undertimeMinutes);

        return ($lateMinutes + $undertimeMinutes) < self::ABSENT_HALF_DAY_MINUTES;
    }
}
