<?php

declare(strict_types=1);

namespace App\Services\Report;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RetentionPayrollSummaryReportDataService
{
    public function build(array $filters): array
    {
        $scheduleType = ($filters['schedule_type'] ?? 'regular') === 'weekly' ? 'weekly' : 'regular';

        $query = DB::table('employee_retention_transactions as t')
            ->join('employee as e', 'e.id', '=', 't.employee_id')
            ->leftJoin('employee_retention_settings as s', 's.id', '=', 't.retention_setting_id')
            ->leftJoin('employee_retention_requests as r', 'r.id', '=', 's.retention_request_id')
            ->where('t.transaction_type', 'payroll_deduction')
            ->whereNull('t.withdrawal_request_id')
            ->whereNotExists(function ($reversal): void {
                $reversal->select(DB::raw(1))
                    ->from('employee_retention_transactions as reversal')
                    ->where('reversal.transaction_type', 'reversal')
                    ->whereRaw("reversal.reference_no = CONCAT('reversal:', t.id)");
            })
            ->tap(fn ($q) => $this->scopeCoverageType($q, $scheduleType))
            ->when($filters['month'] ?? null, fn ($q, $v) => $q->where('t.payroll_month', $v))
            ->when($filters['year'] ?? null, fn ($q, $v) => $q->where('t.payroll_year', $v))
            ->when($filters['period_id'] ?? null, fn ($q, $v) => $q->where('t.payroll_period', $v))
            ->when($filters['run_key'] ?? null, fn ($q, $v) => $q->where('t.payroll_run_key', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('e.branch', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('e.dept', $v));
        $rows = $query->groupBy('t.employee_id', 'r.retention_type', 'e.ecode', 'e.fname', 'e.mname', 'e.lname')
            ->orderBy('e.ecode')
            ->get(['t.employee_id', 'r.retention_type', 'e.ecode', 'e.fname', 'e.mname', 'e.lname', DB::raw('SUM(COALESCE(t.amount,0)) as amount'), DB::raw('COUNT(*) as transaction_count'), DB::raw("GROUP_CONCAT(DISTINCT t.retention_setting_id ORDER BY t.retention_setting_id SEPARATOR ',') as setting_ids")]);
        $data = $rows->map(fn ($row) => ['employee_id' => (int) $row->employee_id, 'employee_no' => (string) ($row->ecode ?? ''), 'employee_name' => trim(($row->lname ?? '') . ', ' . ($row->fname ?? '') . ' ' . ($row->mname ?? '')), 'retention_type' => $row->retention_type ? strtoupper((string) $row->retention_type) : 'UNSPECIFIED', 'retention_setting_ids' => (string) ($row->setting_ids ?? ''), 'amount' => round((float) $row->amount, 2), 'transaction_count' => (int) $row->transaction_count])->values()->all();
        return [
            'rows' => $data,
            'total' => round((float) collect($data)->sum('amount'), 2),
            'coverage_title' => $this->coverageTitle($filters, $scheduleType),
        ];
    }

    private function coverageTitle(array $filters, string $scheduleType): string
    {
        if (empty($filters['month']) || empty($filters['year'])) {
            return 'Retention Payroll Deduction Summary';
        }

        $month = \DateTimeImmutable::createFromFormat('!m', (string) (int) $filters['month']);
        $period = (int) ($filters['period_id'] ?? 0);
        $cutoff = $scheduleType === 'weekly'
            ? ($period >= 1 && $period <= 5 ? $period . $this->ordinal($period) . ' Week' : 'All Weeks')
            : match ($period) {
                1 => '15th Cutoff',
                2 => '30th Cutoff',
                3 => '15th and 30th Cutoff',
                default => 'All Cutoffs',
            };

        return sprintf(
            'Retention Payroll Deduction Summary - %s %d - %s (%s)',
            $month?->format('F') ?: (string) $filters['month'],
            (int) $filters['year'], $cutoff,
            $scheduleType === 'weekly' ? 'Weekly' : 'Regular Cut-Off'
        );
    }

    private function scopeCoverageType($query, string $scheduleType): void
    {
        if (!Schema::hasColumn('employee_retention_transactions', 'payroll_coverage_type')) {
            return;
        }

        if ($scheduleType === 'weekly') {
            $query->where('t.payroll_coverage_type', 'weekly');
            return;
        }

        $query->where(function ($scope): void {
            $scope->whereNull('t.payroll_coverage_type')
                ->orWhereIn('t.payroll_coverage_type', ['cutoff', 'custom', 'regular'])
                ->orWhere('t.payroll_coverage_type', '');
        });
    }

    private function ordinal(int $number): string
    {
        return match ($number % 100) {
            11, 12, 13 => 'th',
            default => match ($number % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            },
        };
    }
}
