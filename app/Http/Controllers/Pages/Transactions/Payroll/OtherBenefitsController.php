<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OtherBenefitsController extends Controller
{
    /**
     * ✅ Page View
     */
    public function index()
    {
        return view('pages.transaction.payroll.other_benefits');
    }

    /**
     * ✅ Load employees + totals
     * NOTE: Replace payroll_other_benefits with your real table if different.
     */
    public function load(Request $r)
    {
        try {
            $branch = $r->branch;
            $dept   = $r->department;
            $month  = $r->month;
            $year   = $r->year;
            $type   = $r->type;      // bonus | 13th | 14th
            $onHold = (int)($r->on_hold ?? 0);

            $q = DB::table('employee as e')
                ->select(
                    'e.id',
                    DB::raw("CONCAT(e.lname, ', ', e.fname) as name"),
                    DB::raw("COALESCE(ob.total, 0) as total")
                )
                // ✅ totals table (CHANGE THIS to your actual table)
                ->leftJoin('payroll_other_benefits as ob', function ($j) use ($month, $year, $type) {
                    $j->on('ob.emp_id', '=', 'e.id')
                      ->where('ob.month', '=', $month)
                      ->where('ob.year', '=', $year)
                      ->where('ob.type', '=', $type);
                })
                ->when($branch, fn($qq) => $qq->where('e.branch', $branch))
                ->when($dept, fn($qq) => $qq->where('e.dept', $dept));

            // ✅ On Hold filter: if checked -> only hold=1
            if ($onHold === 1) {
                $q->where(DB::raw("COALESCE(ob.hold, 0)"), 1);
            }

            $list = $q->orderBy('e.lname')->orderBy('e.fname')->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $list],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load other benefits',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Generate / Save
     * NOTE: Put your computation logic here.
     */
    public function store(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'month' => 'required',
            'year'  => 'required',
            'type'  => 'required', // bonus | 13th | 14th
            'branch' => 'nullable',
            'department' => 'nullable',
            'on_hold' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // ✅ TODO: Your actual generate logic here
            // Example placeholder: mark a "generated" log row, or compute totals into payroll_other_benefits

            return response()->json([
                'status' => true,
                'message' => 'Other benefits generated successfully'
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Generate failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Print View
     */
    public function print(Request $r)
    {
        return view('pages.transaction.payroll.other_benefits_print');
    }

    /**
     * ✅ Download
     */
    public function download(Request $r, $type)
    {
        // ✅ TODO: implement CSV/XLS/PDF export if needed
        return response()->json([
            'status' => false,
            'message' => 'Download not implemented yet'
        ], 501);
    }
}