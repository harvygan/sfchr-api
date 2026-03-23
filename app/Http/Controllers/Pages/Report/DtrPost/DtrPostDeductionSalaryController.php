<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\System\LogHistory;

class DtrPostDeductionSalaryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report dtrpost deduction salary'), 403);

        $this->logHistory('View DTR Post - Salary Deduction Page', 'View');

        return view('pages.report.DTRPost.DeductionSalary');
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report dtrpost deduction salary'), 403);

        $validated = $request->validate([
            'month'  => ['nullable', 'integer', 'between:1,12'],
            'year'   => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530'],
        ]);

        $rows = $this->query($validated)->get()->map(function ($row) {
            return [
                'employee_name'  => $row->employee_name ?? 'N/A',
                'amount'         => (float) ($row->amount ?? 0),
                'deduction_name' => $row->deduction_name ?? 'N/A',
            ];
        });

        $this->logHistory(
            'Load DTR Post - Salary Deduction List: ' . json_encode($validated),
            'View'
        );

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
            'cutoff' => ['nullable', 'string', 'in:15,30,1530'],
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

        $this->logHistory(
            'Download DTR Post - Salary Deduction: ' . json_encode($validated),
            'Download'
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
            };

            $query->where('eld.paytypepost', $payTypePost);
        }

        return $query;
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