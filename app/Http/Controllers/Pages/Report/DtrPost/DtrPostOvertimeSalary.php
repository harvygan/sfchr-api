<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeOvertimeAddModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DtrPostOvertimeSalary extends Controller
{
    private const MODULE_KEY = 'dtr_post_overtime_salary_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('auth');
    }

 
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
            '1', '2', '3', '4', '5', '6', '7', '8' => (int) $cutoff,
            default   => null,
        };
    }

    private function paytypeToUiCutoff(?int $paytype): ?string
    {
        return match ((int) $paytype) {
            1       => '15',
            2       => '30',
            3       => '1530',
            4, 5, 6, 7, 8 => (string) $paytype,
            default => null,
        };
    }

    private function buildQuery(?string $month, ?string $year, ?int $paytype)
    {
        return EmployeeOvertimeAddModel::query()
            ->with([
                'employee:id,ecode,lname,fname,mname',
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

        $this->logActivity(
            'view',
            'Viewed DTR post salary overtime report page for reviewing posted overtime salary by benefit, month, year, and cutoff.'
        );

        return view('pages.report.DTRPost.OvertimeSalary', compact('benefits'));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report dtrpost overtime salary'), 403);

        $validated = $request->validate([
            'month'  => ['nullable', 'numeric', 'between:1,12'],
            'year'   => ['nullable', 'numeric', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8'],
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
            'month'  => ['nullable', 'numeric', 'between:1,12'],
            'year'   => ['nullable', 'numeric', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8'],
        ]);

        $month   = $request->filled('month')
            ? str_pad((string) ((int) $request->month), 2, '0', STR_PAD_LEFT)
            : null;

        $year    = $request->filled('year')
            ? (string) ((int) $request->year)
            : null;

        $paytype = $this->cutoffToPaytype($request->cutoff);

        $rows = $this->buildQuery($month, $year, $paytype)->get();

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded DTR post salary overtime report: month=%s, year=%s, cutoff=%s, record_count=%d, file=%s.',
                $this->formatAuditValue($this->monthLabel($month)),
                $this->formatAuditValue($year ?? 'All Year'),
                $this->formatAuditValue($this->cutoffLabel($paytype)),
                $rows->count(),
                $this->formatAuditValue('DTR_Overtime.csv')
            )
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
            'month'  => ['nullable', 'numeric', 'between:1,12'],
            'year'   => ['nullable', 'numeric', 'between:2000,2100'],
            'cutoff' => ['nullable', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8'],
        ]);

        if ($v->fails()) {
            return response()->json([
                'success' => false,
                'message' => $v->errors()->first(),
            ], 422);
        }

        $row = EmployeeOvertimeAddModel::query()
            ->with([
                'employee:id,ecode,lname,fname,mname',
                'benefit:id,code,name',
            ])
            ->find((int) $request->id);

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

        $oldAmount = (float) ($row->payeeamt ?? 0);
        $oldBenefit = $row->benefit;
        $oldBenid = $row->benid;
        $oldMonth = (string) ($row->paymon ?? '');
        $oldYear = (string) ($row->payyr ?? '');
        $oldPaytype = (int) ($row->paytype ?? 0);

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

        $row->load([
            'employee:id,ecode,lname,fname,mname',
            'benefit:id,code,name',
        ]);

        $this->logActivity(
            'update',
            sprintf(
                'Updated DTR post salary overtime: id=%d, employee=%s, benefit=%s -> %s, amount=%s -> %s, period=%s -> %s.',
                (int) $row->id,
                $this->formatEmployeeReference($row->employee, $row->emid),
                $this->formatBenefitReference($oldBenefit, $oldBenefit?->id ?? $oldBenid),
                $this->formatBenefitReference($row->benefit, $row->benid),
                $this->formatDecimal($oldAmount),
                $this->formatDecimal((float) ($row->payeeamt ?? 0)),
                $this->formatPeriodLabel($oldMonth, $oldYear, $oldPaytype),
                $this->formatPeriodLabel((string) ($row->paymon ?? ''), (string) ($row->payyr ?? ''), (int) ($row->paytype ?? 0))
            ),
            !empty($row->emid) ? (int) $row->emid : null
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

        $row = EmployeeOvertimeAddModel::query()
            ->with([
                'employee:id,ecode,lname,fname,mname',
                'benefit:id,code,name',
            ])
            ->find((int) $validated['id']);

        if (!$row) {
            return response()->json([
                'success' => false,
                'message' => 'Record not found.',
            ], 404);
        }

        $activity = sprintf(
            'Deleted DTR post salary overtime: id=%d, employee=%s, benefit=%s, amount=%s, period=%s.',
            (int) $row->id,
            $this->formatEmployeeReference($row->employee, $row->emid),
            $this->formatBenefitReference($row->benefit, $row->benid),
            $this->formatDecimal((float) ($row->payeeamt ?? 0)),
            $this->formatPeriodLabel((string) ($row->paymon ?? ''), (string) ($row->payyr ?? ''), (int) ($row->paytype ?? 0))
        );
        $row->delete();

        $this->logActivity('delete', $activity, !empty($row->emid) ? (int) $row->emid : null);

        return response()->json([
            'success' => true,
            'message' => 'Overtime deleted successfully.',
        ]);
    }

    private function employeeName(?EmployeeModel $employee, mixed $fallbackEmployeeId = null): string
    {
        if (!$employee) {
            return 'EMPID: ' . $this->formatAuditValue($fallbackEmployeeId ?? 'UNKNOWN');
        }

        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (empty($employee->mname) ? '' : ' ' . $employee->mname)
        );
    }

    private function formatEmployeeReference(?EmployeeModel $employee, mixed $fallbackEmployeeId = null): string
    {
        return sprintf(
            'id=%s, ecode=%s, name=%s',
            $this->formatAuditValue($employee?->id ?? $fallbackEmployeeId),
            $this->formatAuditValue($employee?->ecode ?? null),
            $this->formatAuditValue($this->employeeName($employee, $fallbackEmployeeId))
        );
    }

    private function formatBenefitReference(?BenefitModel $benefit, mixed $fallbackBenefitId = null): string
    {
        return sprintf(
            'id=%s, code=%s, name=%s',
            $this->formatAuditValue($benefit?->id ?? $fallbackBenefitId),
            $this->formatAuditValue($benefit?->code ?? null),
            $this->formatAuditValue($benefit?->name ?? null)
        );
    }

    private function monthLabel(?string $month): string
    {
        if (empty($month)) {
            return 'All Month';
        }

        return match ((int) $month) {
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

    private function cutoffLabel(?int $paytype): string
    {
        return match ($paytype) {
            1 => '15th of the month',
            2 => '30th of the month',
            3 => '15th and 30th of the month',
            4 => '1st Week',
            5 => '2nd Week',
            6 => '3rd Week',
            7 => '4th Week',
            8 => '5th Week',
            default => 'All Cutoff',
        };
    }

    private function formatPeriodLabel(?string $month, ?string $year, ?int $paytype): string
    {
        return sprintf(
            '%s/%s - %s',
            $this->formatAuditValue($year ?: 'Unknown'),
            str_pad((string) ($month ?: '0'), 2, '0', STR_PAD_LEFT),
            $this->cutoffLabel($paytype)
        );
    }

    private function formatDecimal(float $value, int $precision = 2): string
    {
        return number_format($value, $precision, '.', '');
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
