<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

// ✅ needed because you call it in download()
use App\Http\Controllers\Pages\Transactions\Payroll\PayrollSalaryController;

class PayrollSheetController extends Controller
{
    /**
     * ✅ Page View
     */
    public function index()
    {
        return view('pages.transaction.payroll.payroll_sheet'); // ✅ matches your blade filename payroll_sheet.blade.php
        // If your view is really sheet.blade.php, revert to:
        // return view('pages.transaction.payroll.sheet');
    }

    /**
     * ✅ Load Payroll Sheet Data
     */
    public function load(Request $r)
    {
        try {
            $branch  = $r->branch;
            $dept    = $r->department;
            $month   = $r->month;
            $year    = $r->year;
            $cutoff  = $r->cutoff;

            // ✅ IMPORTANT:
            // if checkbox is unchecked => on_hold=0 comes in, but we should NOT filter
            // only filter hold=1 when checkbox is checked
            $onHoldChecked = ((int)($r->on_hold ?? 0) === 1);

            $rows = DB::table('payroll_salary')
                ->select(
                    'id',
                    'emp_id',
                    'name',
                    'hold',
                    'salary',
                    'basic_salary_retro',
                    'rice_subsidy',
                    'laundry_allowance',
                    'clothing_allowance',
                    'medical_benefits',
                    'medical_allowance_dependent'
                )
                ->when($branch, fn($q) => $q->where('branch', $branch))
                ->when($dept, fn($q) => $q->where('dept', $dept))
                ->when($month, fn($q) => $q->where('month', $month))
                ->when($year, fn($q) => $q->where('year', $year))
                ->when($cutoff, fn($q) => $q->where('cutoff', $cutoff))
                ->when($onHoldChecked, fn($q) => $q->where('hold', 1))
                ->orderBy('name')
                ->get();

            $totals = [
                'salary' => 0,
                'basic_salary_retro' => 0,
                'rice_subsidy' => 0,
                'laundry_allowance' => 0,
                'clothing_allowance' => 0,
                'medical_benefits' => 0,
                'medical_allowance_dependent' => 0,
            ];

            foreach ($rows as $row) {
                $totals['salary'] += (float)($row->salary ?? 0);
                $totals['basic_salary_retro'] += (float)($row->basic_salary_retro ?? 0);
                $totals['rice_subsidy'] += (float)($row->rice_subsidy ?? 0);
                $totals['laundry_allowance'] += (float)($row->laundry_allowance ?? 0);
                $totals['clothing_allowance'] += (float)($row->clothing_allowance ?? 0);
                $totals['medical_benefits'] += (float)($row->medical_benefits ?? 0);
                $totals['medical_allowance_dependent'] += (float)($row->medical_allowance_dependent ?? 0);
            }

            return response()->json([
                'status' => true,
                'data' => [
                    'list' => $rows,
                    'totals' => $totals
                ]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load payroll sheet',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Release Payroll
     */
    public function release(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'month'  => 'required',
            'year'   => 'required',
            'cutoff' => 'required',
            'branch' => 'nullable',
            'department' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::table('payroll_salary')
                ->where('month', $r->month)
                ->where('year', $r->year)
                ->where('cutoff', $r->cutoff)
                ->when($r->branch, fn($q) => $q->where('branch', $r->branch))
                ->when($r->department, fn($q) => $q->where('dept', $r->department))
                ->update([
                    'released' => 1,
                    'released_at' => now(),
                ]);

            return response()->json([
                'status' => true,
                'message' => 'Payroll released successfully'
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Release failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Print View
     */
    public function print(Request $r)
    {
        return view('pages.transaction.payroll.sheet_print');
    }

    /**
     * ✅ Download (reuse salary download)
     */
    public function download(Request $r, $type)
    {
        // Forward to existing salary download (so you don't duplicate export logic)
        return app(PayrollSalaryController::class)->download($r, $type);
    }
}