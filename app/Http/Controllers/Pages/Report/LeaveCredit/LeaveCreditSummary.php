<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;

class LeaveCreditSummary extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::orderBy('name')->get(['id', 'name']);

        return view('pages.report.LeaveCredit.summary', compact('branches', 'departments'));
    }

    public function list(Request $request)
    {
        $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'year' => ['nullable', 'digits:4'],
        ]);

        $year = (int) ($request->year ?: now()->year);

        $employees = EmployeeModel::query()
            ->with([
                'branchDetail:id,name',
                'department:id,name',
            ])
            ->where('emrem', 1)
            ->when($request->branch_id, function ($query) use ($request) {
                $query->where('branch', $request->branch_id);
            })
            ->when($request->department_id, function ($query) use ($request) {
                $query->where('dept', $request->department_id);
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

        $used = DB::table('leaveconsume')
            ->selectRaw('
                emid,
                COALESCE(SUM(vl), 0) as used_vl,
                COALESCE(SUM(sl), 0) as used_sl
            ')
            ->whereYear('datefile', $year)
            ->whereIn('emid', $dtrIds)
            ->groupBy('emid')
            ->get()
            ->keyBy('emid');

        $data = $employees->map(function ($employee) use ($credits, $used) {
            $dtrId = $employee->dtrid;

            $credit = $credits->get($dtrId);
            $usedRec = $used->get($dtrId);

            $prevRemVl = (float) ($credit->remvleave ?? 0);
            $prevRemSl = (float) ($credit->remsleave ?? 0);
            $monthlyVl = (float) ($credit->vacleave ?? 0);
            $monthlySl = (float) ($credit->sickleave ?? 0);
            $monthEffect = (int) ($credit->montheffect ?? 0);

            $monthsRemaining = ($monthEffect <= 0) ? 12 : max(13 - $monthEffect, 0);

            $annually = ($monthlyVl + $monthlySl) * $monthsRemaining;
            $total = $prevRemVl + $prevRemSl + $annually;

            $usedVl = (float) ($usedRec->used_vl ?? 0);
            $usedSl = (float) ($usedRec->used_sl ?? 0);

            $remainingVl = max(($prevRemVl + ($monthlyVl * $monthsRemaining)) - $usedVl, 0);
            $remainingSl = max(($prevRemSl + ($monthlySl * $monthsRemaining)) - $usedSl, 0);
            $remLeave = $remainingVl + $remainingSl;

            $employeeName = trim(
                ($employee->lname ?? '') . ', ' .
                ($employee->fname ?? '') .
                (!empty($employee->mname) ? ' ' . $employee->mname : '')
            );

            return [
                'employee_id' => $employee->id,
                'employee_name' => $employeeName,
                'branch' => $employee->branchDetail->name ?? '',
                'department' => $employee->department->name ?? '',
                'prev_rem_vl' => $prevRemVl,
                'prev_rem_sl' => $prevRemSl,
                'monthly_vl' => $monthlyVl,
                'monthly_sl' => $monthlySl,
                'annually' => $annually,
                'total' => $total,
                'used_vl' => $usedVl,
                'used_sl' => $usedSl,
                'rem_leave' => $remLeave,
            ];
        });

        return response()->json([
            'data' => $data,
        ]);
    }

    public function download(Request $request)
    {
        $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'year' => ['nullable', 'digits:4'],
        ]);

        $year = (int) ($request->year ?: now()->year);

        $employees = EmployeeModel::query()
            ->with([
                'branchDetail:id,name',
                'department:id,name',
            ])
            ->where('emrem', 1)
            ->when($request->branch_id, function ($query) use ($request) {
                $query->where('branch', $request->branch_id);
            })
            ->when($request->department_id, function ($query) use ($request) {
                $query->where('dept', $request->department_id);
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

        $used = DB::table('leaveconsume')
            ->selectRaw('
                emid,
                COALESCE(SUM(vl), 0) as used_vl,
                COALESCE(SUM(sl), 0) as used_sl
            ')
            ->whereYear('datefile', $year)
            ->whereIn('emid', $dtrIds)
            ->groupBy('emid')
            ->get()
            ->keyBy('emid');

        $rows = $employees->map(function ($employee) use ($credits, $used) {
            $dtrId = $employee->dtrid;

            $credit = $credits->get($dtrId);
            $usedRec = $used->get($dtrId);

            $prevRemVl = (float) ($credit->remvleave ?? 0);
            $prevRemSl = (float) ($credit->remsleave ?? 0);
            $monthlyVl = (float) ($credit->vacleave ?? 0);
            $monthlySl = (float) ($credit->sickleave ?? 0);
            $monthEffect = (int) ($credit->montheffect ?? 0);

            $monthsRemaining = ($monthEffect <= 0) ? 12 : max(13 - $monthEffect, 0);

            $annually = ($monthlyVl + $monthlySl) * $monthsRemaining;
            $total = $prevRemVl + $prevRemSl + $annually;

            $usedVl = (float) ($usedRec->used_vl ?? 0);
            $usedSl = (float) ($usedRec->used_sl ?? 0);

            $remainingVl = max(($prevRemVl + ($monthlyVl * $monthsRemaining)) - $usedVl, 0);
            $remainingSl = max(($prevRemSl + ($monthlySl * $monthsRemaining)) - $usedSl, 0);
            $remLeave = $remainingVl + $remainingSl;

            $employeeName = trim(
                ($employee->lname ?? '') . ', ' .
                ($employee->fname ?? '') .
                (!empty($employee->mname) ? ' ' . $employee->mname : '')
            );

            return [
                'employee_name' => $employeeName,
                'prev_rem_vl' => $prevRemVl,
                'prev_rem_sl' => $prevRemSl,
                'monthly_vl' => $monthlyVl,
                'monthly_sl' => $monthlySl,
                'annually' => $annually,
                'total' => $total,
                'used_vl' => $usedVl,
                'used_sl' => $usedSl,
                'rem_leave' => $remLeave,
            ];
        });

        $fileName = 'leave_credit_summary_' . $year . '.csv';

        return response()->streamDownload(function () use ($rows, $year) {
            $handle = fopen('php://output', 'w');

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
                    $row['prev_rem_vl'],
                    $row['prev_rem_sl'],
                    $row['monthly_vl'],
                    $row['monthly_sl'],
                    $row['annually'],
                    $row['total'],
                    $row['used_vl'],
                    $row['used_sl'],
                    $row['rem_leave'],
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv',
        ]);
    }
}