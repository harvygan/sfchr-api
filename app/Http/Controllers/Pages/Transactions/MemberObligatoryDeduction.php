<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;

class MemberObligatoryDeduction extends Controller
{
    public function index(){
        abort_unless(auth()->user()?->can('transother oblideduc'), 403);
        return view('pages.transaction.obligatory_deduction');
    }

    public function deductions(){
        $data = DB::select("
            SELECT * FROM deduction
            ORDER BY NAME
        ");

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function load(Request $request)
    {
        abort_unless(auth()->user()?->can('transother oblideduc'), 403);
        $deduc  = $request->deduction_id;
        $search = $request->search;

        if (empty($deduc)) {
            return response()->json(['data' => []]);
        }

        // Fetch employees with their current tax (if any)
        $employees = DB::table('employee as em')
            ->leftJoin('deducmember as dm', function($join) use ($deduc) {
                $join->on('em.id', '=', 'dm.employee')
                    ->where('dm.deducid', $deduc);
            })
            ->select(
                'em.id',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', em.mname) AS name"),
                'dm.ftax as current_tax_id',
                'dm.id as deducmember_id' // <-- Include deducmember ID
            )
            ->when($search, function ($query) use ($search){
                $query->where(function($q) use ($search){
                    $q->where('em.lname', 'like', "%{$search}%")
                    ->orWhere('em.fname', 'like', "%{$search}%")
                    ->orWhere('em.mname', 'like', "%{$search}%");
                });
            })
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname')
            ->get();

        // Fetch all taxes for this deduction
        $taxes = DB::table('taxtablename')
            ->where('deduction', $deduc)
            ->orderBy('taxtitle')
            ->get();

        // Map employees with dependents
        $data = $employees->map(function($emp) use ($taxes){
            return [
                'id' => $emp->id,
                'name' => $emp->name,
                'deducmember_id' => $emp->deducmember_id, // send to frontend
                'dependents' => $taxes->map(function($tax) use ($emp){
                    return [
                        'id' => $tax->id,
                        'name' => $tax->taxtitle,
                        'selected' => $emp->current_tax_id == $tax->id
                    ];
                })
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function save(Request $request)
    {
        abort_unless(auth()->user()?->can('transother oblideduc upd'), 403);
        $memberId = $request->member_id;
        $deductionId = $request->deduction_id;
        $dependentId = $request->dependent_id; // selected tax
        $deducMemberId = $request->deducmember_id;

        try {
            if ($deducMemberId) {
                // Update existing deducmember record
                DB::table('deducmember')
                    ->where('id', $deducMemberId)
                    ->update([
                        'ftax' => $dependentId,
                        'deducid' => $deductionId,
                        'employee' => $memberId
                    ]);
            } else {
                // Create new deducmember record
                DB::table('deducmember')->insert([
                    'deducid' => $deductionId,
                    'employee' => $memberId,
                    'ftax' => $dependentId
                ]);
            }

            return response()->json([
                'status' => true,
                'message' => 'Tax saved successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to save tax: '.$e->getMessage()
            ]);
        }
    }

}
