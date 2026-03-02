<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrPostLeaveCreditController extends Controller
{
    public function list(Request $request)
    {
        $month = $request->month;
        $year  = $request->year;

        $query = DB::table('leavecreditrec as lcr')
            ->join('leavefile as lf', 'lf.id', '=', 'lcr.leavefile')
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->select('e.id', 'e.lname', 'e.fname', 'lcr.sickrec', 'lcr.vacrec', 'lcr.postad')
            ->when($month, fn($q) => $q->whereMonth('lf.filingdate', $month))
            ->when($year, fn($q) => $q->whereYear('lf.filingdate', $year));

        $data = $query->orderBy('e.lname')->get()->map(function($l){
            return [
                'employee_name'  => trim(($l->lname ?? '') . ', ' . ($l->fname ?? '')) ?: 'N/A',
                'sick_leave'     => $l->sickrec ?? 0,
                'vacation_leave' => $l->vacrec ?? 0,
                'post_date'      => $l->postad ?? 'N/A',
            ];
        });

        return response()->json([
            'data' => $data
        ]);
    }

    public function download(Request $request)
    {
        $month = $request->query('month');
        $year  = $request->query('year');

        $query = DB::table('leavecreditrec as lcr')
            ->join('leavefile as lf', 'lf.id', '=', 'lcr.leavefile')
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->select('e.id', 'e.lname', 'e.fname', 'lcr.sickrec', 'lcr.vacrec', 'lcr.postad')
            ->when($month, fn($q) => $q->whereMonth('lf.filingdate', $month))
            ->when($year, fn($q) => $q->whereYear('lf.filingdate', $year));

        $leaves = $query->orderBy('e.lname')->get()->map(function($l){
            return [
                'employee_name'  => trim(($l->lname ?? '') . ', ' . ($l->fname ?? '')) ?: 'N/A',
                'sick_leave'     => $l->sickrec ?? 0,
                'vacation_leave' => $l->vacrec ?? 0,
                'post_date'      => $l->postad ?? 'N/A',
            ];
        });

        // Build CSV content
        $csv = "Employee Name,Sick Leave,Vacation Leave,Post Date\n";
        foreach ($leaves as $l) {
            $csv .= "\"{$l['employee_name']}\",{$l['sick_leave']},{$l['vacation_leave']},{$l['post_date']}\n";
        }

        $filename = "leave_credits_{$year}_{$month}.csv";

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename={$filename}"
        ]);
    }
}
