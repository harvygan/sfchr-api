<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EmployeePayslipController extends Controller
{
    private const MODULE_KEY = 'employee_payslip';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
    }

    public function index(): View
    {
        $employeeId = $this->resolveEmployeeId();
        $employee = $this->resolveEmployeeRecord($employeeId);

        $years = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('payrel', 1)
            ->select('lyr')
            ->distinct()
            ->orderByDesc('lyr')
            ->pluck('lyr');

        $defaultYear = (int) ($years->first() ?? now()->year);
        $defaultMonth = str_pad((string) now()->month, 2, '0', STR_PAD_LEFT);

        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee payslip page: employee=%s.',
                $this->formatEmployeeReference($employee)
            ),
            $employeeId
        );

        return view('pages.employee_page.employee_pay_slip.index', [
            'years' => $years,
            'defaultYear' => $defaultYear,
            'defaultMonth' => $defaultMonth,
        ]);
    }

    public function periods(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();

        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
        ]);

        $periods = DB::table('payrelease as pr')
            ->join('payperiordrec as pp', 'pp.id', '=', 'pr.payprd')
            ->where('pr.emid', $employeeId)
            ->where('pr.payrel', 1)
            ->where('pr.lmnth', (int) $validated['month'])
            ->where('pr.lyr', (int) $validated['year'])
            ->select([
                'pr.payprd as id',
                'pp.title',
            ])
            ->distinct()
            ->orderBy('pr.payprd')
            ->get();

        return response()->json([
            'periods' => $periods,
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();

        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
            'period' => ['required', 'integer'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $period = (int) $validated['period'];

        $employee = DB::table('employee as e')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->where('e.id', $employeeId)
            ->select([
                'e.id',
                'e.ecode',
                'e.fname',
                'e.mname',
                'e.lname',
                'p.title as position_title',
                'b.name as branch_name',
                'd.name as department_name',
            ])
            ->first();

        if (! $employee) {
            return response()->json([
                'message' => 'Employee record not found.',
            ], 404);
        }

        $periodInfo = DB::table('payperiordrec')
            ->where('id', $period)
            ->first();

        $released = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $period)
            ->where('payrel', 1)
            ->exists();

        if (! $released) {
            return response()->json([
                'message' => 'Payslip is not available for the selected period.',
            ], 404);
        }

        $rows = DB::table('payrelease as pr')
            ->leftJoin('benefit as ben', 'ben.id', '=', 'pr.payid')
            ->leftJoin('deduction as ded', 'ded.id', '=', 'pr.payid')
            ->where('pr.emid', $employeeId)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $period)
            ->where('pr.payrel', 1)
            ->selectRaw("
                pr.paytype,
                pr.payid,
                SUM(pr.eeamt) as employee_amount,
                SUM(pr.eramt) as employer_amount,
                MAX(ben.name) as benefit_name,
                MAX(ded.name) as deduction_name
            ")
            ->groupBy('pr.paytype', 'pr.payid')
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->get();

        $basicSalary = 0.0;
        $earnings = [];
        $deductions = [];

        foreach ($rows as $row) {
            $amount = (float) $row->employee_amount;

            if ((int) $row->paytype === 1) {
                $basicSalary += $amount;
                continue;
            }

            if (in_array((int) $row->paytype, [2, 3], true)) {
                $earnings[] = [
                    'label' => $row->benefit_name ?: 'Benefit',
                    'amount' => $amount,
                    'paytype' => (int) $row->paytype,
                    'payid' => (int) $row->payid,
                ];
                continue;
            }

            if (in_array((int) $row->paytype, [4, 5, 6, 7], true)) {
                $deductions[] = [
                    'label' => $row->deduction_name ?: 'Deduction',
                    'amount' => $amount,
                    'paytype' => (int) $row->paytype,
                    'payid' => (int) $row->payid,
                ];
            }
        }

        $totalEarnings = $basicSalary + collect($earnings)->sum('amount');
        $totalDeductions = collect($deductions)->sum('amount');
        $netPay = $totalEarnings - $totalDeductions;

        $monthLabel = Carbon::createFromDate($year, $month, 1)->format('F');

        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee payslip details: employee=%s, month=%s, year=%s, period_id=%d, period_title=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($monthLabel),
                $this->formatAuditValue($year),
                $period,
                $this->formatAuditValue($periodInfo->title ?? 'Payroll Period')
            ),
            $employeeId
        );

        return response()->json([
            'employee' => [
                'id' => $employee->id,
                'code' => $employee->ecode,
                'name' => trim("{$employee->fname} {$employee->mname} {$employee->lname}"),
                'position' => $employee->position_title,
                'branch' => $employee->branch_name,
                'department' => $employee->department_name,
            ],
            'period' => [
                'month' => $month,
                'month_label' => $monthLabel,
                'year' => $year,
                'period' => $period,
                'title' => $periodInfo->title ?? 'Payroll Period',
            ],
            'summary' => [
                'basic_salary' => round($basicSalary, 2),
                'gross_pay' => round($totalEarnings, 2),
                'total_deductions' => round($totalDeductions, 2),
                'net_pay' => round($netPay, 2),
            ],
            'earnings' => $earnings,
            'deductions' => $deductions,
        ]);
    }

    private function resolveEmployeeId(): int
    {
        $user = Auth::user();

        if (! $user) {
            throw new AccessDeniedHttpException('Unauthenticated.');
        }

        if (! empty($user->employee_id)) {
            return (int) $user->employee_id;
        }

        if (method_exists($user, 'employee')) {
            $employee = $user->employee;

            if (! $employee && method_exists($user->employee(), 'first')) {
                $employee = $user->employee()->first();
            }

            if ($employee && ! empty($employee->id)) {
                return (int) $employee->id;
            }
        }

        throw new AccessDeniedHttpException('No employee account is linked to this user.');
    }

    private function resolveEmployeeRecord(int $employeeId): ?object
    {
        return DB::table('employee')
            ->where('id', $employeeId)
            ->select([
                'id',
                'ecode',
                'fname',
                'mname',
                'lname',
            ])
            ->first();
    }

    private function formatEmployeeReference(?object $employee): string
    {
        if (! $employee) {
            return 'id=null, ecode=null, name=Unknown';
        }

        $name = trim(
            trim((string) ($employee->fname ?? '')) . ' ' .
            trim((string) ($employee->mname ?? '')) . ' ' .
            trim((string) ($employee->lname ?? ''))
        );

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) ($employee->id ?? 0),
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($name !== '' ? $name : null)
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
            // keep logging non-blocking for payslip access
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
