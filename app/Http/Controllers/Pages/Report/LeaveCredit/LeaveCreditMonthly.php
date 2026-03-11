<?php

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\DepartmentModel;

class LeaveCreditMonthly extends Controller
{
    public function index()
    {
        $departments = DepartmentModel::orderBy('name')->get(['id', 'name']);

        return view('pages.report.LeaveCredit.monthly', compact('departments'));
    }

    public function list(Request $request)
    {
        $request->validate([
            'department_id' => ['nullable', 'integer'],
            'month' => ['nullable', 'digits:2'],
            'year' => ['nullable', 'digits:4'],
        ]);

        $departmentId = $request->department_id;
        $month = $request->month ?: now()->format('m');
        $year = $request->year ?: now()->format('Y');

        $rows = DB::table('leaveconsume as lc')
            ->join('leavefile as lf', 'lf.id', '=', 'lc.leavefile')
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->when($departmentId, function ($query) use ($departmentId) {
                $query->where('e.dept', $departmentId);
            })
            ->whereYear('lc.datefile', $year)
            ->whereMonth('lc.datefile', $month)
            ->groupBy('lf.emid', 'e.id', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->selectRaw('
                e.id as employee_id,
                e.lname,
                e.fname,
                e.mname,
                COALESCE(SUM(lc.vl), 0) as vacation_leave,
                COALESCE(SUM(lc.sl), 0) as sick_leave
            ')
            ->get();

        $data = $rows->map(function ($row) {
            $middle = $row->mname ? ' ' . $row->mname : '';

            return [
                'employee_id' => $row->employee_id,
                'employee_name' => trim($row->lname . ', ' . $row->fname . $middle),
                'vacation_leave' => (float) $row->vacation_leave,
                'sick_leave' => (float) $row->sick_leave,
            ];
        });

        return response()->json([
            'data' => $data,
        ]);
    }

    public function download(Request $request)
    {
        $request->validate([
            'department_id' => ['nullable', 'integer'],
            'month' => ['nullable', 'digits:2'],
            'year' => ['nullable', 'digits:4'],
        ]);

        $departmentId = $request->department_id;
        $month = $request->month ?: now()->format('m');
        $year = $request->year ?: now()->format('Y');

        $rows = DB::table('leaveconsume as lc')
            ->join('leavefile as lf', 'lf.id', '=', 'lc.leavefile')
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->when($departmentId, function ($query) use ($departmentId) {
                $query->where('e.dept', $departmentId);
            })
            ->whereYear('lc.datefile', $year)
            ->whereMonth('lc.datefile', $month)
            ->groupBy('lf.emid', 'e.id', 'e.lname', 'e.fname', 'e.mname')
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->selectRaw('
                e.id as employee_id,
                e.lname,
                e.fname,
                e.mname,
                COALESCE(SUM(lc.vl), 0) as vacation_leave,
                COALESCE(SUM(lc.sl), 0) as sick_leave
            ')
            ->get();

        $fileName = 'leave_credit_monthly_' . $year . '_' . $month . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['No.', 'Employee Name', 'Vacation Leave', 'Sick Leave']);

            foreach ($rows as $index => $row) {
                $middle = $row->mname ? ' ' . $row->mname : '';
                $employeeName = trim($row->lname . ', ' . $row->fname . $middle);

                fputcsv($handle, [
                    $index + 1,
                    $employeeName,
                    (float) $row->vacation_leave,
                    (float) $row->sick_leave,
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv',
        ]);
    }
}