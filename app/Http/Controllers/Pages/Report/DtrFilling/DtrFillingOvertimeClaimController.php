<?php

namespace App\Http\Controllers\Pages\Report\DtrFilling;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrFillingOvertimeClaimController extends Controller
{
    public function list(Request $request)
    {
        $from     = $request->input('from');
        $to       = $request->input('to');
        $employee = $request->input('employee');

        $query = DB::table('overtime_claims')
            ->join('employees', 'employees.id', '=', 'overtime_claims.employee_id')
            ->select(
                'overtime_claims.id',
                DB::raw("
                    TRIM(CONCAT(
                        COALESCE(employees.first_name, ''), 
                        ' ', 
                        COALESCE(employees.last_name, '')
                    )) as employee_name
                "),
                DB::raw('COALESCE(overtime_claims.filing_date, NULL) as filing_date'),
                DB::raw('COALESCE(overtime_claims.inclusive_date, NULL) as inclusive_date'),
                DB::raw('COALESCE(overtime_claims.accomplishment, "") as accomplishment')
            )
            ->where('overtime_claims.status', 'approved');

        if (!empty($from)) {
            $query->whereDate('overtime_claims.filing_date', '>=', $from);
        }

        if (!empty($to)) {
            $query->whereDate('overtime_claims.filing_date', '<=', $to);
        }

        // Employee filter
        if (!empty($employee)) {
            $query->where(function($q) use ($employee){
                $q->where('employees.first_name', 'like', "%{$employee}%")
                  ->orWhere('employees.last_name', 'like', "%{$employee}%");
            });
        }

        $data = $query
            ->orderBy('overtime_claims.filing_date', 'desc')
            ->get()
            ->map(function($item){

                $item->employee_name  = $item->employee_name ?? '';
                $item->filing_date    = $item->filing_date ?? null;
                $item->inclusive_date = $item->inclusive_date ?? null;
                $item->accomplishment = $item->accomplishment ?? '';

                return $item;
            });

        return response()->json([
            'success' => true,
            'data'    => $data ?? []
        ]);
    }
}
