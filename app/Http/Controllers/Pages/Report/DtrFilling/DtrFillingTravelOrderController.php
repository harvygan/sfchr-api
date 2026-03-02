<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrFillingTravelOrderController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        return view('pages.report.DTRFilling.TravelOrder', compact(
            'branches',
            'departments'
        ));
    }
    
    public function travelOrder()
{
    $branches = ComBranch::orderBy('name')->get();
    $departments = DepartmentModel::orderBy('name')->get();

    return view('pages.report.DTRFilling.TravelOrder', compact('branches', 'departments'));
}

    /**
     * List travel orders with optional filters (AJAX / JSON)
     * NOTE: adjust table/column names to match your DB
     */
    public function list(Request $request)
    {
        /**
         * Change "travelorder" to your real table name if different.
         * If your travel order table has employee id (dtremid/dtrid), we can join employee like OB.
         */
        $query = DB::table('travelorder as t')   // ✅ <-- change if your table is not "travelorder"
            ->leftJoin('employee as e', 'e.dtrid', '=', 't.dtremid') // ✅ if you have dtremid
            ->select(
                't.*',
                DB::raw('COALESCE(e.fname, "") as fname'),
                DB::raw('COALESCE(e.lname, "") as lname'),
                DB::raw('COALESCE(e.branch, NULL) as branch'),
                DB::raw('COALESCE(e.dept, NULL) as dept'),
                DB::raw('COALESCE(t.datefiled, NULL) as datefiled')
            );

        // Filters
        if (!empty($request->date_from)) {
            $query->whereDate('t.datefiled', '>=', $request->date_from);
        }

        if (!empty($request->date_to)) {
            $query->whereDate('t.datefiled', '<=', $request->date_to);
        }

        if (!empty($request->branch)) {
            $query->where('e.branch', $request->branch);
        }

        if (!empty($request->department)) {
            $query->where('e.dept', $request->department);
        }

        if (!empty($request->employee)) {
            $query->where(function ($q) use ($request) {
                $q->where('e.fname', 'like', '%' . $request->employee . '%')
                  ->orWhere('e.lname', 'like', '%' . $request->employee . '%');
            });
        }

        $data = $query->orderBy('t.datefiled', 'desc')
            ->get()
            ->map(function ($item) {

                $fname = $item->fname ?? '';
                $lname = $item->lname ?? '';

                $item->employee_name = trim($lname . ', ' . $fname);

                // normalize output keys to what your blade expects
                $item->date_filed  = $item->datefiled ?? null;
                $item->purpose     = $item->purpose ?? ($item->reason ?? '');
                $item->effectivity = $item->effectivity ?? ($item->effectdate ?? '');

                // AM/PM fields - adjust names if your columns differ
                $item->am_in  = $item->amin  ?? ($item->am_in  ?? '');
                $item->am_out = $item->amout ?? ($item->am_out ?? '');
                $item->pm_in  = $item->pmin  ?? ($item->pm_in  ?? '');
                $item->pm_out = $item->pmout ?? ($item->pm_out ?? '');

                $item->superior = $item->superior ?? ($item->supervisor ?? '');

                return $item;
            });

        return response()->json([
            'data' => $data ?? []
        ]);
    }
}