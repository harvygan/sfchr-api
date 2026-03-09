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

    
    public function load(Request $request){

        $from = $request->date_from; // "2026-03-09"
        $to = $request->date_to;     // "2026-03-09"
        $deduction = (int) $request->deduction_id; // 77

        $data = DB::select("
            SELECT
                el.id AS lid,
                em.ecode AS em_id,
                CONCAT(em.lname, ', ', em.fname, ' ', em.mname) AS name,
                el.accntno AS account_no,
                el.loanamt AS amount,
                el.nomnth AS no_months,
                el.smnth AS start_month,
                el.emnth AS end_month,
                em.designation,
                (el.nomnth - (
                    SELECT COUNT(*) 
                    FROM emloansched AS els_sub 
                    WHERE els_sub.emloan = el.id
                )) AS rem_months
            FROM emloan AS el
            INNER JOIN employee AS em ON em.id = el.employee
            WHERE el.ldate BETWEEN ? AND ?
            AND el.deduction = ?
            ORDER BY em.lname, em.fname
        ", [$from, $to, $deduction]);

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $data
            ]
        ]);

        // "name": "Dela Cruz, Juan",
        // "account_no": "12345-678",
        // "amount": 5000.00,
        // "no_months": 12,
        // "start_month": "2023-01",
        // "end_month": "2023-12",
        // "rem_months": 5
    }

    public function get(Request $request){

        $emloan = $request->id;

        $data = DB::select("
            SELECT 
                el.id AS lid,
                el.deduction AS deduction_id,
                em.id AS em_id,
                CONCAT(em.lname, ', ', em.fname, ' ', em.mname) AS name,
                el.accntno AS account_no,
                el.loanamt AS amount,
                el.nomnth AS no_months,
                (el.nomnth - (
                    SELECT COUNT(*) 
                    FROM emloansched AS els_sub 
                    WHERE els_sub.emloan = el.id
                )) AS rem_months,
                el.loanstatus AS status,
                el.ldate AS loan_date
            FROM emloan AS el
            INNER JOIN employee AS em ON el.employee = em.id
            WHERE el.id = ?
            LIMIT 1;
        ", [$emloan]);

        return response()->json([
            'status' => true,
            'data' => $data
        ]);

    }

    public function update(Request $request){
    
        // account_no":""newnew"
        // amount:"1212121.00"
        // deduction_id: "69"
        // emp_id:"5"
        // id:"3457"
        // loan_date:"2026-03-09"
        // no_months:"2"
        // status:"2"

        $request->validate([
            'account_no'   => 'nullable|string|max:50', 
            'amount'       => 'required|numeric|min:0',
            'deduction_id' => 'required|exists:deduction,id', 
            'emp_id'       => 'required|exists:employee,id',
            'loan_date'    => 'required|date',
            'no_months'    => 'required|integer|min:1',
            'status'       => 'required|in:1,2', 
        ]);

        $entry = DB::table('emloan')
        ->where('id', $request->id)
        ->update([
            'accntno'   => $request->account_no,
            'loanamt'       => $request->amount,
            'deduction'    => $request->deduction_id,
            'employee'     => $request->emp_id,
            'ldate'        => $request->loan_date,
            'nomnth'       => $request->no_months,
            'loanstatus'   => $request->status
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Loan updated successfully'
        ]);

    }

    public function employees(){

        $data = DB::select("
            SELECT
                em.id,
                em.ecode AS emp_id_no,
                CONCAT(em.lname, ', ', em.fname, ' ', em.mname) AS name,
                branch.name AS branch,
                dept.name AS department,
                ed.name AS designation
            FROM employee AS em
            LEFT JOIN emprevdesig AS ed ON em.designation = ed.id
            LEFT JOIN combranch AS branch ON branch.id = em.branch
            LEFT JOIN comoffice AS dept ON dept.id = em.dept
            ORDER BY em.lname, em.fname, em.mname;
        ");

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $data
            ]
        ]);

    }


    public function store(Request $request){
        $request->validate([
            'account_no'   => 'nullable|string|max:50', 
            'amount'       => 'required|numeric|min:0',
            'deduction_id' => 'required|exists:deduction,id', 
            'emp_id'       => 'required|exists:employee,id',
            'loan_date'    => 'required|date',
            'no_months'    => 'required|integer|min:1',
            'status'       => 'required|in:1,2', 
        ]);

        $entry = DB::table('emloan')
        ->insert([
            'accntno'   => $request->account_no,
            'loanamt'       => $request->amount,
            'deduction'    => $request->deduction_id,
            'employee'     => $request->emp_id,
            'ldate'        => $request->loan_date,
            'nomnth'       => $request->no_months,
            'loanstatus'   => $request->status
        ]);    

        return response()->json([
            'status' => true,
            'message' => 'Loan added successfully'
        ]);

    }


}
    // Route::get('/', [LoanController::class, 'index'])->name('index');
    // Route::get('/load', [LoanController::class, 'load'])->name('load');
    // Route::get('/deductions', [LoanController::class, 'deductions'])->name('deductions');
    // Route::get('/employees', [LoanController::class, 'employees'])->name('employees');
    // Route::post('/store', [LoanController::class, 'store'])->name('store');