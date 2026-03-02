<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrPostOvertimeSalary extends Controller
{
    public function list(Request $request)
    {
        $query = DB::table('emotadd as ot')
            ->join('employee as e', 'e.id', '=', 'ot.emid')
            ->select(
                'e.id',
                'e.lname',
                'e.fname',
                'ot.payeeamt',
                'ot.monot',
                'ot.yrot',
                'ot.paytype'
            );

        if (!empty($request->month)) {
            $query->where('ot.monot', intval($request->month));
        }

        if (!empty($request->year)) {
            $query->where('ot.yrot', intval($request->year));
        }

        if (!empty($request->cutoff)) {
            $query->where('ot.paytype', $request->cutoff);
        }

        $data = $query->orderBy('e.lname')->get()->map(function ($row) {
            return [
                'employee_name'   => trim(($row->lname ?? '') . ', ' . ($row->fname ?? '')) ?: 'N/A',
                'overtime_amount' => $row->payeeamt !== null ? number_format((float)$row->payeeamt, 2) : '0.00',
                'month'           => $row->monot ?? 'N/A',
                'year'            => $row->yrot ?? 'N/A',
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $data
        ]);
    }

    public function download(Request $request)
    {
        $query = DB::table('emotadd as ot')
            ->join('employee as e', 'e.id', '=', 'ot.emid')
            ->select(
                'e.lname',
                'e.fname',
                'ot.payeeamt',
                'ot.monot',
                'ot.yrot'
            );

        if (!empty($request->month)) {
            $query->where('ot.monot', intval($request->month));
        }

        if (!empty($request->year)) {
            $query->where('ot.yrot', intval($request->year));
        }

        if (!empty($request->cutoff)) {
            $query->where('ot.paytype', $request->cutoff);
        }

        $data = $query->orderBy('e.lname')->get();

        $filename = "DTR_Overtime.csv";

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Employee Name',
                'Overtime Amount',
                'Month',
                'Year'
            ]);

            foreach ($data as $row) {
                $employeeName = trim(($row->lname ?? '') . ', ' . ($row->fname ?? '')) ?: 'N/A';
                $amount       = $row->payeeamt !== null ? number_format((float)$row->payeeamt, 2) : '0.00';
                $month        = $row->monot ?? 'N/A';
                $year         = $row->yrot ?? 'N/A';

                fputcsv($handle, [
                    $employeeName,
                    $amount,
                    $month,
                    $year
                ]);
            }

            fclose($handle);

        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
