<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RetentionReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:report retention view');
    }

    public function index(): View
    {
        return view('pages.report.retention');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));
        $status = $validated['status'] ?? EmployeeRetentionSetting::STATUS_ACTIVE;

        $transactionSummary = DB::table('employee_retention_transactions')
            ->select(
                'employee_id',
                DB::raw('COALESCE(SUM(amount), 0) as current_balance'),
                DB::raw("COALESCE(SUM(CASE WHEN transaction_type = 'payroll_deduction' THEN amount ELSE 0 END), 0) as total_saved"),
                DB::raw("COALESCE(SUM(CASE WHEN transaction_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawn")
            )
            ->groupBy('employee_id');

        $rows = EmployeeRetentionSetting::query()
            ->from('employee_retention_settings as rs')
            ->join('employee as e', 'e.id', '=', 'rs.employee_id')
            ->leftJoinSub($transactionSummary, 'rt', function ($join) {
                $join->on('rt.employee_id', '=', 'rs.employee_id');
            })
            ->when($status !== 'all', function ($query) use ($status) {
                $query->where('rs.status', $status);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('e.ecode', 'like', "%{$keyword}%")
                        ->orWhere('e.fname', 'like', "%{$keyword}%")
                        ->orWhere('e.mname', 'like', "%{$keyword}%")
                        ->orWhere('e.lname', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->get([
                'rs.id',
                'rs.employee_id',
                'rs.deduction_amount',
                'rs.deduction_type',
                'rs.status',
                'rs.started_at',
                'rs.ended_at',
                'e.ecode',
                'e.fname',
                'e.mname',
                'e.lname',
                DB::raw('COALESCE(rt.current_balance, 0) as current_balance'),
                DB::raw('COALESCE(rt.total_saved, 0) as total_saved'),
                DB::raw('COALESCE(rt.total_withdrawn, 0) as total_withdrawn'),
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'employee_id' => (int) $row->employee_id,
                'employee_code' => $row->ecode ?? '',
                'employee_name' => $this->employeeName($row->fname, $row->mname, $row->lname),
                'deduction_amount' => (float) $row->deduction_amount,
                'deduction_type' => $row->deduction_type,
                'status' => $row->status,
                'started_at' => optional($row->started_at)->format('Y-m-d H:i:s'),
                'ended_at' => optional($row->ended_at)->format('Y-m-d H:i:s'),
                'current_balance' => (float) $row->current_balance,
                'total_saved' => (float) $row->total_saved,
                'total_withdrawn' => abs((float) $row->total_withdrawn),
            ])
            ->values();

        return response()->json([
            'status' => true,
            'summary' => [
                'active_employees' => $rows->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)->count(),
                'total_balance' => round((float) $rows->sum('current_balance'), 2),
                'total_saved' => round((float) $rows->sum('total_saved'), 2),
                'total_withdrawn' => round((float) $rows->sum('total_withdrawn'), 2),
            ],
            'data' => $rows,
        ]);
    }

    public function transactions(int $employeeId): JsonResponse
    {
        $rows = EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (EmployeeRetentionTransaction $transaction) => [
                'created_at' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                'transaction_type' => $transaction->transaction_type,
                'amount' => (float) $transaction->amount,
                'running_balance' => (float) $transaction->running_balance,
                'remarks' => $transaction->remarks,
            ]);

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    private function employeeName(?string $firstName, ?string $middleName, ?string $lastName): string
    {
        return trim(collect([$firstName, $middleName, $lastName])->filter()->implode(' '));
    }
}
