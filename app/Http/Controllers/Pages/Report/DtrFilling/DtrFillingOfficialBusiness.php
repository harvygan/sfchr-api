<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class DtrFillingOfficialBusiness extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        return view('pages.report.DTRFilling.OfficialBusiness', compact(
            'branches', 
            'departments'
        ));
    }

    public function list(Request $request)
    {
        $query = DB::table('obtime as ob')
            ->leftJoin('employee as e', 'e.dtrid', '=', 'ob.dtremid')
            ->select(
                'ob.*',
                DB::raw('COALESCE(e.fname, "") as fname'),
                DB::raw('COALESCE(e.lname, "") as lname'),
                DB::raw('COALESCE(e.branch, NULL) as branch'),
                DB::raw('COALESCE(e.dept, NULL) as dept'),
                DB::raw('COALESCE(ob.filingdate, NULL) as filingdate')
            );

        // Filters (safe checks)
        if (!empty($request->date_from)) {
            $query->whereDate('ob.filingdate', '>=', $request->date_from);
        }

        if (!empty($request->date_to)) {
            $query->whereDate('ob.filingdate', '<=', $request->date_to);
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

        $data = $query->orderBy('ob.filingdate', 'desc')
            ->get()
            ->map(function ($item) {

                $fname = $item->fname ?? '';
                $lname = $item->lname ?? '';

                $item->employee_name = trim($lname . ', ' . $fname);

                $item->branch      = $item->branch ?? null;
                $item->dept        = $item->dept ?? null;
                $item->filingdate  = $item->filingdate ?? null;

                return $item;
            });

        return response()->json([
            'data' => $data ?? []
        ]);
    }
}
