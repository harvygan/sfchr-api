<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PayrollSalaryController extends Controller
{
    /**
     * ✅ Page View
     */
    public function index()
    {
        return view('pages.transaction.payroll.salary');
    }

    /**
     * ✅ Load employees for table
     */
    public function load(Request $r)
    {
        try {
            $branch = $r->branch;
            $dept   = $r->department;

            $employees = DB::table('employee')
                ->select('id', DB::raw("CONCAT(lname, ', ', fname) as name"))
                ->when($branch, fn ($q) => $q->where('branch', $branch))
                ->when($dept, fn ($q) => $q->where('dept', $dept))
                ->orderBy('lname')
                ->orderBy('fname')
                ->get();

            return response()->json([
                'status' => true,
                'data'   => ['list' => $employees]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load employees',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function print(Request $r)
{
    // for now just return a view or PDF later
    return view('pages.transaction.payroll.salary_print');
}
    /**
     * ✅ Store (Generate/Save payroll) - same naming as other modules
     * You can expand this later to insert records into payroll tables.
     */
    public function store(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'branch'     => 'nullable',
            'department' => 'nullable',
            'month'      => 'required',
            'year'       => 'required',
            'cutoff'     => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // TODO: Put your payroll generate/save logic here.
            // Example only:
            // DB::table('payroll_salary_runs')->insert([...]);

            return response()->json([
                'status' => true,
                'message' => 'Payroll saved successfully',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Save failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * ✅ Delete Batch
     */
    public function deleteBatch(Request $r)
    {
        try {
            $ids = $r->ids ?? [];

            if (empty($ids)) {
                return response()->json([
                    'status' => false,
                    'message' => 'No records selected'
                ], 400);
            }

            // TODO: Replace with your real payroll table name
            // Example:
            // DB::table('payroll_salary')->whereIn('id', $ids)->delete();

            return response()->json([
                'status' => true,
                'message' => 'Selected records deleted'
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Delete failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}