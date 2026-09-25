<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Models\LateRecordPost;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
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
                    'sil_leave'      => 0.0,
                ];
            });
        $rows = $rows->concat($this->normalizedRows($validated))->values();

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

        return response()->streamDownload(function () use ($rows, $validated) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, ['Employee Name', 'Sick Leave', 'Vacation Leave', 'SIL']);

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
                    '0.00',
                ]);
            }

            foreach ($this->normalizedRows($validated) as $row) {
                fputcsv($file, [
                    $row['employee_name'],
                    number_format((float) $row['sick_leave'], 2, '.', ''),
                    number_format((float) $row['vacation_leave'], 2, '.', ''),
                    number_format((float) $row['sil_leave'], 2, '.', ''),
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

    /** @return Collection<int, array<string, mixed>> */
    private function normalizedRows(array $filters): Collection
    {
        if (! Schema::hasTable('dtr_leave_credit_conversions')) {
            return collect();
        }

        return DB::table('dtr_leave_credit_conversions as conversion')
            ->leftJoin('employee as employee', 'employee.id', '=', 'conversion.employee_id')
            ->where('conversion.status', 'active')
            ->where('conversion.posting_mode', 'leave_credit')
            ->when(! empty($filters['month']), fn ($query) => $query->where('conversion.credit_month', (int) $filters['month']))
            ->when(! empty($filters['year']), fn ($query) => $query->where('conversion.credit_year', (int) $filters['year']))
            ->selectRaw("TRIM(CONCAT(COALESCE(employee.lname,''), ', ', COALESCE(employee.fname,''), IFNULL(CONCAT(', ', employee.mname), ''))) AS employee_name, COALESCE(SUM(CASE WHEN conversion.bucket = 'sl' THEN conversion.leave_units ELSE 0 END), 0) AS sick_leave, COALESCE(SUM(CASE WHEN conversion.bucket = 'vl' THEN conversion.leave_units ELSE 0 END), 0) AS vacation_leave, COALESCE(SUM(CASE WHEN conversion.bucket = 'sil' THEN conversion.leave_units ELSE 0 END), 0) AS sil_leave")
            ->groupBy('conversion.employee_id', 'employee.lname', 'employee.fname', 'employee.mname')
            ->get()
            ->map(fn ($row): array => [
                'employee_name' => trim((string) ($row->employee_name ?? 'N/A')) ?: 'N/A',
                'sick_leave' => (float) ($row->sick_leave ?? 0),
                'vacation_leave' => (float) ($row->vacation_leave ?? 0),
                'sil_leave' => (float) ($row->sil_leave ?? 0),
            ]);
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
