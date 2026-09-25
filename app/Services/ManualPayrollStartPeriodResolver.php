<?php

declare(strict_types=1);

namespace App\Services;

use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Validation\ValidationException;

/**
 * Converts the temporary manual-start form fields into the same value objects
 * used by the automatic payroll schedule resolvers.
 *
 * This intentionally does not consult pay-release state. The caller opts into
 * this resolver only when the manual-start switch is off, which is the
 * explicit historical/testing path.
 */
final class ManualPayrollStartPeriodResolver
{
    public function resolve(
        string $coverageType,
        mixed $monthValue,
        mixed $periodValue = null,
    ): PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod {
        [$year, $month] = $this->monthParts($monthValue);
        $coverageType = strtolower(trim($coverageType));

        try {
            return match ($coverageType) {
                'weekly' => new WeeklyPayrollPeriod($year, $month, (int) $periodValue),
                'whole_month' => new WholeMonthPayrollPeriod($year, $month),
                'cutoff', 'regular_cutoff' => new PayrollCutoff($year, $month, (int) $periodValue),
                default => throw new \InvalidArgumentException('The selected payroll coverage type is invalid.'),
            };
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                $coverageType === 'weekly' ? 'start_pay_period' : 'start_month' => $e->getMessage(),
            ]);
        }
    }

    public function assertSelected(
        string $coverageType,
        PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $period,
        array $selectedPeriods,
    ): void {
        $coverageType = strtolower(trim($coverageType));
        if ($coverageType === 'whole_month') {
            if (! $period instanceof WholeMonthPayrollPeriod) {
                throw ValidationException::withMessages(['start_period' => 'Whole Month schedules require a Whole Month start period.']);
            }

            return;
        }

        $canonicalPeriod = $period instanceof WeeklyPayrollPeriod
            ? $period->period + 3
            : ($period instanceof PayrollCutoff ? $period->cutoff : null);

        if ($canonicalPeriod === null || ! in_array($canonicalPeriod, array_map('intval', $selectedPeriods), true)) {
            throw ValidationException::withMessages([
                'start_pay_period' => 'The manual Start Period must be one of the selected payroll periods.',
            ]);
        }
    }

    /** @return array{0: int, 1: int} */
    private function monthParts(mixed $monthValue): array
    {
        $value = trim((string) $monthValue);
        if (! preg_match('/^(\d{4})-(\d{2})$/', $value, $matches)) {
            throw ValidationException::withMessages([
                'start_month' => 'Select a valid Start Month in YYYY-MM format.',
            ]);
        }

        return [(int) $matches[1], (int) $matches[2]];
    }
}
