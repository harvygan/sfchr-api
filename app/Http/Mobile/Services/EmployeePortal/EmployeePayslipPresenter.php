<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services\EmployeePortal;

final class EmployeePayslipPresenter
{
    /**
     * Emit only employee-facing history fields. The source record is a released
     * payrelease row; employee and payroll identifiers are never serialized.
     *
     * @param array{items: list<array<string, mixed>>, pagination: array<string, int>} $history
     */
    public function history(array $history): array
    {
        $items = array_map(static fn (array $item): array => [
            'id' => (string) $item['id'],
            'month' => (int) $item['month'],
            'month_label' => (string) $item['month_label'],
            'year' => (int) $item['year'],
            'period' => (int) $item['period'],
            'title' => (string) $item['title'],
            'coverage_type' => (string) $item['coverage_type'],
            'coverage_from' => $item['coverage_from'] === null ? null : (string) $item['coverage_from'],
            'coverage_to' => $item['coverage_to'] === null ? null : (string) $item['coverage_to'],
            'run_label' => (string) $item['run_label'],
        ], $history['items']);

        return [
            'items' => $items,
            'pagination' => [
                'page' => (int) $history['pagination']['page'],
                'per_page' => (int) $history['pagination']['per_page'],
                'total' => (int) $history['pagination']['total'],
                'last_page' => (int) $history['pagination']['last_page'],
            ],
        ];
    }

    /**
     * Project the employee web detail response into a mobile allowlist. Employer
     * contribution figures are included because the employee web payslip shows
     * them; payroll identifiers and unrelated employee identity are omitted.
     *
     * @param array<string, mixed> $detail
     */
    public function detail(array $detail): array
    {
        $period = $detail['period'];
        $summary = $detail['summary'];

        return [
            'period' => [
                'month' => (int) $period['month'],
                'month_label' => (string) $period['month_label'],
                'year' => (int) $period['year'],
                'period' => (int) $period['period'],
                'title' => (string) $period['title'],
                'coverage_type' => (string) $period['coverage_type'],
                'coverage_from' => $period['coverage_from'] === null ? null : (string) $period['coverage_from'],
                'coverage_to' => $period['coverage_to'] === null ? null : (string) $period['coverage_to'],
                'run_label' => (string) $period['run_label'],
            ],
            'summary' => [
                'basic_salary' => $summary['basic_salary'],
                'other_earnings' => $summary['other_earnings'],
                'gross_pay' => $summary['gross_pay'],
                'total_deductions' => $summary['total_deductions'],
                'employer_contributions' => $summary['employer_contributions'],
                'net_pay' => $summary['net_pay'],
            ],
            'earnings' => array_map(static fn (array $line): array => [
                'label' => (string) $line['label'],
                'category' => (string) $line['category'],
                'amount' => $line['amount'],
            ], $detail['earnings']),
            'deductions' => array_map(static fn (array $line): array => [
                'label' => (string) $line['label'],
                'category' => (string) $line['category'],
                'amount' => $line['amount'],
                'employer_amount' => $line['employer_amount'] ?? null,
            ], $detail['deductions']),
        ];
    }
}
