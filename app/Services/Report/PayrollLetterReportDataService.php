<?php

declare(strict_types=1);

namespace App\Services\Report;

use Illuminate\Support\Facades\DB;

class PayrollLetterReportDataService
{
    public function build(array $filters): array
    {
        $rows = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->join('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id'])
            ->where('pr.onhold', $filters['on_hold'] ?? 0)
            ->where('e.emrem', 1)
            ->where('es.ohs', $filters['on_hold'] ?? 0)
            ->whereNotNull('e.bankacc')
            ->where('e.bankacc', '<>', '')
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('e.branch', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('e.dept', $v))
            ->when(($filters['payroll_coverage_type'] ?? 'cutoff') === 'cutoff', function ($q) use ($filters): void {
                $q->where(function ($scope): void {
                    $scope->whereNull('pr.payroll_coverage_type')
                        ->orWhere('pr.payroll_coverage_type', 'cutoff');
                });
                if (! empty($filters['base_date_from'])) {
                    $q->where('pr.payroll_coverage_from', $filters['base_date_from']);
                }
                if (! empty($filters['base_date_to'])) {
                    $q->where('pr.payroll_coverage_to', $filters['base_date_to']);
                }
            })
            ->when(($filters['payroll_coverage_type'] ?? 'cutoff') !== 'cutoff', function ($q) use ($filters): void {
                $q->where('pr.payroll_coverage_type', $filters['payroll_coverage_type']);
                if (! empty($filters['base_date_from'])) {
                    $q->where('pr.payroll_coverage_from', $filters['base_date_from']);
                }
                if (! empty($filters['base_date_to'])) {
                    $q->where('pr.payroll_coverage_to', $filters['base_date_to']);
                }
            })
            ->groupBy('pr.emid', 'e.ecode', 'e.bankacc', 'e.fname', 'e.mname', 'e.lname', 'd.name', 'p.title')
            ->orderBy('d.name')->orderBy('e.lname')->orderBy('e.fname')->orderBy('e.mname')
            ->get([
                'pr.emid as employee_id', 'e.ecode as employee_no', 'e.bankacc as account_no',
                'e.fname', 'e.mname', 'e.lname', 'd.name as department', 'p.title as position',
                DB::raw('SUM(CASE WHEN pr.paytype = 1 THEN COALESCE(pr.eeamt,0) ELSE 0 END) as salary'),
                DB::raw('SUM(CASE WHEN pr.paytype IN (2,3) THEN COALESCE(pr.eeamt,0) ELSE 0 END) as benefits'),
                DB::raw('SUM(CASE WHEN pr.paytype IN (4,5,6,7) THEN COALESCE(pr.eeamt,0) ELSE 0 END) as deductions'),
            ]);

        $mapped = $rows->map(function ($row): array {
            return $this->normalizeRow($row);
        })->filter(static fn (array $row): bool => $row['amount'] > 0)->values();

        return [
            'rows' => $mapped->all(),
            'employee_count' => $mapped->count(),
            'department_count' => $mapped->pluck('department')->unique()->count(),
            'total' => round((float) $mapped->sum('amount'), 2),
        ];
    }

    public function normalizeRow(object $row): array
    {
            $salary = round((float) $row->salary, 2);
            $benefits = round((float) $row->benefits, 2);
            $deductions = round((float) $row->deductions, 2);
            $amount = round($salary + $benefits - $deductions, 2);

            return [
                'employee_id' => (int) $row->employee_id,
                'employee_no' => (string) ($row->employee_no ?? ''),
                'employee_name' => trim(($row->lname ?? '') . ', ' . ($row->fname ?? '') . ' ' . ($row->mname ?? '')),
                'department' => trim((string) ($row->department ?? '')) !== '' ? (string) $row->department : 'Unassigned',
                'position' => trim((string) ($row->position ?? '')) !== '' ? (string) $row->position : 'Unassigned',
                'account_no' => (string) ($row->account_no ?? ''),
                'salary' => $salary,
                'benefits' => $benefits,
                'deductions' => $deductions,
                'amount' => $amount,
                'finalized_amount' => $amount,
                'thru' => 'ATM',
            ];
    }
}
