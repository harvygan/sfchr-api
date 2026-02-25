<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class LoanController extends Controller
{
    public function index()
    {
        // blade is inside transaction folder
        return view('pages.transaction.loan');
    }

    /**
     * ✅ Deductions dropdown
     * Uses `deduction` table (you already have DeductionModel)
     */
    public function deductions()
    {
        $list = DB::table('deduction')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json(['status' => true, 'data' => ['list' => $list]]);
    }

    /**
     * ✅ Employee search for modal (name search)
     */
    public function employees(Request $r)
    {
        $q = trim((string)$r->q);

        $list = DB::table('employee')
            ->select(
                'id',
                DB::raw("CONCAT(lname, ', ', fname) as name")
            )
            ->when($q !== '', function ($qq) use ($q) {
                $qq->where(function ($w) use ($q) {
                    $w->where('lname', 'like', "%{$q}%")
                      ->orWhere('fname', 'like', "%{$q}%")
                      ->orWhere(DB::raw("CONCAT(lname, ', ', fname)"), 'like', "%{$q}%");
                });
            })
            ->orderBy('lname')->orderBy('fname')
            ->limit(20)
            ->get();

        return response()->json(['status' => true, 'data' => ['list' => $list]]);
    }

    /**
     * ✅ Load table data
     * Table used: `loan`  (CHANGE if different)
     */
    public function load(Request $r)
    {
        try {
            $deductId = $r->deduction_id;
            $dateFrom = $r->date_from;
            $dateTo   = $r->date_to;

            $rows = DB::table('loan as l')
                ->join('employee as e', 'e.id', '=', 'l.emp_id')
                ->leftJoin('deduction as d', 'd.id', '=', 'l.deduction_id')
                ->select(
                    'l.id',
                    DB::raw("CONCAT(e.lname, ', ', e.fname) as name"),
                    'l.account_no',
                    'l.amount',
                    'l.no_months',
                    'l.start_month',
                    'l.end_month',
                    'l.rem_months',
                    'l.status',
                    'l.loan_date',
                    'd.name as deduction_name'
                )
                ->when($deductId, fn($q) => $q->where('l.deduction_id', $deductId))
                ->when($dateFrom, fn($q) => $q->whereDate('l.loan_date', '>=', $dateFrom))
                ->when($dateTo, fn($q) => $q->whereDate('l.loan_date', '<=', $dateTo))
                ->orderBy('l.id', 'desc')
                ->get();

            return response()->json([
                'status' => true,
                'data' => ['list' => $rows]
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to load loans',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * ✅ Store new loan record
     * Table used: `loan` (CHANGE if different)
     */
    public function store(Request $r)
    {
        $validator = Validator::make($r->all(), [
            'deduction_id' => 'required|integer',
            'emp_id'       => 'required|integer',
            'status'       => 'required', // ex: Active / Inactive
            'account_no'   => 'nullable|string|max:50',
            'amount'       => 'required|numeric|min:0',
            'no_months'    => 'required|integer|min:1',
            'loan_date'    => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // Simple month computation (start/end in YYYY-MM format)
            $startMonth = date('Y-m', strtotime($r->loan_date));
            $endMonth = date('Y-m', strtotime("+".((int)$r->no_months - 1)." months", strtotime($r->loan_date)));

            DB::table('loan')->insert([
                'deduction_id' => (int)$r->deduction_id,
                'emp_id'       => (int)$r->emp_id,
                'status'       => $r->status,
                'account_no'   => $r->account_no,
                'amount'       => (float)$r->amount,
                'no_months'    => (int)$r->no_months,
                'start_month'  => $startMonth,
                'end_month'    => $endMonth,
                'rem_months'   => (int)$r->no_months, // default same on create
                'loan_date'    => $r->loan_date,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Loan saved successfully'
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Save failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}