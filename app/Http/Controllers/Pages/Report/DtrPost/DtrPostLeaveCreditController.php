<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Models\LateRecordPost;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;

class DtrPostLeaveCreditController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report dtrpost leave credit'), 403);

        $this->logHistory('View DTR Post - Leave Credits Page', 'View');

        return view('pages.report.DTRPost.LeaveCredit');
    }

    public function list(Request $request)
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

        $this->logHistory(
            'Load DTR Post - Leave Credits List: ' . json_encode($validated),
            'View'
        );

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

        $this->logHistory(
            'Download DTR Post - Leave Credits: ' . json_encode($validated),
            'Download'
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
            // do not break page if logging fails
        }
    }
}