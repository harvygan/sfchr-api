<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmployeeLateDeductionModel;
use App\Services\System\ActivityLogger;

class DeductionLeaveController extends Controller
{
    private const MODULE_KEY = 'employee_deduction_leave_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report employee deduction leave'), 403);

        $this->logActivity(
            'view',
            'Viewed employee deduction leave report page for reviewing posted leave deductions by period and search filters.'
        );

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

        $filename = 'employees_deduction_leave_' . now()->format('Ymd_His') . '.csv';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded employee deduction leave report: month=%s, year=%s, cutoff=%s, search=%s, record_count=%d, file=%s.',
                $this->formatAuditValue($request->month),
                $this->formatAuditValue($request->year),
                $this->formatAuditValue($request->cutoff),
                $this->formatAuditValue(trim((string) $request->search)),
                $rows->count(),
                $this->formatAuditValue($filename)
            )
        );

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

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // ignore logging failure
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
