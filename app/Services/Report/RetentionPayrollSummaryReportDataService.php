<?php

declare(strict_types=1);

namespace App\Services\Report;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class RetentionPayrollSummaryReportDataService
{
    public function build(array $filters): array
    {
        $query = DB::table('employee_retention_transactions as t')
            ->join('employee as e', 'e.id', '=', 't.employee_id')
            ->leftJoin('employee_retention_settings as s', 's.id', '=', 't.retention_setting_id')
            ->leftJoin('employee_retention_requests as r', 'r.id', '=', 's.retention_request_id')
            ->where('t.transaction_type', 'payroll_deduction')
            ->whereNull('t.withdrawal_request_id')
            ->when($filters['month'] ?? null, fn ($q, $v) => $q->where('t.payroll_month', $v))
            ->when($filters['year'] ?? null, fn ($q, $v) => $q->where('t.payroll_year', $v))
            ->when($filters['period_id'] ?? null, fn ($q, $v) => $q->where('t.payroll_period', $v))
            ->when($filters['run_key'] ?? null, fn ($q, $v) => $q->where('t.payroll_run_key', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('e.branch', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('e.dept', $v));
        if (!empty($filters['date_from'])) {
            $query->where(function ($q) use ($filters) {
                $q->whereDate('t.payroll_coverage_to', '>=', $filters['date_from'])->orWhereNull('t.payroll_coverage_to');
            });
        }
        if (!empty($filters['date_to'])) {
            $query->where(function ($q) use ($filters) {
                $q->whereDate('t.payroll_coverage_from', '<=', $filters['date_to'])->orWhereNull('t.payroll_coverage_from');
            });
        }
        $rows = $query->groupBy('t.employee_id', 'r.retention_type', 'e.ecode', 'e.fname', 'e.mname', 'e.lname')
            ->orderBy('e.ecode')
            ->get(['t.employee_id', 'r.retention_type', 'e.ecode', 'e.fname', 'e.mname', 'e.lname', DB::raw('SUM(COALESCE(t.amount,0)) as amount'), DB::raw('COUNT(*) as transaction_count'), DB::raw("GROUP_CONCAT(DISTINCT t.retention_setting_id ORDER BY t.retention_setting_id SEPARATOR ',') as setting_ids")]);
        $data = $rows->map(fn ($row) => ['employee_id' => (int) $row->employee_id, 'employee_no' => (string) ($row->ecode ?? ''), 'employee_name' => trim(($row->lname ?? '') . ', ' . ($row->fname ?? '') . ' ' . ($row->mname ?? '')), 'retention_type' => $row->retention_type ? strtoupper((string) $row->retention_type) : 'UNSPECIFIED', 'retention_setting_ids' => (string) ($row->setting_ids ?? ''), 'amount' => round((float) $row->amount, 2), 'transaction_count' => (int) $row->transaction_count])->values()->all();
        return ['rows' => $data, 'total' => round((float) collect($data)->sum('amount'), 2), 'coverage_title' => $this->coverageTitle($filters)];
    }

    private function coverageTitle(array $filters): string
    {
        $from = !empty($filters['date_from']) ? Carbon::parse($filters['date_from']) : null;
        $to = !empty($filters['date_to']) ? Carbon::parse($filters['date_to']) : null;
        if (!$from && !empty($filters['month']) && !empty($filters['year'])) {
            $from = Carbon::create((int) $filters['year'], (int) $filters['month'], ($filters['period_id'] ?? null) == 2 ? 16 : 1);
            $to = ($filters['period_id'] ?? null) == 2 ? $from->copy()->endOfMonth() : $from->copy()->day(15);
        }
        if (!$from) return 'Retention Payroll Deduction Summary';
        $fromText = $from->format('F j');
        $toText = $to ? ($from->year === $to->year ? ($from->month === $to->month ? $to->format('j') : $to->format('F j')) : $to->format('F j, Y')) : $from->format('j');
        return 'Retention as of ' . $fromText . '-' . $toText . ', ' . ($to?->year ?? $from->year);
    }
}
