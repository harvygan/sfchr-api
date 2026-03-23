<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DtrPostOvertimeSalary extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * UI cutoff -> DB paytype (old system)
     * UI: 15, 30, 1530
     * DB:  1,  2,   3
     */
    private function cutoffToPaytype(?string $cutoff): ?int
    {
        abort_unless(auth()->user()?->can('report dtrpost overtime salary'), 403);

        if ($cutoff === null || $cutoff === '') {
            return null;
        }

        return match ((string) $cutoff) {
            '15'      => 1,
            '30'      => 2,
            '1530'    => 3,
            '1', '2', '3' => (int) $cutoff,
            default   => null,
        };
    }

    private function paytypeToUiCutoff(?int $paytype): ?string
    {
        return match ((int) $paytype) {
            1       => '15',
            2       => '30',
            3       => '1530',
            default => null,
        };
    }

    private function buildQuery(?string $month, ?string $year, ?int $paytype)
    {
        return EmployeeOvertimeAddModel::query()
            ->with([
                'employee:id,lname,fname,mname',
                'benefit:id,code,name',
            ])
            ->when($month, fn ($q) => $q->where('paymon', $month))
            ->when($year, fn ($q) => $q->where('payyr', $year))
            ->when($paytype !== null, fn ($q) => $q->where('paytype', $paytype))
            ->orderBy('id');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report dtrpost overtime salary'), 403);

        $benefits = BenefitModel::query()
            ->select('id', 'code', 'name')
            ->where(function ($q) {
                $q->where('code', 'like', 'OT-%')
                  ->orWhere('name', 'like', 'Overtime%');
            })
            ->orderBy('name')
            ->get();

        $this->logHistory('View DTR Post - Salary Overtime Page', 'View');

        return view('pages.report.DTRPost.OvertimeSalary', compact('benefits'));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report dtrpost overtime salary'), 403);

        $validated = $request->validate([
            'month'  => ['nullable', 'integer', 'between:1,12'],
            'year'   => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3'],
        ]);

        $month   = $request->filled('month')
            ? str_pad((string) ((int) $request->month), 2, '0', STR_PAD_LEFT)
            : null;

        $year    = $request->filled('year')
            ? (string) ((int) $request->year)
            : null;

        $paytype = $this->cutoffToPaytype($request->cutoff);

        $rows = $this->buildQuery($month, $year, $paytype)->get();

        $data = $rows->map(function (EmployeeOvertimeAddModel $row) {
            $employee = $row->employee;
            $benefit  = $row->benefit;

            $employeeName = $employee
                ? trim(
                    ($employee->lname ?? '') . ', ' .
                    ($employee->fname ?? '') .
                    (empty($employee->mname) ? '' : ' ' . $employee->mname)
                )
                : ('EMPID: ' . ($row->emid ?? 'UNKNOWN'));

            return [
                'ot_id'         => (int) $row->id,
                'employee_name' => $employeeName,
                'amount'        => (float) ($row->payeeamt ?? 0),
                'benid'         => $row->benid,
                'benefit_name'  => $benefit?->name ?: ($benefit?->code ?: ('BENID: ' . ($row->benid ?? 'UNKNOWN'))),
                'paymon'        => $row->paymon,
                'payyr'         => $row->payyr,
                'paytype'       => $row->paytype,
            ];
        });

        $this->logHistory(
            'Load DTR Post - Salary Overtime List: ' . json_encode([
                'month'   => $month,
                'year'    => $year,
                'paytype' => $paytype,
            ]),
            'View'
        );

        return response()->json([
            'status' => true,
            'data'   => $data,
            'used'   => [
                'month'   => $month,
                'year'    => $year,
                'paytype' => $paytype,
            ],
        ]);
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download dtrpost overtime salary'), 403);

        $validated = $request->validate([
            'month'  => ['nullable', 'integer', 'between:1,12'],
            'year'   => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3'],
        ]);

        $month   = $request->filled('month')
            ? str_pad((string) ((int) $request->month), 2, '0', STR_PAD_LEFT)
            : null;

        $year    = $request->filled('year')
            ? (string) ((int) $request->year)
            : null;

        $paytype = $this->cutoffToPaytype($request->cutoff);

        $rows = $this->buildQuery($month, $year, $paytype)->get();

        $this->logHistory(
            'Download DTR Post - Salary Overtime: ' . json_encode([
                'month'   => $month,
                'year'    => $year,
                'paytype' => $paytype,
            ]),
            'Download'
        );

        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');
            fprintf($h, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($h, ['Employee Name', 'Amount', 'Benefits', 'Month', 'Year', 'Cutoff']);

            foreach ($rows as $row) {
                $employee = $row->employee;
                $benefit  = $row->benefit;

                $employeeName = $employee
                    ? trim(
                        ($employee->lname ?? '') . ', ' .
                        ($employee->fname ?? '') .
                        (empty($employee->mname) ? '' : ' ' . $employee->mname)
                    )
                    : ('EMPID: ' . ($row->emid ?? 'UNKNOWN'));

                $benefitName = $benefit?->name ?: ($benefit?->code ?: ('BENID: ' . ($row->benid ?? 'UNKNOWN')));

                fputcsv($h, [
                    $employeeName,
                    number_format((float) ($row->payeeamt ?? 0), 2, '.', ''),
                    $benefitName,
                    $row->paymon ?? '',
                    $row->payyr ?? '',
                    $this->paytypeToUiCutoff((int) $row->paytype) ?? $row->paytype,
                ]);
            }

            fclose($h);
        }, 'DTR_Overtime.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function update(Request $request)
    {
        abort_unless(auth()->user()?->can('report dtrpost update overtime salary'), 403);

        $v = Validator::make($request->all(), [
            'id'     => ['required', 'integer'],
            'benid'  => ['nullable', 'integer'],
            'amount' => ['required', 'numeric'],
            'month'  => ['nullable', 'integer', 'between:1,12'],
            'year'   => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3'],
        ]);

        if ($v->fails()) {
            return response()->json([
                'success' => false,
                'message' => $v->errors()->first(),
            ], 422);
        }

        $row = EmployeeOvertimeAddModel::query()->find((int) $request->id);

        if (!$row) {
            return response()->json([
                'success' => false,
                'message' => 'Record not found.',
            ], 404);
        }

        $month = $request->filled('month')
            ? str_pad((string) ((int) $request->month), 2, '0', STR_PAD_LEFT)
            : $row->paymon;

        $year = $request->filled('year')
            ? (string) ((int) $request->year)
            : $row->payyr;

        $paytype = $request->filled('cutoff')
            ? $this->cutoffToPaytype($request->cutoff)
            : (int) $row->paytype;

        $old = $row->getOriginal();

        $row->update([
            'payeeamt' => $request->amount,
            'benid'    => $request->benid ?: null,
            'paymon'   => $month,
            'payyr'    => $year,
            'paytype'  => $paytype,
            'monot'    => $month,
            'yrot'     => $year,
            'typeot'   => $paytype,
        ]);

        $this->logHistory(
            'Update DTR Post - Salary Overtime: old=' . json_encode($old) . ', new=' . json_encode($row->fresh()->toArray()),
            'Update'
        );

        return response()->json([
            'success' => true,
            'message' => 'Overtime updated successfully.',
        ]);
    }

    public function delete(Request $request)
    {
        abort_unless(auth()->user()?->can('report dtrpost delete overtime salary'), 403);

        $validated = $request->validate([
            'id' => ['required', 'integer'],
        ]);

        $row = EmployeeOvertimeAddModel::query()->find((int) $validated['id']);

        if (!$row) {
            return response()->json([
                'success' => false,
                'message' => 'Record not found.',
            ], 404);
        }

        $old = $row->toArray();
        $row->delete();

        $this->logHistory(
            'Delete DTR Post - Salary Overtime: ' . json_encode($old),
            'Delete'
        );

        return response()->json([
            'success' => true,
            'message' => 'Overtime deleted successfully.',
        ]);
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