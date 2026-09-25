<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrPostDeductionSalaryController extends Controller
{
    private const MODULE_KEY = 'dtr_post_deduction_salary_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report dtrpost deduction salary'), 403);

        $this->logActivity(
            'view',
            'Viewed DTR post salary deduction report page for reviewing posted salary deductions by month, year, and cutoff.'
        );

        return view('pages.report.DTRPost.DeductionSalary');
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report dtrpost deduction salary'), 403);

        $validated = $request->validate([
            'month'  => ['nullable', 'integer', 'between:1,12'],
            'year'   => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8'],
        ]);

        $rows = $this->query($validated)->get()->map(function ($row) {
            return [
                'employee_name'  => $row->employee_name ?? 'N/A',
                'amount'         => (float) ($row->amount ?? 0),
                'deduction_name' => $row->deduction_name ?? 'N/A',
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download dtrpost deduction salary'), 403);

        $validated = $request->validate([
            'month'  => ['nullable', 'integer', 'between:1,12'],
            'year'   => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8'],
        ]);

        $rows = $this->query($validated)->get();

        $monthPart = !empty($validated['month'])
            ? str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT)
            : 'all';

        $yearPart = !empty($validated['year'])
            ? (string) $validated['year']
            : 'all';

        $cutoffPart = !empty($validated['cutoff'])
            ? $validated['cutoff']
            : 'all';

        $filename = "dtr_deduction_salary_{$yearPart}_{$monthPart}_{$cutoffPart}.csv";

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded DTR post salary deduction report: month=%s, year=%s, cutoff=%s, record_count=%d, file=%s.',
                $this->formatAuditValue($this->monthLabel($validated['month'] ?? null)),
                $this->formatAuditValue($validated['year'] ?? 'All Year'),
                $this->formatAuditValue($this->cutoffLabel($validated['cutoff'] ?? null)),
                $rows->count(),
                $this->formatAuditValue($filename)
            )
        );

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Name', 'Amount', 'Deduction']);

            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->employee_name ?? 'N/A',
                    number_format((float) ($row->amount ?? 0), 2, '.', ''),
                    $row->deduction_name ?? 'N/A',
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function query(array $filters)
    {
        $query = DB::table('emlatededuc as eld')
            ->join('employee as e', 'e.id', '=', 'eld.emid')
            ->join('deduction as d', 'd.id', '=', 'eld.deducid')
            ->where('eld.postad', 1)
            ->selectRaw("
                CONCAT(
                    e.lname, ', ', e.fname,
                    IF(e.mname IS NOT NULL AND e.mname <> '', CONCAT(', ', e.mname), '')
                ) as employee_name,
                COALESCE(eld.payeeamt, 0) as amount,
                d.name as deduction_name
            ")
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');

        if (!empty($filters['month'])) {
            $query->where('eld.paymonpost', (int) $filters['month']);
        }

        if (!empty($filters['year'])) {
            $query->where('eld.payyrpost', (int) $filters['year']);
        }

        if (!empty($filters['cutoff'])) {
            $payTypePost = match ((string) $filters['cutoff']) {
                '15'   => 1,
                '30'   => 2,
                '1530' => 3,
                '1', '2', '3', '4', '5', '6', '7', '8' => (int) $filters['cutoff'],
            };

            $query->where('eld.paytypepost', $payTypePost);
        }

        return $query;
    }

    private function monthLabel(?int $month): string
    {
        if (empty($month)) {
            return 'All Month';
        }

        return match ($month) {
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
            default => 'Unknown Month',
        };
    }

    private function cutoffLabel(?string $cutoff): string
    {
        return match ($cutoff) {
            '15' => '15th of the month',
            '30' => '30th of the month',
            '1530' => '15th and 30th of the month',
            '1' => '15th of the month',
            '2' => '30th of the month',
            '3' => '15th and 30th of the month',
            '4' => '1st Week',
            '5' => '2nd Week',
            '6' => '3rd Week',
            '7' => '4th Week',
            '8' => '5th Week',
            default => 'All Cutoff',
        };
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
            // do not break page if logging fails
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
