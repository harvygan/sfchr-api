<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrPostDeductionSalaryController extends Controller
{
    /**
     * List employee deductions
     */
    public function list(Request $request)
    {
        $rows = $this->query($request)->get()->map(function($r) {
            return [
                'employee_name' => $r->employee_name ?? 'N/A',
                'amount'        => $r->amount ?? 0,
                'deduction_name'=> $r->deduction_name ?? 'N/A'
            ];
        });

        return response()->json([
            'data' => $rows
        ]);
    }

    /**
     * Download deductions as CSV
     */
    public function download(Request $request)
    {
        $rows = $this->query($request)->get();

        return response()->stream(function () use ($rows) {

            $file = fopen('php://output', 'w');

            fputcsv($file, [
                'Name',
                'Amount',
                'Deduction'
            ]);

            foreach ($rows as $r) {
                fputcsv($file, [
                    $r->employee_name ?? 'N/A',
                    $r->amount ?? 0,
                    $r->deduction_name ?? 'N/A'
                ]);
            }

            fclose($file);

        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename=dtr_deductions.csv',
        ]);
    }

    /**
     * Base query for deductions
     */
    private function query(Request $request)
    {
        return DB::table('emdeduc')
            ->join('employee', 'employee.id', '=', 'emdeduc.emid')
            ->join('deduction', 'deduction.id', '=', 'emdeduc.deducid')

            // Filter by period if all three inputs exist
            ->when(!empty($request->month) && !empty($request->year) && !empty($request->cutoff), function ($q) use ($request) {
                $period = $request->year . str_pad($request->month, 2, '0', STR_PAD_LEFT) . $request->cutoff;
                $q->where('emdeduc.dperiod', $period);
            })

            ->selectRaw('
                CONCAT(employee.lname, ", ", employee.fname) as employee_name,
                emdeduc.eeamt as amount,
                deduction.name as deduction_name
            ')
            ->orderBy('employee.lname');
    }
}
