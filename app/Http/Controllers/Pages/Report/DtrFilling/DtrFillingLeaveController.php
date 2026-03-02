<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrFillingLeaveController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        return view('pages.report.DTRFilling.leave', compact(
            'branches', 
            'departments'
        ));
    }

    /**
     * List leave filings (for AJAX / DataTables)
     */
    public function list(Request $request)
    {
        $query = DB::table('empleave as l')
            ->join('employee as e', 'e.id', '=', 'l.emid')
            ->select(
                DB::raw('COALESCE(e.lname, "") as lname'),
                DB::raw('COALESCE(e.fname, "") as fname'),
                DB::raw('COALESCE(l.filing_date, NULL) as filing_date'),
                DB::raw('COALESCE(l.purpose, "") as purpose'),
                DB::raw('COALESCE(l.date_from, NULL) as date_from'),
                DB::raw('COALESCE(l.date_to, NULL) as date_to'),
                DB::raw('
                    CASE 
                        WHEN l.date_from IS NOT NULL 
                         AND l.date_to IS NOT NULL
                        THEN DATEDIFF(l.date_to, l.date_from) + 1
                        ELSE 0
                    END as no_of_days
                ')
            );

        // Filters (safe checks)
        if (!empty($request->date_from)) {
            $query->whereDate('l.filing_date', '>=', $request->date_from);
        }

        if (!empty($request->date_to)) {
            $query->whereDate('l.filing_date', '<=', $request->date_to);
        }

        if (!empty($request->branch)) {
            $query->where('e.branch', $request->branch);
        }

        if (!empty($request->department)) {
            $query->where('e.dept', $request->department);
        }

        if (!empty($request->employee)) {
            $query->where(function($q) use ($request) {
                $q->where('e.lname', 'like', '%'.$request->employee.'%')
                  ->orWhere('e.fname', 'like', '%'.$request->employee.'%');
            });
        }

        $leaves = $query->orderBy('l.filing_date', 'desc')
            ->get()
            ->map(function($item){

                $lname = $item->lname ?? '';
                $fname = $item->fname ?? '';

                $item->employee_name = trim($lname . ', ' . $fname);

                $item->purpose      = $item->purpose ?? '';
                $item->filing_date  = $item->filing_date ?? null;
                $item->date_from    = $item->date_from ?? null;
                $item->date_to      = $item->date_to ?? null;
                $item->no_of_days   = $item->no_of_days ?? 0;

                return $item;
            });

        return response()->json([
            'data' => $leaves ?? []
        ]);
    }
}
