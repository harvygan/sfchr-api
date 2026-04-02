<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmLoanModel;
use App\Models\LegacyPayReleaseModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IndividualController extends Controller
{
    private const MODULE_KEY = 'loan_individual_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('permission:report loan individual')->only([
            'index',
            'history',
            'paymentHistory',
        ]);

        $this->middleware('permission:report download loan individual')->only([
            'download',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            'view',
            'Viewed individual loan report page for reviewing employee loan balances and payment history.'
        );

        return view('pages.report.loan.individual');
    }

    public function history(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
        ]);

        $employeeId = (int) $validated['employee_id'];

        /*
         * Legacy PS source:
         * includes/emloan.php -> emloanindi($emid)
         *
         * Legacy join conditions:
         * - emloan.employee = payrelease.emid
         * - emloan.id = payrelease.lnid
         * - emloan.deduction = payrelease.payid
         */
        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->join('deduction as d', 'd.id', '=', 'l.deduction')
            ->join('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                    ->on('pr.lnid', '=', 'l.id')
                    ->on('pr.payid', '=', 'l.deduction');
            })
            ->where('e.id', $employeeId)
            ->groupBy(
                'e.id',
                'l.id',
                'e.lname',
                'e.fname',
                'e.mname',
                'd.name',
                'l.loanamt',
                'l.nomnth',
                'l.smnth',
                'l.emnth',
                'l.ldate'
            )
            ->orderBy('l.ldate', 'asc')
            ->orderBy('l.id', 'asc')
            ->get([
                'e.id as employee_id',
                'l.id as loan_id',
                'e.lname',
                'e.fname',
                'e.mname',
                'd.name as loan_name',
                'l.loanamt as loan_amount',
                'l.nomnth as no_of_month',
                'l.smnth as start',
                'l.emnth as pay_end',
                'l.ldate as date',
                DB::raw('COALESCE(SUM(pr.eeamt), 0) as amount_paid'),
                DB::raw('(COALESCE(l.loanamt, 0) - COALESCE(SUM(pr.eeamt), 0)) as balance'),
            ])
            ->values()
            ->map(function ($row, $index) {
                return [
                    'no'          => $index + 1,
                    'loan_id'     => (int) $row->loan_id,
                    'date'        => $row->date,
                    'loan_name'   => $row->loan_name ?? '',
                    'no_of_month' => (int) ($row->no_of_month ?? 0),
                    'start'       => $row->start ?? '',
                    'pay_end'     => $row->pay_end ?? '',
                    'loan_amount' => (float) ($row->loan_amount ?? 0),
                    'amount_paid' => (float) ($row->amount_paid ?? 0),
                    'balance'     => (float) ($row->balance ?? 0),
                ];
            });

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function paymentHistory(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'loan_id'     => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $employeeId = (int) $validated['employee_id'];
        $loanId = (int) $validated['loan_id'];

        $employee = EmployeeModel::query()
            ->select('id', 'fname', 'mname', 'lname')
            ->findOrFail($employeeId);

        $loan = EmLoanModel::query()
            ->with('deductionDetail:id,name')
            ->where('id', $loanId)
            ->where('employee', $employeeId)
            ->firstOrFail();

        /*
         * Legacy PS source:
         * includes/emloan.php
         * - emloanindiyr($loanId)
         * - emloanindimon($loanId)
         * - emloanindiamtmon($loanId, $month, $year)
         *
         * Base structure comes from emloansched.
         */
        $scheduleRows = DB::table('emloansched as s')
            ->join('emloan as l', 'l.id', '=', 's.emloan')
            ->where('l.id', $loanId)
            ->where('l.employee', $employeeId)
            ->groupBy('s.lyr', 's.lmnth')
            ->orderBy('s.lyr', 'asc')
            ->orderBy('s.lmnth', 'asc')
            ->get([
                's.lyr',
                's.lmnth',
            ]);

        $paymentRows = LegacyPayReleaseModel::query()
            ->where('emid', $employeeId)
            ->where('lnid', $loanId)
            ->groupBy('lyr', 'lmnth')
            ->orderBy('lyr', 'asc')
            ->orderBy('lmnth', 'asc')
            ->get([
                'lyr',
                'lmnth',
                DB::raw('COALESCE(SUM(eeamt), 0) as amount'),
            ])
            ->keyBy(function ($row) {
                return $row->lyr . '-' . $row->lmnth;
            });

        $yearMap = [];

        foreach ($scheduleRows as $row) {
            $year = (int) $row->lyr;
            $month = (int) $row->lmnth;
            $key = $year . '-' . $month;

            $amt = (float) ($paymentRows[$key]->amount ?? 0);

            if (!isset($yearMap[$year])) {
                $yearMap[$year] = [
                    'year'  => $year,
                    'jan'   => 0,
                    'feb'   => 0,
                    'mar'   => 0,
                    'apr'   => 0,
                    'may'   => 0,
                    'jun'   => 0,
                    'jul'   => 0,
                    'aug'   => 0,
                    'sep'   => 0,
                    'oct'   => 0,
                    'nov'   => 0,
                    'dec'   => 0,
                    'total' => 0,
                ];
            }

            $monthKey = match ($month) {
                1 => 'jan',
                2 => 'feb',
                3 => 'mar',
                4 => 'apr',
                5 => 'may',
                6 => 'jun',
                7 => 'jul',
                8 => 'aug',
                9 => 'sep',
                10 => 'oct',
                11 => 'nov',
                12 => 'dec',
                default => null,
            };

            if ($monthKey !== null) {
                $yearMap[$year][$monthKey] += $amt;
                $yearMap[$year]['total'] += $amt;
            }
        }

        $rows = array_values(array_map(function ($row) {
            foreach (['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec','total'] as $field) {
                $row[$field] = (float) $row[$field];
            }
            return $row;
        }, $yearMap));

        return response()->json([
            'employee_name' => $this->employeeName($employee),
            'loan_name'     => $loan->deductionDetail->name ?? 'Loan',
            'data'          => $rows,
        ]);
    }

    public function download(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
        ]);

        $employeeId = (int) $validated['employee_id'];

        $employee = EmployeeModel::query()
            ->select('id', 'ecode', 'fname', 'mname', 'lname')
            ->findOrFail($employeeId);

        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->join('deduction as d', 'd.id', '=', 'l.deduction')
            ->join('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                    ->on('pr.lnid', '=', 'l.id')
                    ->on('pr.payid', '=', 'l.deduction');
            })
            ->where('e.id', $employeeId)
            ->groupBy(
                'e.id',
                'l.id',
                'e.lname',
                'e.fname',
                'e.mname',
                'd.name',
                'l.loanamt',
                'l.nomnth',
                'l.smnth',
                'l.emnth',
                'l.ldate'
            )
            ->orderBy('l.ldate', 'asc')
            ->orderBy('l.id', 'asc')
            ->get([
                'l.ldate as date',
                'd.name as loan_name',
                'l.nomnth as no_of_month',
                'l.smnth as start',
                'l.emnth as pay_end',
                'l.loanamt as loan_amount',
                DB::raw('COALESCE(SUM(pr.eeamt), 0) as amount_paid'),
                DB::raw('(COALESCE(l.loanamt, 0) - COALESCE(SUM(pr.eeamt), 0)) as balance'),
            ]);

        $filename = 'loan_individual_' . $employeeId . '_' . now()->format('Ymd_His') . '.csv';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded individual loan history report: employee=%s, file=%s, record_count=%d.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($filename),
                $rows->count()
            ),
            (int) $employee->id
        );

        return response()->streamDownload(function () use ($rows, $employee) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Employee', $this->employeeName($employee)]);
            fputcsv($out, []);

            fputcsv($out, [
                'No.',
                'Date',
                'Loan',
                '# of Month',
                'Start',
                'Pay End',
                'Loan Amount',
                'Amount Paid',
                'Balance',
            ]);

            foreach ($rows as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row->date,
                    $row->loan_name,
                    $row->no_of_month,
                    $row->start,
                    $row->pay_end,
                    $this->formatAmount($row->loan_amount),
                    $this->formatAmount($row->amount_paid),
                    $this->formatAmount($row->balance),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function formatAmount($value): string
    {
        $number = (float) ($value ?? 0);

        if ($number == 0.0) {
            return '0';
        }

        return number_format($number, 3, '.', '');
    }

    private function employeeName(EmployeeModel $employee): string
    {
        $parts = [
            trim((string) ($employee->lname ?? '')),
            trim((string) ($employee->fname ?? '')),
            trim((string) ($employee->mname ?? '')),
        ];

        $last = $parts[0];
        $firstMiddle = trim($parts[1] . ' ' . $parts[2]);

        return trim($last . ', ' . $firstMiddle, ' ,');
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($this->employeeName($employee))
        );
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
            // Keep logging non-blocking so loan reports still work.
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
