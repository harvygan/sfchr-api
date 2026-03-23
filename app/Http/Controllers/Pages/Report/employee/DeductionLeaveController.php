<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmployeeLateDeductionModel;
use App\Models\System\LogHistory;

class DeductionLeaveController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report employee deduction leave'), 403);

        $this->logHistory('View Employees Deduction (Leave) Page', 'View');

        return view('pages.report.employee.DeductionLeave');
    }

    private function formatMinutesToDayHourMin($minutes): string
{
    $minutes = (int) $minutes;

    $day = floor($minutes / 480);
    $hour = floor(($minutes % 480) / 60);
    $min = $minutes % 60;

    return $day . 'd ' . $hour . 'h ' . $min . 'm';
}

    private function baseQuery(Request $request)
    {
        return EmployeeLateDeductionModel::query()
            ->from('emlatededuc as eld')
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
                'eld.deducid',
                'e.dtrid',
                'e.lname',
                'e.fname',
                'e.mname',
                'd.name as deduction_name',
                'd.code as deduction_code'
            )
            ->where('eld.postad', 1)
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
            ->orderBy('e.mname')
            ->orderBy('eld.emid');
    }

    private function transformRows($rows)
    {
        return collect($rows)->map(function ($row) {
            $employeeName = trim(
                ($row->lname ?? '') . ', ' .
                ($row->fname ?? '') .
                (!empty($row->mname) ? ' ' . $row->mname : '')
            );

            if ($employeeName === '' || $employeeName === ',') {
                $employeeName = 'DTR ID: ' . ($row->dtrid ?? $row->emdtrid ?? '-');
            }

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
        abort_unless(auth()->user()?->can('report employee deduction leave'), 403);

        $request->validate([
            'month'  => ['nullable', 'numeric'],
            'year'   => ['nullable', 'numeric'],
            'cutoff' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string'],
        ]);

        try {
            $rows = $this->baseQuery($request)->get();

            $this->logHistory(
                'Load Employees Deduction (Leave): ' . json_encode([
                    'month'  => $request->month,
                    'year'   => $request->year,
                    'cutoff' => $request->cutoff,
                    'search' => $request->search,
                ]),
                'View'
            );

            return response()->json([
                'status' => true,
                'data'   => $this->transformRows($rows),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
                'data'    => [],
            ], 500);
        }
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download employee deduction leave'), 403);

        $request->validate([
            'month'  => ['nullable', 'numeric'],
            'year'   => ['nullable', 'numeric'],
            'cutoff' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string'],
        ]);

        $rows = $this->transformRows($this->baseQuery($request)->get());

        $this->logHistory(
            'Download Employees Deduction (Leave): ' . json_encode([
                'month'  => $request->month,
                'year'   => $request->year,
                'cutoff' => $request->cutoff,
                'search' => $request->search,
            ]),
            'Download'
        );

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

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
            // ignore logging failure
        }
    }
}