<?php

declare(strict_types=1);

namespace App\Services;

use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

final class GovernmentLoanCoverageService
{
    public function __construct(
        private readonly GovernmentLoanScheduleCalculator $calculator,
        private readonly PayrollDeductionScheduleService $payrollSchedule,
        private readonly ?ManualPayrollStartPeriodResolver $manualStartPeriodResolver = null,
    ) {}

    public function build(int $employeeId, array $terms, ?CarbonInterface $asOf = null): array
    {
        $coverageType = strtolower(trim((string) ($terms['coverage_type'] ?? '')));
        if (! in_array($coverageType, [GovernmentLoanScheduleCalculator::COVERAGE_CUTOFF, GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY, GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH], true)) {
            throw ValidationException::withMessages(['coverage_type' => 'Coverage Type is required.']);
        }
        $periods = $this->calculator->normalizePeriods($coverageType, (array) ($terms['selected_periods'] ?? []));
        $manualStartResolver = $this->manualStartPeriodResolver ?? new ManualPayrollStartPeriodResolver();
        $start = $this->usesManualStart($terms)
            ? $manualStartResolver->resolve(
                $coverageType,
                $terms['start_month'] ?? null,
                $terms['start_pay_period'] ?? null,
            )
            : $this->resolveStart($employeeId, $coverageType, $periods, $asOf);
        if ($this->usesManualStart($terms)) {
            $manualStartResolver->assertSelected($coverageType, $start, $periods);
        }
        $mode = (string) ($terms['calculator_mode'] ?? 'monthly_amount');
        $plannedEndMode = (string) ($terms['planned_end_mode'] ?? 'auto');

        if ($plannedEndMode === 'fixed') {
            $result = $this->calculator->fromFixedEnd(
                (string) $terms['official_total_payable'],
                $coverageType,
                $periods,
                $start,
                $this->fixedEnd($coverageType, $terms),
            );
        } else {
            $result = $mode === 'term'
                ? $this->calculator->fromCoverage((string) $terms['official_total_payable'], null, (int) ($terms['term_months'] ?? 0), $coverageType, $periods, $start)
                : $this->calculator->fromCoverage((string) $terms['official_total_payable'], (string) ($terms['official_monthly_amortization'] ?? ''), null, $coverageType, $periods, $start);
        }

        $result['coverage_type'] = $coverageType;
        $result['selected_periods'] = $periods;
        $result['selected_period_labels'] = $this->selectedPeriodLabels($coverageType, $periods);
        $result['coverage_label'] = match ($coverageType) {
            GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY => 'Weekly',
            GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH => '15th & 30th of the Month',
            default => 'Regular Cut-off',
        };
        $result['planned_end_mode'] = $plannedEndMode;
        $result['frequency'] = $this->legacyFrequency($coverageType, $periods);
        $result['start_period'] = $this->periodPayload($start, $coverageType);
        $result['planned_end']['payroll_period'] = (int) $result['planned_end']['cutoff'];
        $result['planned_end']['coverage_type'] = $coverageType;
        $result['planned_end']['label'] = $this->periodLabel($result['planned_end'], $coverageType);
        $result['planned_end_period'] = (int) $result['planned_end']['payroll_period'];
        $result['official_term_months'] = $plannedEndMode === 'fixed'
            ? (int) $result['month_count']
            : ($mode === 'term'
                ? (int) ($terms['term_months'] ?? 0)
                : (int) $result['month_count']);
        $result['effective_term_months'] = (int) $result['month_count'];
        $result['eligible_installments'] = (int) $result['cutoff_count'];
        $result['rows'] = array_map(function (array $row) use ($coverageType): array {
            $row['payroll_period'] = (int) $row['cutoff'];
            $row['period'] = $this->periodLabel($row, $coverageType);
            return $row;
        }, $result['rows']);
        return $result;
    }

    public function resolveStart(int $employeeId, string $coverageType, array $selectedPeriods, ?CarbonInterface $asOf = null): PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod
    {
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
            return $this->payrollSchedule->resolveNextAvailableWholeMonthForEmployee($employeeId, $asOf);
        }
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY) {
            $rawWeeks = array_map(static fn (int $period): int => $period - 3, $selectedPeriods);
            return $this->payrollSchedule->resolveNextAvailableWeeklyForEmployee($employeeId, $asOf, null, $rawWeeks);
        }
        return $this->payrollSchedule->resolveNextAvailableForEmployee($employeeId, $this->legacyFrequency($coverageType, $selectedPeriods), $asOf);
    }

    private function usesManualStart(array $terms): bool
    {
        return array_key_exists('auto_start_period', $terms)
            && filter_var($terms['auto_start_period'], FILTER_VALIDATE_BOOLEAN) === false;
    }

    public function legacyFrequency(string $coverageType, array $selectedPeriods): string
    {
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY) {
            return PayrollDeductionScheduleService::FREQUENCY_WEEKLY;
        }
        return match ($selectedPeriods) {
            [1] => 'monthly_first_cutoff',
            [2] => 'monthly_month_end',
            default => 'semi_monthly',
        };
    }

    public function inferLegacySelection(?string $frequency): array
    {
        return match ($frequency) {
            'monthly_first_cutoff' => [1],
            'monthly_month_end' => [2],
            default => [1, 2],
        };
    }

    public function periodPayload(PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod $period, string $coverageType): array
    {
        $payrollPeriod = $period instanceof WeeklyPayrollPeriod
            ? $period->period + 3
            : ($period instanceof WholeMonthPayrollPeriod ? 3 : $period->cutoff);
        $payload = [
            'year' => $period->year,
            'month' => $period->month,
            'cutoff' => $payrollPeriod,
            'payroll_period' => $payrollPeriod,
            'coverage_type' => $coverageType,
        ];
        if ($period instanceof WeeklyPayrollPeriod) {
            $payload['week'] = $period->period;
        }
        $payload['label'] = $this->periodLabel($payload, $coverageType);
        return $payload;
    }

    public function periodLabel(array $period, string $coverageType): string
    {
        $month = \DateTimeImmutable::createFromFormat('!m', (string) ($period['month'] ?? 0))?->format('F') ?? (string) ($period['month'] ?? '');
        $year = (int) ($period['year'] ?? 0);
        $payrollPeriod = (int) ($period['payroll_period'] ?? $period['cutoff'] ?? 0);
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
            return sprintf('%s %d - 15th & 30th of the Month', $month, $year);
        }
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY) {
            $week = $payrollPeriod - 3;
            $suffix = match ($week) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' };
            return sprintf('%s %d - %d%s Week', $month, $year, $week, $suffix);
        }
        if ($payrollPeriod === 3) {
            return sprintf('%s %d - Combined payroll scope', $month, $year);
        }
        return sprintf('%s %d - %s Cut-off', $month, $year, $payrollPeriod === 1 ? '15th' : '30th');
    }

    private function legacyPeriodLabel(array $period, string $coverageType): string
    {
        $month = \DateTimeImmutable::createFromFormat('!m', (string) ($period['month'] ?? 0))?->format('F') ?? (string) ($period['month'] ?? '');
        $year = (int) ($period['year'] ?? 0);
        $payrollPeriod = (int) ($period['payroll_period'] ?? $period['cutoff'] ?? 0);
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY) {
            $week = $payrollPeriod - 3;
            $suffix = match ($week) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' };
            return sprintf('%s %d — %d%s Week', $month, $year, $week, $suffix);
        }
        if ($payrollPeriod === 3) {
            return sprintf('%s %d — Combined payroll scope', $month, $year);
        }
        return sprintf('%s %d — %s Cut-off', $month, $year, $payrollPeriod === 1 ? '15th' : '30th');
    }
    /** @return list<string> */
    public function selectedPeriodLabels(string $coverageType, array $periods): array
    {
        if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
            return [];
        }
        $labels = array_map(function (int $period) use ($coverageType): string {
            if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY) {
                $week = $period - 3;
                $suffix = match ($week) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' };
                return sprintf('%d%s Week', $week, $suffix);
            }
            return $period === 1 ? '15th Cut-off' : '30th Cut-off';
        }, array_values(array_unique(array_map('intval', $periods))));

        return array_values($labels);
    }

    private function fixedEnd(string $coverageType, array $terms): PayrollCutoff|WeeklyPayrollPeriod|WholeMonthPayrollPeriod
    {
        $year = (int) ($terms['planned_end_year'] ?? 0);
        $month = (int) ($terms['planned_end_month'] ?? 0);
        $payrollPeriod = (int) ($terms['planned_end_payroll_period'] ?? $terms['planned_end_cutoff'] ?? 0);

        try {
            if ($coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WHOLE_MONTH) {
                return new WholeMonthPayrollPeriod($year, $month);
            }
            return $coverageType === GovernmentLoanScheduleCalculator::COVERAGE_WEEKLY
                ? new WeeklyPayrollPeriod($year, $month, $payrollPeriod - 3)
                : new PayrollCutoff($year, $month, $payrollPeriod);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['planned_end' => $e->getMessage()]);
        }
    }
}
