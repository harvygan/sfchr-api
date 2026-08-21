<?php

namespace App\Services\Payroll;

class ContributionScheduleShareCalculator
{
    /**
     * Apply the independently configured employee and employer cutoff shares.
     *
     * @return array{0: float, 1: float}
     */
    public function allocate(
        float $employeeAmount,
        float $employerAmount,
        int $employeePercent,
        int $employerPercent
    ): array {
        return [
            round($employeeAmount * ($this->normalizePercent($employeePercent) / 100), 2),
            round($employerAmount * ($this->normalizePercent($employerPercent) / 100), 2),
        ];
    }

    private function normalizePercent(int $percent): int
    {
        return in_array($percent, [0, 50, 100], true) ? $percent : 0;
    }
}
