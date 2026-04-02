<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportEmployeeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function list(Request $request)
    {
        $branch = $request->branch_id;
        $dept   = $request->department_id;

        $q = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->selectRaw("
                e.id,
                e.ecode as code,
                TRIM(CONCAT(COALESCE(e.lname,''), ', ', COALESCE(e.fname,''), IFNULL(CONCAT(' ', e.mname), ''))) as employee_name,
                p.title as designation,
                d.name as department_name,
                b.name as branch_name
            ")
            ->when($branch, fn($x) => $x->where('e.branch', $branch))
            ->when($dept, fn($x) => $x->where('e.dept', $dept))
            ->orderBy('e.lname')
            ->limit(2000);

        return response()->json([
            'data' => $q->get()
        ]);
    }
}
