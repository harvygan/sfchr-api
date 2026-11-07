<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\EmployeeRetentionSetting;
use Illuminate\Support\Facades\DB;

class RetentionAuthorizationReportDataService
{
    public function build(array $filters = []): array
    {
        $status = $filters['status'] ?? 'all';
        $keyword = trim((string) ($filters['employee'] ?? ''));

        $transactionSummary = DB::table('employee_retention_transactions')
            ->select('employee_id', DB::raw('COALESCE(SUM(amount), 0) as current_balance'), DB::raw("COALESCE(SUM(CASE WHEN transaction_type = 'payroll_deduction' THEN amount ELSE 0 END), 0) as total_saved"), DB::raw("COALESCE(SUM(CASE WHEN transaction_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawn"))
            ->groupBy('employee_id');

        $rows = DB::table('employee_retention_requests as rr')
            ->leftJoin('employee as e', 'e.id', '=', 'rr.employee_id')
            ->leftJoin('employee_retention_settings as rs', 'rs.id', '=', 'rr.approved_setting_id')
            ->leftJoin('muser as u', 'u.id', '=', 'rr.requested_by_user_id')
            ->leftJoinSub($transactionSummary, 'rt', fn ($join) => $join->on('rt.employee_id', '=', 'rr.employee_id'))
            ->when($status !== 'all', function ($q) use ($status) {
                if ($status === EmployeeRetentionSetting::STATUS_STOPPED) {
                    $q->where('rs.status', EmployeeRetentionSetting::STATUS_STOPPED);
                    return;
                }

                $q->where('rr.status', $status);
            })
            ->when(!empty($filters['date_from']), fn ($q) => $q->whereDate('rr.created_at', '>=', $filters['date_from']))
            ->when(!empty($filters['date_to']), fn ($q) => $q->whereDate('rr.created_at', '<=', $filters['date_to']))
            ->when(!empty($filters['branch_id']), fn ($q) => $q->where('e.branch', (int) $filters['branch_id']))
            ->when(!empty($filters['department_id']), fn ($q) => $q->where('e.dept', (int) $filters['department_id']))
            ->when($keyword !== '', function ($q) use ($keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $like = "%{$keyword}%";
                    $sub->where('rr.reference_no', 'like', $like)->orWhere('rr.employee_name_snapshot', 'like', $like)->orWhere('rr.employee_code_snapshot', 'like', $like)->orWhere('e.ecode', 'like', $like)->orWhere('e.fname', 'like', $like)->orWhere('e.mname', 'like', $like)->orWhere('e.lname', 'like', $like);
                });
            })
            ->orderByDesc('rr.id')
            ->get(['rr.id', 'rr.reference_no', 'rr.deduction_amount', 'rr.deduction_percentage', 'rr.deduction_method', 'rr.total_amount', 'rr.retention_type', 'rr.request_origin', 'rr.payment_schedule', 'rr.start_month', 'rr.start_year', 'rr.start_pay_period', 'rr.status', 'rr.created_at', 'rr.employee_approved_at', 'rr.employee_name_snapshot', 'rr.employee_code_snapshot', 'rr.department_snapshot', 'rs.status as retention_setting_status', 'e.ecode', 'e.fname', 'e.mname', 'e.lname', 'u.fullname as created_by_fullname', 'u.username as created_by_username', DB::raw('COALESCE(rt.current_balance, 0) as current_balance'), DB::raw('COALESCE(rt.total_saved, 0) as total_saved'), DB::raw('COALESCE(rt.total_withdrawn, 0) as total_withdrawn')]);

        $data = $rows->map(function ($row) {
            $status = $row->retention_setting_status === EmployeeRetentionSetting::STATUS_STOPPED
                ? EmployeeRetentionSetting::STATUS_STOPPED
                : $row->status;

            return [
                'id' => (int) $row->id,
                'reference_no' => (string) $row->reference_no,
                'employee_code' => (string) ($row->employee_code_snapshot ?: ($row->ecode ?? '')),
                'employee_name' => (string) ($row->employee_name_snapshot ?: trim(collect([$row->fname, $row->mname, $row->lname])->filter()->implode(' '))),
                'department' => (string) ($row->department_snapshot ?? ''),
                'retention_type' => $row->retention_type ? ucfirst((string) $row->retention_type) : 'Unspecified',
                'source' => $row->request_origin === 'employee_filed' ? 'Employee Filed' : ($row->request_origin === 'admin_created' ? 'HR Filed' : 'Unspecified'),
                'frequency' => (string) ($row->payment_schedule ?? ''),
                'deduction_amount' => (float) $row->deduction_amount,
                'deduction_percentage' => $row->deduction_percentage !== null ? (float) $row->deduction_percentage : null,
                'deduction_method' => (string) $row->deduction_method,
                'deduction_display' => (string) $row->deduction_method === 'percentage'
                    ? rtrim(rtrim(number_format((float) $row->deduction_percentage, 4, '.', ''), '0'), '.') . '% of Gross Income'
                    : number_format((float) $row->deduction_amount, 2),
                'total_amount' => $row->total_amount !== null ? (float) $row->total_amount : null,
                'status' => (string) $status,
                'created_at' => $row->created_at ? (string) $row->created_at : '',
                'approval_date' => $row->employee_approved_at ? (string) $row->employee_approved_at : '',
                'created_by' => (string) ($row->created_by_fullname ?: ($row->created_by_username ?? '')),
                'current_balance' => (float) $row->current_balance,
                'total_saved' => (float) $row->total_saved,
                'total_withdrawn' => abs((float) $row->total_withdrawn),
            ];
        })->values()->all();

        return [
            'rows' => $data,
            'total_deduction' => round((float) collect($data)
                ->where('deduction_method', '!=', 'percentage')
                ->sum('deduction_amount'), 2),
        ];
    }
}
