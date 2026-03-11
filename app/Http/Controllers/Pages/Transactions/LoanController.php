<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

use DateTime;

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

    public function loandeducsched(Request $request){

        $id = $request->loan_id;

        $loan = DB::select("
            SELECT 
                el.id AS lid,
                CONCAT(em.lname, '. ', em.fname, ' ', em.mname) AS name,
                el.accntno AS account_no,
                el.loanamt AS amount,
                el.nomnth AS no_months,
                el.amortization AS monthly_amortization,
                el.smnth AS start_month,
                el.emnth AS end_month,
                el.loanstatus AS period
            FROM emloan AS el
            INNER JOIN employee AS em ON em.id = el.employee
            WHERE el.id = ?
        ", [$id]);

        $loan = $loan[0] ?? null;

        $schedule = DB::select("
            SELECT 
                lmnth AS MONTH,
                SUM(CASE WHEN lperiod IN (1, 3) THEN amortization ELSE 0 END) AS deduction_15,
                SUM(CASE WHEN lperiod IN (2, 3) THEN amortization ELSE 0 END) AS deduction_30
            FROM emloansched
            WHERE emloan = ?
            GROUP BY lmnth
            ORDER BY lmnth
        ", [$id]);


        return response()->json([
            'status'=>true,
            'data'=>[
                'loan'=> $loan,
                'schedule'=> $schedule
            ]
        ]);





    //   let rows = schedule.map((r,idx)=>`
    //     <tr>
    //       <td>${idx+1}</td>
    //       <td>${escapeHtml(r.month)}</td>
    //       <td class="text-end">${money(r.deduction_15)}</td>
    //       <td class="text-end">${money(r.deduction_30)}</td>
    //       <td class="text-center">
    //         <button class="btn btn-sm btn-danger" onclick="deleteSchedRow('${r.id}')">Delete</button>
    //       </td>
    //     </tr>
    //   `).join('');

    }

    public function loandeducschedSave(Request $request) {

        $validated = $request->validate([
            'loan_id'     => 'required|integer|exists:emloan,id',
            'start_month' => 'required|date_format:Y-m',
            'amortization'=> 'required|numeric|min:0.01',
            'period'      => 'required|in:1,2,3',
            'months' => 'required|integer|min:1'
        ]);

        $loan_id      = $validated['loan_id'];
        $startMonth   = $validated['start_month'];
        $monthlyAmort = $validated['amortization'];
        $period       = $validated['period'];
        $months       = $validated['months'];


        // Delete old schedule
        DB::table('emloansched')->where('emloan', $loan_id)->delete();

        // Get loan info
        $loan = DB::table('emloan')->where('id', $loan_id)->first();
        if (!$loan) {
            return response()->json(['message' => 'Loan not found.'], 404);
        }

        $loanBalance = $loan->loanamt;
        $currentDate = new DateTime(datetime: $startMonth . '-01');
        $monthCounter = 0;

        for ($i = 0; $i < $months; $i++) {

            if ($loanBalance <= 0) break;

            $deduct15 = 0;
            $deduct30 = 0;

            if ($period == 1) {
                // Only 15th
                $deduct15 = min($monthlyAmort, $loanBalance);
                $loanBalance -= $deduct15;

            } elseif ($period == 2) {
                // Only 30th
                $deduct30 = min($monthlyAmort, $loanBalance);
                $loanBalance -= $deduct30;

            } else {

                // 1. Determine the total amount to pay this month (Safe Cap)
                $totalForMonth = min($monthlyAmort, $loanBalance);

                // 2. Split it. Rounding the first half ensures no floating point issues.
                $deduct15 = round($totalForMonth / 2, 2);
                
                // 3. Subtract the first half from the total to get the second half
                $deduct30 = $totalForMonth - $deduct15;

                // 4. Update the actual loan balance
                $loanBalance -= ($deduct15 + $deduct30);

            }

            DB::table('emloansched')->insert([
                'emloan'       => $loan_id,
                'amortization' => $deduct15 + $deduct30,
                'lmnth'        => (int)$currentDate->format('m'),
                'lyr'          => (int)$currentDate->format('Y'),
                'lperiod'      => $period
            ]);

            $currentDate->modify('+1 month');
        }

        // Update loan table
        DB::table('emloan')->where('id', $loan_id)->update([
            'nomnth'       => $monthCounter,
            'smnth'        => $startMonth,
            'nomnth'       => $months,
            'emnth'        => $currentDate->format('Y-m'),
            'amortization' => $monthlyAmort,
            'lperiod'      => $period
        ]);

        return response()->json(['message' => 'Schedule saved successfully.']);
    }

    public function loandeducschedDel(Request $request){

        $id = $request->loan_id;

        DB::table('emloansched')
        ->where('emloan', $id)
        ->delete();

        return response()->json([
            'status' => true,
            'message' => 'Schedule deleted successfully'
        ]);

    }

}