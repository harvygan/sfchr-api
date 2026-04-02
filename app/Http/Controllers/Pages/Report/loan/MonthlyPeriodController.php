<?php

namespace App\Http\Controllers\Pages\Report\loan;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\EmLoanModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MonthlyPeriodController extends Controller
{
    private const MODULE_KEY = 'loan_monthly_report';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('permission:report loan monthly period')->only([
            'index',
            'loans',
            'list',
        ]);

        $this->middleware('permission:report download loan monthly period')->only([
            'download',
        ]);
    }

    public function index()
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name', 'asc')
            ->get();

        // Verified from old PS: Department class uses comoffice
        $departments = DB::table('comoffice')
            ->select('id', 'name')
            ->orderBy('name', 'asc')
            ->get();

        $this->logActivity(
            'view',
            'Viewed loan monthly period report page for filtering loan deductions by branch, department, month, year, and cutoff.'
        );

        return view('pages.report.loan.MonthlyPeriod', compact('branches', 'departments'));
    }

    public function loans()
    {
        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->join('deduction as d', 'd.id', '=', 'l.deduction')
            ->select('d.id', 'd.name')
            ->groupBy('d.id', 'd.name')
            ->orderBy('d.name', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'id' => (int) $row->id,
                    'name' => $row->name ?? '',
                ];
            })
            ->values();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $rows = $this->buildRows(
            $filters['branch_id'],
            $filters['department_id'],
            $filters['loan_id'],
            $filters['month'],
            $filters['year'],
            $filters['cutoff']
        );

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function download(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $rows = $this->buildRows(
            $filters['branch_id'],
            $filters['department_id'],
            $filters['loan_id'],
            $filters['month'],
            $filters['year'],
            $filters['cutoff']
        );

        $branchName = 'All Branch';
        if (!empty($filters['branch_id'])) {
            $branchName = ComBranch::query()
                ->where('id', $filters['branch_id'])
                ->value('name') ?? 'All Branch';
        }

        $departmentName = 'All Department';
        if (!empty($filters['department_id'])) {
            $departmentName = DB::table('comoffice')
                ->where('id', $filters['department_id'])
                ->value('name') ?? 'All Department';
        }

        $loanName = 'All';
        if (!empty($filters['loan_id'])) {
            $loanName = DB::table('deduction')
                ->where('id', $filters['loan_id'])
                ->value('name') ?? 'All';
        }

        $filename = 'loan_monthly_period_' . now()->format('Ymd_His') . '.csv';

        $this->logActivity(
            'download',
            sprintf(
                'Downloaded loan monthly period report: branch=%s, department=%s, loan=%s, month=%s, year=%s, cutoff=%s, record_count=%d, file=%s.',
                $this->formatAuditValue($branchName),
                $this->formatAuditValue($departmentName),
                $this->formatAuditValue($loanName),
                $this->formatAuditValue($this->monthName($filters['month'])),
                $this->formatAuditValue($filters['year'] ?: 'All Year'),
                $this->formatAuditValue($this->cutoffLabel($filters['cutoff'])),
                count($rows),
                $this->formatAuditValue($filename)
            )
        );

        return response()->streamDownload(function () use ($rows, $filters, $branchName, $departmentName, $loanName) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Loan Monthly Period Report']);
            fputcsv($out, ['Branch', $branchName]);
            fputcsv($out, ['Department', $departmentName]);
            fputcsv($out, ['Loan', $loanName]);
            fputcsv($out, ['Month', $this->monthName($filters['month'])]);
            fputcsv($out, ['Year', $filters['year'] ?: 'All Year']);
            fputcsv($out, ['Cutoff', $this->cutoffLabel($filters['cutoff'])]);
            fputcsv($out, []);

            fputcsv($out, [
                'No.',
                'Name',
                'Account #',
                'Beginning Month',
                'Remaining Month',
                'Amount',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['no'],
                    $row['employee_name'],
                    $row['account_no'],
                    $row['begin_month'],
                    $row['remaining_month'],
                    $this->formatAmount($row['amount']),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            // Verified from old PS department.php
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
            'loan_id'       => ['nullable', 'integer'],
            'month'         => ['nullable', 'integer', 'between:1,12'],
            'year'          => ['nullable', 'integer', 'between:2000,2100'],
            'cutoff'        => ['nullable', 'in:15,30,both'],
        ]);

        return [
            'branch_id'     => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'loan_id'       => !empty($validated['loan_id']) ? (int) $validated['loan_id'] : null,
            'month'         => !empty($validated['month']) ? (int) $validated['month'] : null,
            'year'          => !empty($validated['year']) ? (int) $validated['year'] : null,
            'cutoff'        => !empty($validated['cutoff']) ? (string) $validated['cutoff'] : 'both',
        ];
    }

    private function buildRows(
        ?int $branchId,
        ?int $departmentId,
        ?int $loanId,
        ?int $month,
        ?int $year,
        string $cutoff
    ): array {
        /*
         * VERIFIED FROM OLD PS:
         * emloanlistmon / emloanlistbranchmon / emloanlistdeptmon / emloanlistbranchdeptmon
         *
         * Old PS joins:
         * emloan.employee = employee.id
         * emloan.employee = payrelease.emid
         * emloan.id = payrelease.lnid
         *
         * Old PS filters:
         * employee.branch
         * employee.dept
         * emloan.deduction
         * payrelease.lmnth
         * payrelease.lyr
         * payrelease.payprd
         *
         * Old PS row amount:
         * payrelease.eeamt
         */

        $payreleaseSub = DB::table('payrelease as pr')
            ->selectRaw('pr.emid, pr.lnid, SUM(COALESCE(pr.eeamt, 0)) as period_amount')
            ->when(!empty($month), function ($query) use ($month) {
                $query->where('pr.lmnth', $month);
            })
            ->when(!empty($year), function ($query) use ($year) {
                $query->where('pr.lyr', $year);
            });

        if ($cutoff === '15') {
            $payreleaseSub->where('pr.payprd', 1);
        } elseif ($cutoff === '30') {
            $payreleaseSub->where('pr.payprd', 2);
        } else {
            // legacy "3" option is broken; correct it here
            $payreleaseSub->whereIn('pr.payprd', [1, 2]);
        }

        $payreleaseSub->groupBy('pr.emid', 'pr.lnid');

        /*
         * VERIFIED FROM remloanmonthcnt():
         * count distinct month/year from payrelease by employee + loan
         */
        $paidMonthCountSub = DB::table('payrelease as pr')
            ->selectRaw("pr.emid, pr.lnid, COUNT(DISTINCT CONCAT(pr.lyr, '-', LPAD(pr.lmnth, 2, '0'))) as paid_month_count")
            ->groupBy('pr.emid', 'pr.lnid');

        $rows = EmLoanModel::query()
            ->from('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->joinSub($payreleaseSub, 'p', function ($join) {
                $join->on('p.emid', '=', 'l.employee')
                    ->on('p.lnid', '=', 'l.id');
            })
            ->leftJoinSub($paidMonthCountSub, 'pm', function ($join) {
                $join->on('pm.emid', '=', 'l.employee')
                    ->on('pm.lnid', '=', 'l.id');
            })
            ->when(!empty($loanId), function ($query) use ($loanId) {
                $query->where('l.deduction', $loanId);
            })
            ->when(!empty($branchId), function ($query) use ($branchId) {
                $query->where('e.branch', $branchId);
            })
            ->when(!empty($departmentId), function ($query) use ($departmentId) {
                // Verified from old PS emloanlistdeptmon(): employee.dept
                $query->where('e.dept', $departmentId);
            })
            ->orderBy('e.lname', 'asc')
            ->orderBy('e.fname', 'asc')
            ->orderBy('e.mname', 'asc')
            ->orderBy('l.id', 'asc')
            ->get([
                'l.id as loan_id',
                'l.employee as employee_id',
                'l.accntno as account_no',
                'l.smnth as begin_month',
                'l.nomnth as total_months',
                'e.lname',
                'e.fname',
                'e.mname',
                DB::raw('COALESCE(p.period_amount, 0) as amount'),
                DB::raw('COALESCE(pm.paid_month_count, 0) as paid_month_count'),
            ]);

        return $rows->values()->map(function ($row, $index) {
            $remainingMonth = max(
                (int) ($row->total_months ?? 0) - (int) ($row->paid_month_count ?? 0),
                0
            );

            return [
                'no'              => $index + 1,
                'loan_id'         => (int) $row->loan_id,
                'employee_id'     => (int) $row->employee_id,
                'employee_name'   => $this->employeeName($row),
                'account_no'      => $row->account_no ?? '',
                'begin_month'     => $row->begin_month ?? '',
                'remaining_month' => $remainingMonth,
                'amount'          => (float) ($row->amount ?? 0),
            ];
        })->all();
    }

    private function employeeName(object $row): string
    {
        $lname = trim((string) ($row->lname ?? ''));
        $fname = trim((string) ($row->fname ?? ''));
        $mname = trim((string) ($row->mname ?? ''));

        // verified from viewlist.php
        $full = trim($lname . ', ' . $fname . ($mname !== '' ? ' ' . strtoupper(substr($mname, 0, 1)) . '.' : ''));

        return trim($full, ' ,');
    }

    private function formatAmount($value): string
    {
        $number = (float) ($value ?? 0);

        if ($number == 0.0) {
            return '0';
        }

        return number_format($number, 3, '.', '');
    }

    private function monthName(?int $month): string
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
            default => '',
        };
    }

    private function cutoffLabel(string $cutoff): string
    {
        return match ($cutoff) {
            '15' => '15th of the month',
            '30' => '30th of the month',
            'both' => '15th & 30th of the month',
            default => '',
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
            // Keep logging non-blocking so report actions still work.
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
