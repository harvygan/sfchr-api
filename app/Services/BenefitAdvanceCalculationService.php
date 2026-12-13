<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BenefitAdvanceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BenefitAdvanceCalculationService
{
    /** @return array{monthly_salary: ?float, expected_half_benefit: ?float, interest_amount: float, net_amount: float} */
    public function figuresFor(BenefitAdvanceRequest $filing, ?float $advanceAmount = null): array
    {
        $advanceAmount = round(max(0, $advanceAmount
            ?? (float) ($filing->approved_advance_amount ?? $filing->requested_amount ?? 0)), 2);
        $salaryFigures = $this->salaryFigures(
            (int) $filing->employee_id,
            (int) ($filing->payroll_year ?: $filing->created_at?->year ?: 0),
            (int) $filing->advance_month,
        );

        $monthlySalary = $filing->monthly_salary !== null
            ? round(max(0, (float) $filing->monthly_salary), 2)
            : $salaryFigures['monthly_salary'];

        $expectedHalfBenefit = $filing->expected_half_benefit !== null
            ? round(max(0, (float) $filing->expected_half_benefit), 2)
            : ($filing->monthly_salary === null
                ? ($salaryFigures['expected_half_benefit']
                    ?? ($monthlySalary !== null ? round($monthlySalary / 2, 2) : null))
                : ($monthlySalary !== null ? round($monthlySalary / 2, 2) : null));

        // 13th month advances have no interest policy configured in this module.
        $interestAmount = $filing->interest_amount !== null
            ? round(max(0, (float) $filing->interest_amount), 2)
            : 0.0;

        $netAmount = round(max(0, $advanceAmount - $interestAmount), 2);

        return [
            'monthly_salary' => $monthlySalary,
            'expected_half_benefit' => $expectedHalfBenefit,
            'interest_amount' => $interestAmount,
            'net_amount' => $netAmount,
        ];
    }

    /** @return array{monthly_salary: ?float, expected_half_benefit: ?float} */
    private function salaryFigures(int $employeeId, int $year, int $month): array
    {
        $salary = null;
        if (Schema::hasTable('emsalary') && Schema::hasTable('salarygrade')) {
            $salary = DB::table('emsalary as es')
                ->join('salarygrade as sg', 'sg.id', '=', 'es.salid')
                ->where('es.emid', $employeeId)
                ->orderByDesc('es.id')
                ->first(['sg.sgamount as monthly_salary', 'sg.sghalf as expected_half_benefit']);
        }

        $monthlySalary = is_numeric($salary?->monthly_salary) && (float) $salary->monthly_salary > 0
            ? round((float) $salary->monthly_salary, 2)
            : $this->releasedPayrollMonthlyBasicPay($employeeId, $year, $month);

        $expectedHalfBenefit = is_numeric($salary?->expected_half_benefit) && (float) $salary->expected_half_benefit > 0
            ? round((float) $salary->expected_half_benefit, 2)
            : ($monthlySalary !== null ? round($monthlySalary / 2, 2) : null);

        return [
            'monthly_salary' => $monthlySalary,
            'expected_half_benefit' => $expectedHalfBenefit,
        ];
    }

    private function releasedPayrollMonthlyBasicPay(int $employeeId, int $year, int $month): ?float
    {
        if ($year < 2000 || $month < 1 || $month > 12
            || ! Schema::hasTable('payrelease')
            || ! Schema::hasColumn('payrelease', 'emid')
            || ! Schema::hasColumn('payrelease', 'lyr')
            || ! Schema::hasColumn('payrelease', 'lmnth')
            || ! Schema::hasColumn('payrelease', 'paytype')
            || ! Schema::hasColumn('payrelease', 'eeamt')) {
            return null;
        }

        $amount = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lyr', $year)
            ->where('lmnth', $month)
            ->where('paytype', 1)
            ->when(Schema::hasColumn('payrelease', 'payrel'), fn ($query) => $query->where('payrel', 1))
            ->sum('eeamt');

        return (float) $amount > 0 ? round((float) $amount, 2) : null;
    }
}
