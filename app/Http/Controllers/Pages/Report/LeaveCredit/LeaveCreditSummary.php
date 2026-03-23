<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\System\LogHistory;

class LeaveCreditSummary extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report leave credit summary'), 403);

        $branches = ComBranch::orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::orderBy('name')->get(['id', 'name']);

        $this->logHistory('View Leave Credit Summary Page');

        return view('pages.report.LeaveCredit.summary', compact('branches', 'departments'));
    }

    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'year'          => ['nullable', 'integer', 'digits:4'],
        ]);
    }

    private function employeeName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function exportNumber(float|int|string|null $value): string
    {
        $number = (float) ($value ?? 0);

        if ($number == 0.0) {
            return '0';
        }

        return number_format($number, 3, '.', '');
    }

    /**
     * Verified legacy summary logic from:
     * - ps/modules/rptleavecredit/summary/view.php
     * - ps/includes/leavecredit.php
     * - ps/includes/emleavecrrec.php
     *
     * Behavior:
     * - emleaverec keyed by employee.dtrid + yrleave
     * - leavecreditrec keyed by employee.dtrid + yrlv
     * - annually = (monthly_vl + monthly_sl) * 12
     * - total = prev_rem_vl + prev_rem_sl + annually
     * - rem_leave = total - (used_vl + used_sl)
     * - montheffect is NOT used in this report
     */
    private function rows(Request $request)
    {
        $validated = $this->validateFilters($request);
        $year = (int) ($validated['year'] ?? now()->year);

        $employees = EmployeeModel::query()
            ->with([
                'branchDetail:id,name',
                'department:id,name',
            ])
            ->where('emrem', 1)
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('dept', $validated['department_id']);
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get([
                'id',
                'dtrid',
                'ecode',
                'lname',
                'fname',
                'mname',
                'branch',
                'dept',
            ]);

        $dtrIds = $employees->pluck('dtrid')->filter()->unique()->values();

        $credits = DB::table('emleaverec')
            ->where('yrleave', $year)
            ->whereIn('emid', $dtrIds)
            ->get()
            ->keyBy('emid');

        $used = DB::table('leavecreditrec')
            ->selectRaw('
                emdtrid,
                COALESCE(SUM(vacrec), 0) as used_vl,
                COALESCE(SUM(sickrec), 0) as used_sl
            ')
            ->where('yrlv', $year)
            ->whereIn('emdtrid', $dtrIds)
            ->groupBy('emdtrid')
            ->get()
            ->keyBy('emdtrid');

        return $employees->map(function ($employee) use ($credits, $used) {
            $dtrId = $employee->dtrid;

            $credit = $credits->get($dtrId);
            $usedRec = $used->get($dtrId);

            $prevRemVl = (float) ($credit->remvleave ?? 0);
            $prevRemSl = (float) ($credit->remsleave ?? 0);
            $monthlyVl = (float) ($credit->vacleave ?? 0);
            $monthlySl = (float) ($credit->sickleave ?? 0);

            $annually = ($monthlyVl + $monthlySl) * 12;
            $total = $prevRemVl + $prevRemSl + $annually;

            $usedVl = (float) ($usedRec->used_vl ?? 0);
            $usedSl = (float) ($usedRec->used_sl ?? 0);

            $remLeave = $total - ($usedVl + $usedSl);

            return [
                'employee_id'   => $employee->id,
                'employee_name' => $this->employeeName($employee),
                'branch'        => $employee->branchDetail->name ?? '',
                'department'    => $employee->department->name ?? '',
                'prev_rem_vl'   => $prevRemVl,
                'prev_rem_sl'   => $prevRemSl,
                'monthly_vl'    => $monthlyVl,
                'monthly_sl'    => $monthlySl,
                'annually'      => $annually,
                'total'         => $total,
                'used_vl'       => $usedVl,
                'used_sl'       => $usedSl,
                'rem_leave'     => $remLeave,
            ];
        })->values();
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report leave credit summary'), 403);

        $data = $this->rows($request);

        $this->logHistory('Load Leave Credit Summary List');

        return response()->json([
            'data' => $data,
        ]);
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download leave credit summary'), 403);

        $rows = $this->rows($request);
        $validated = $this->validateFilters($request);
        $year = (int) ($validated['year'] ?? now()->year);

        $fileName = 'leave_credit_summary_' . $year . '.csv';

        $this->logHistory('Download Leave Credit Summary Report', 'Download');

        return response()->streamDownload(function () use ($rows, $year) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'No.',
                'Employee Name',
                ($year - 1) . ' Rem. VL',
                ($year - 1) . ' Rem. SL',
                'Monthly VL',
                'Monthly SL',
                'Annually',
                'Total',
                'Used VL',
                'Used SL',
                'Rem. Leave',
            ]);

            foreach ($rows as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['employee_name'],
                    $this->exportNumber($row['prev_rem_vl']),
                    $this->exportNumber($row['prev_rem_sl']),
                    $this->exportNumber($row['monthly_vl']),
                    $this->exportNumber($row['monthly_sl']),
                    $this->exportNumber($row['annually']),
                    $this->exportNumber($row['total']),
                    $this->exportNumber($row['used_vl']),
                    $this->exportNumber($row['used_sl']),
                    $this->exportNumber($row['rem_leave']),
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
            //
        }
    }
}