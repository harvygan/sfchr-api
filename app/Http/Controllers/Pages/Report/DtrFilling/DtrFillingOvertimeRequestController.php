<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrFillingOvertimeRequestController extends Controller
{
    /**
     * Show the list of DTR overtime requests
     */
    public function list(Request $request)
    {
        // Get filters safely
        $branchId     = $request->input('branch_id');
        $deptId       = $request->input('dept_id');
        $fromDate     = $request->input('from_date');
        $toDate       = $request->input('to_date');
        $employeeName = $request->input('employee');

        $query = DB::table('emotadd as ot')
            ->join('employee as e', 'e.id', '=', 'ot.emid')
            ->select(
                'ot.id',
                'ot.emid',
                DB::raw('COALESCE(e.lname, "") as lname'),
                DB::raw('COALESCE(e.fname, "") as fname'),
                DB::raw('COALESCE(e.mname, "") as mname'),
                DB::raw('COALESCE(ot.emdtrid, NULL) as emdtrid'),
                DB::raw('COALESCE(ot.paymon, NULL) as paymon'),
                DB::raw('COALESCE(ot.payyr, NULL) as payyr'),
                DB::raw('COALESCE(ot.payeeamt, 0) as payeeamt'),
                DB::raw('COALESCE(ot.typeot, "") as typeot')
            );

        // Apply optional filters safely
        if (!empty($branchId)) {
            $query->where('e.branch', $branchId);
        }

        if (!empty($deptId)) {
            $query->where('e.dept', $deptId);
        }

        if (!empty($fromDate) && !empty($toDate)) {
            $query->whereBetween(
                DB::raw("CONCAT(ot.payyr,'-',LPAD(ot.paymon,2,'0'))"),
                [$fromDate, $toDate]
            );
        }

        if (!empty($employeeName)) {
            $query->where(function($q) use ($employeeName) {
                $q->where('e.fname', 'like', "%{$employeeName}%")
                  ->orWhere('e.mname', 'like', "%{$employeeName}%")
                  ->orWhere('e.lname', 'like', "%{$employeeName}%");
            });
        }

        $overtimeRequests = $query
            ->orderBy('ot.id', 'desc')
            ->get()
            ->map(function($row){

                $fname = $row->fname ?? '';
                $mname = $row->mname ?? '';
                $lname = $row->lname ?? '';

                $employeeName = trim($fname . ' ' . $mname . ' ' . $lname);

                // Safe month/year formatting
                $filingDate = null;
                if (!empty($row->payyr) && !empty($row->paymon)) {
                    $dateString = $row->payyr . '-' . str_pad($row->paymon, 2, '0', STR_PAD_LEFT) . '-01';
                    $timestamp = strtotime($dateString);
                    $filingDate = $timestamp ? date('F Y', $timestamp) : null;
                }

                return [
                    'id'             => $row->id ?? null,
                    'employee_name'  => $employeeName,
                    'filing_date'    => $filingDate,
                    'inclusive_date' => $row->emdtrid ?? null,
                    'purpose'        => $row->typeot ?? '',
                    'target'         => number_format((float)($row->payeeamt ?? 0), 2)
                ];
            });

        return response()->json([
            'status' => 'success',
            'data'   => $overtimeRequests ?? []
        ]);
    }
}
