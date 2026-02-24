<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class PayslipController extends Controller
{
    // Payslip report page
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        return view('pages.report.payslip', compact('branches', 'departments'));
    }

    // Payslip summary list (for DataTable)
    public function list(Request $request)
    {
        $branchId = $request->branch_id;
        $deptId   = $request->department_id;
        $month    = $request->month;
        $year     = $request->year;
        $onHold   = (int)($request->on_hold ?? 0); // 1 = include on hold

        // =============================
        // 1) pick latest emsalary row per employee
        // =============================
        $salLatest = DB::table('emsalary')
            ->selectRaw('emid, MAX(id) AS max_id')
            ->groupBy('emid');

        // =============================
        // 2) Base employee query
        // =============================
        $query = DB::table('employee as e')
            ->where('e.emrem', 1); // active only

        if ($branchId) $query->where('e.branch', $branchId);
        if ($deptId)   $query->where('e.dept', $deptId);

        // =============================
        // 3) Join salary (emsalary -> salarygrade)
        // =============================
        $query
            ->leftJoinSub($salLatest, 'sl', function ($join) {
                $join->on('sl.emid', '=', 'e.id');
            })
            ->leftJoin('emsalary as es', 'es.id', '=', 'sl.max_id')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid');

        // On hold filter:
        // if checkbox NOT checked => exclude on hold (ohs=1)
        if (!$onHold) {
            $query->where(function ($q) {
                $q->whereNull('es.ohs')->orWhere('es.ohs', 0);
            });
        }

        // =============================
        // 4) Aggregates (month/year aware where needed)
        // =============================
        $query
            ->leftJoinSub("SELECT emid, SUM(amt) total FROM embenefit GROUP BY emid", 'ben', 'ben.emid', '=', 'e.id')
            ->leftJoinSub("SELECT emid, SUM(amt) total FROM embenefitadjust WHERE mnth = '$month' AND yr = '$year' GROUP BY emid", 'benadj', 'benadj.emid', '=', 'e.id')

            // overtime is month/year based in emotadd (paymon/payyr)
            ->leftJoinSub("SELECT emid, SUM(payeeamt) total FROM emotadd WHERE paymon = '$month' AND payyr = '$year' GROUP BY emid", 'ot', 'ot.emid', '=', 'e.id')

            ->leftJoinSub("SELECT emid, SUM(eeamt + dextra) total FROM emdeduc GROUP BY emid", 'ded', 'ded.emid', '=', 'e.id')
            ->leftJoinSub("SELECT emid, SUM(amt) total FROM emdeducadjust WHERE mnth = '$month' AND yr = '$year' GROUP BY emid", 'dedadj', 'dedadj.emid', '=', 'e.id')

            // late is month/year based in emlatededuc (paymon/payyr)
            ->leftJoinSub("SELECT emid, SUM(payeeamt) total FROM emlatededuc WHERE paymon = '$month' AND payyr = '$year' GROUP BY emid", 'late', 'late.emid', '=', 'e.id')

            // loan amortization (optional: restrict loanstatus=0 if you want active only)
            ->leftJoinSub("SELECT employee emid, SUM(amortization) total FROM emloan WHERE loanstatus = 0 GROUP BY employee", 'loan', 'loan.emid', '=', 'e.id');

        // =============================
        // 5) Select columns for your table
        // =============================
        $rows = $query
            ->select(
                'e.id',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname',

                // Salary from salarygrade
                DB::raw('COALESCE(sg.sgamount,0) AS salary'),

                // Overtime
                DB::raw('COALESCE(ot.total,0) AS overtime'),

                // Benefits
                DB::raw('COALESCE(ben.total,0) + COALESCE(benadj.total,0) AS benefits'),

                // Deduction
                DB::raw('COALESCE(ded.total,0) + COALESCE(dedadj.total,0) + COALESCE(late.total,0) + COALESCE(loan.total,0) AS deduction')
            )
            ->orderBy('e.lname')
            ->get();

        // =============================
        // 6) Format JSON response
        // =============================
        $data = [];
        foreach ($rows as $r) {
            $salary    = (float)($r->salary ?? 0);
            $overtime  = (float)($r->overtime ?? 0);
            $benefits  = (float)($r->benefits ?? 0);
            $deduction = (float)($r->deduction ?? 0);

            $total = ($salary + $overtime + $benefits) - $deduction;

            $data[] = [
                'id'            => $r->id ?? '',
                'acct_no'       => $r->bankacc ?? '',
                'employee_name' => trim(($r->lname ?? '') . ', ' . ($r->fname ?? '') . ' ' . ($r->mname ?? '')) ?: 'N/A',

                // columns for your screenshot
                'salary'    => $salary,
                'overtime'  => $overtime,
                'benefits'  => $benefits,
                'deduction' => $deduction,
                'total'     => $total,
            ];
        }

        return response()->json(['data' => $data]);
    }

    // Download payslip CSV
    public function download(Request $request)
    {
        // call list() to reuse same computed data
        $res = $this->list($request)->getData();
        $data = $res->data ?? [];

        $filename = 'payslip.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=$filename",
        ];

        $callback = function () use ($data) {
            $file = fopen('php://output', 'w');

            // ✅ matches your table columns
            fputcsv($file, ['Acct #', 'Employee', 'Salary', 'Overtime', 'Benefits', 'Deduction', 'Total']);

            foreach ($data as $row) {
                // NOTE: $row is stdClass because getData()
                fputcsv($file, [
                    $row->acct_no ?? '',
                    $row->employee_name ?? 'N/A',
                    $row->salary ?? 0,
                    $row->overtime ?? 0,
                    $row->benefits ?? 0,
                    $row->deduction ?? 0,
                    $row->total ?? 0,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}