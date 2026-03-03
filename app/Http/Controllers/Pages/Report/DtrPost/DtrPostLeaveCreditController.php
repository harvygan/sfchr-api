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

        // ✅ FIX: Many leavecreditrec rows have leavefile=0, but recid holds the leavefile id.
        // Join leavefile using IF(leavefile>0, leavefile, recid)
        $query = DB::table('leavecreditrec as lcr')
            ->join('leavefile as lf', function ($join) {
                $join->on('lf.id', '=', DB::raw('IF(lcr.leavefile > 0, lcr.leavefile, lcr.recid)'));
            })
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->selectRaw("
                e.id as employee_id,
                e.lname,
                e.fname,
                e.mname,
                lcr.sickrec,
                lcr.vacrec,
                lcr.postad,
                lf.filingdate
            ")
            ->when($month, fn($q) => $q->whereMonth('lf.filingdate', $month))
            ->when($year, fn($q) => $q->whereYear('lf.filingdate', $year));

        $data = $query->orderBy('e.lname')->get()->map(function ($r) {
            $name = trim(($r->lname ?? '') . ', ' . ($r->fname ?? '') . (empty($r->mname) ? '' : ', ' . $r->mname));
            return [
                'employee_name'  => $name ?: 'N/A',
                'sick_leave'     => $r->sickrec ?? 0,
                'vacation_leave' => $r->vacrec ?? 0,
                'post_date'      => $r->filingdate ?? null,
                'postad'         => $r->postad ?? 0,
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function download(Request $request)
    {
        $month = $request->query('month');
        $year  = $request->query('year');

        $query = DB::table('leavecreditrec as lcr')
            ->join('leavefile as lf', function ($join) {
                $join->on('lf.id', '=', DB::raw('IF(lcr.leavefile > 0, lcr.leavefile, lcr.recid)'));
            })
            ->join('employee as e', 'e.id', '=', 'lf.emid')
            ->selectRaw("
                e.lname,
                e.fname,
                e.mname,
                lcr.sickrec,
                lcr.vacrec,
                lf.filingdate
            ")
            ->when($month, fn($q) => $q->whereMonth('lf.filingdate', $month))
            ->when($year, fn($q) => $q->whereYear('lf.filingdate', $year))
            ->orderBy('e.lname');

        $rows = $query->get();

        return response()->stream(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Employee Name', 'Sick Leave', 'Vacation Leave', 'Filing Date']);

            foreach ($rows as $r) {
                $name = trim(($r->lname ?? '') . ', ' . ($r->fname ?? '') . (empty($r->mname) ? '' : ', ' . $r->mname));
                fputcsv($file, [
                    $name ?: 'N/A',
                    $r->sickrec ?? 0,
                    $r->vacrec ?? 0,
                    $r->filingdate ?? '',
                ]);
            }

            fclose($file);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename=leave_credits.csv',
        ]);
    }
}