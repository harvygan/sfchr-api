<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeductionLeaveController extends Controller
{
    public function index()
    {
        return view('pages.report.employee.DeductionLeave');
    }

    private function formatMinutesToDayHourMin($minutes): string
    {
        $minutes = (int) $minutes;

        $day = floor($minutes / 480);
        $hour = floor(($minutes - ($day * 480)) / 60);
        $min = $minutes - ($day * 480) - ($hour * 60);

        if ($day > 0) {
            return $day . 'd ' . $hour . 'h ' . $min . 'm';
        }

        if ($hour > 0) {
            return $hour . 'h ' . $min . 'm';
        }

        if ($min > 0) {
            return $min . 'm';
        }

        return '0';
    }

    private function baseQuery(Request $request)
    {
        return DB::table('emlatededuc as eld')
            ->join('employee as e', 'e.id', '=', 'eld.emid')
            ->join('deduction as d', 'd.id', '=', 'eld.deducid')
            ->select(
                'eld.emid',
                'eld.emdtrid',
                'eld.nolate',
                'eld.payeeamt',
                'eld.paymonpost',
                'eld.payyrpost',
                'eld.paytypepost',
                'eld.postad',
                'e.dtrid',
                'e.lname',
                'e.fname',
                'e.mname',
                'd.name as deduction_name',
                'd.code as deduction_code'
            )
            ->where('eld.postad', '1')
            ->when($request->filled('month'), function ($q) use ($request) {
                $q->where('eld.paymonpost', $request->month);
            })
            ->when($request->filled('year'), function ($q) use ($request) {
                $q->where('eld.payyrpost', $request->year);
            })
            ->when($request->filled('cutoff'), function ($q) use ($request) {
                $q->where('eld.paytypepost', $request->cutoff);
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim($request->search);

                $q->where(function ($x) use ($search) {
                    $x->where('e.lname', 'LIKE', "%{$search}%")
                      ->orWhere('e.fname', 'LIKE', "%{$search}%")
                      ->orWhere('e.mname', 'LIKE', "%{$search}%")
                      ->orWhere('e.dtrid', 'LIKE', "%{$search}%")
                      ->orWhere('d.name', 'LIKE', "%{$search}%")
                      ->orWhere('d.code', 'LIKE', "%{$search}%");
                });
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');
    }

    private function transformRows($rows)
    {
        return collect($rows)->map(function ($row) {
            $employeeName = trim(
                ($row->lname ?? '') . ', ' .
                ($row->fname ?? '') .
                (!empty($row->mname) ? ', ' . $row->mname : '')
            );

            return [
                'employee_name' => $employeeName,
                'no_of_days'    => $this->formatMinutesToDayHourMin($row->nolate ?? 0),
                'remarks'       => $row->deduction_name ?: ($row->deduction_code ?? ''),
                'computation'   => number_format((float) ($row->payeeamt ?? 0), 2),
            ];
        })->values();
    }

    public function list(Request $request)
    {
        try {
            $rows = $this->baseQuery($request)->get();

            return response()->json([
                'data' => $this->transformRows($rows)
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function download(Request $request)
    {
        $rows = $this->transformRows($this->baseQuery($request)->get());

        $filename = 'employees_deduction_leave_' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');

            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No.',
                'Name',
                'No. of Days',
                'Remarks',
                'Computation'
            ]);

            foreach ($rows as $i => $row) {
                fputcsv($file, [
                    $i + 1,
                    $row['employee_name'] ?? '',
                    $row['no_of_days'] ?? '',
                    $row['remarks'] ?? '',
                    $row['computation'] ?? '0.00',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}