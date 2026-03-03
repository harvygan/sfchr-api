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
        $rows = $this->query($request)->get()->map(function ($r) {
            return [
                'employee_name'  => $r->employee_name ?? 'N/A',
                'amount'         => $r->amount ?? 0,
                'deduction_name' => $r->deduction_name ?? 'N/A',
            ];
        });

        return response()->json(['data' => $rows]);
    }

    /**
     * Download deductions as CSV
     */
    public function download(Request $request)
    {
        $rows = $this->query($request)->get();

        return response()->stream(function () use ($rows) {
            $file = fopen('php://output', 'w');

            fputcsv($file, ['Name', 'Amount', 'Deduction']);

            foreach ($rows as $r) {
                fputcsv($file, [
                    $r->employee_name ?? 'N/A',
                    $r->amount ?? 0,
                    $r->deduction_name ?? 'N/A',
                ]);
            }

            fclose($file);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename=dtr_deductions.csv',
        ]);
    }

    /**
     * Base query for deductions
     *
     * IMPORTANT:
     * Your DB emdeduc.dperiod stores "gtype" (1/2/3),
     * not YYYYMMDD. So we map the UI cutoff to gtype:
     * 15  -> 1 (1–15)
     * 30  -> 2 (16–end)
     * 1530-> 3 (1–end)
     */
    private function query(Request $request)
    {
        $cutoff = (string) ($request->cutoff ?? '15');

        $gtype = match ($cutoff) {
            '15'   => 1,
            '30'   => 2,
            '1530' => 3,
            default => 1,
        };

        return DB::table('emdeduc')
            ->join('employee', 'employee.id', '=', 'emdeduc.emid')
            ->join('deduction', 'deduction.id', '=', 'emdeduc.deducid')
            ->where('emdeduc.dperiod', $gtype)
            ->selectRaw('
                CONCAT(employee.lname, ", ", employee.fname) as employee_name,
                emdeduc.eeamt as amount,
                deduction.name as deduction_name
            ')
            ->orderBy('employee.lname');
    }
}