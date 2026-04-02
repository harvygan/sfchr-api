<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Models\LateRecordPost;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DtrPostLeaveCreditController extends Controller
{
    private const MODULE_KEY = 'dtr_post_leave_credit_report';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report dtrpost leave credit'), 403);

        $this->writeActivityLog(
            activity: 'Viewed DTR post leave credit report page for posted leave credit transactions.'
        );

        return view('pages.report.DTRPost.LeaveCredit');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report dtrpost leave credit'), 403);

        $validated = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year'  => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $rows = $this->baseQuery($validated)
            ->get()
            ->map(function (LateRecordPost $post, int $index) {
                $employee = $post->employee;
                $leaveCredit = $post->leaveCreditRecords->first();

                $employeeName = $employee
                    ? trim(
                        ($employee->lname ?? '') . ', ' .
                        ($employee->fname ?? '') .
                        (empty($employee->mname) ? '' : ', ' . $employee->mname)
                    )
                    : ('DTRID: ' . ($post->emid ?? 'UNKNOWN'));

                return [
                    'no'             => $index + 1,
                    'employee_name'  => $employeeName ?: 'N/A',
                    'sick_leave'     => (float) ($leaveCredit->sickrec ?? 0),
                    'vacation_leave' => (float) ($leaveCredit->vacrec ?? 0),
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download dtrpost leave credit'), 403);

        $validated = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year'  => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $rows = $this->baseQuery($validated)->get();

        $monthPart = !empty($validated['month'])
            ? str_pad((string) $validated['month'], 2, '0', STR_PAD_LEFT)
            : 'all';

        $yearPart = !empty($validated['year'])
            ? (string) $validated['year']
            : 'all';

        $filename = "leave_credits_{$yearPart}_{$monthPart}.csv";

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded DTR post leave credit report: '
            . $this->buildFilterSummary($validated, $rows->count()) . '.'
        );

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Employee Name', 'Sick Leave', 'Vacation Leave']);

            foreach ($rows as $post) {
                $employee = $post->employee;
                $leaveCredit = $post->leaveCreditRecords->first();

                $employeeName = $employee
                    ? trim(
                        ($employee->lname ?? '') . ', ' .
                        ($employee->fname ?? '') .
                        (empty($employee->mname) ? '' : ', ' . $employee->mname)
                    )
                    : ('DTRID: ' . ($post->emid ?? 'UNKNOWN'));

                fputcsv($file, [
                    $employeeName ?: 'N/A',
                    number_format((float) ($leaveCredit->sickrec ?? 0), 2, '.', ''),
                    number_format((float) ($leaveCredit->vacrec ?? 0), 2, '.', ''),
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function baseQuery(array $filters)
    {
        return LateRecordPost::query()
            ->with([
                'employee:id,dtrid,lname,fname,mname',
                'leaveCreditRecords:id,recid,sickrec,vacrec',
            ])
            ->where('postad', 1)
            ->where('postype', 2)
            ->when(
                !empty($filters['month']),
                fn ($q) => $q->where('recmon', str_pad((string) $filters['month'], 2, '0', STR_PAD_LEFT))
            )
            ->when(
                !empty($filters['year']),
                fn ($q) => $q->where('recyr', (string) $filters['year'])
            );
    }

    private function buildFilterSummary(array $filters, int $rowCount): string
    {
        $month = !empty($filters['month'])
            ? $this->monthLabel((int) $filters['month'])
            : 'All Months';

        $year = !empty($filters['year'])
            ? (string) $filters['year']
            : 'All Years';

        return 'month=' . $month
            . ', year=' . $year
            . ', rows=' . $rowCount;
    }

    private function monthLabel(int $month): string
    {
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
            default => '',
        };
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // do not break page if logging fails
        }
    }
}
