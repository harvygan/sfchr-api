<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use App\Services\Payroll\EmployeePayslipReadService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EmployeePayslipController extends Controller
{
    private const MODULE_KEY = 'employee_payslip';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly EmployeePayslipReadService $payslips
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

        return response()->json([
            'periods' => $this->payslips->periods(
                $employeeId,
                (int) $validated['month'],
                (int) $validated['year'],
            ),
        ]);
    }

    public function runs(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();
        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
            'period' => ['required', 'integer'],
            'coverage_type' => ['required', 'string', 'in:cutoff,weekly,custom'],
        ]);

        return response()->json([
            'runs' => $this->payslips->runs(
                $employeeId,
                (int) $validated['month'],
                (int) $validated['year'],
                (int) $validated['period'],
                $validated['coverage_type'],
            ),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $employeeId = $this->resolveEmployeeId();

        $validated = $request->validate([
            'month' => ['required', 'digits:2'],
            'year' => ['required', 'digits:4'],
            'period' => ['required', 'integer'],
            'coverage_type' => ['required', 'string', 'in:cutoff,weekly,custom'],
            'run' => ['required', 'string', 'size:64'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $period = (int) $validated['period'];
        $coverageType = $validated['coverage_type'];
        $result = $this->payslips->detailForRun(
            $employeeId,
            $month,
            $year,
            $period,
            $coverageType,
            $validated['run'],
        );

        if (! $result['found']) {
            $message = match ($result['reason'] ?? '') {
                'employee' => 'Employee record not found.',
                'release' => 'Payslip is not available for the selected period.',
                default => 'The selected released payroll run is no longer available. Refresh the period choices and try again.',
            };

            return response()->json(['message' => $message], 404);
        }

        $employee = $this->resolveEmployeeRecord($employeeId);
        $data = $result['data'];
        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee payslip details: employee=%s, month=%s, year=%s, period_id=%d, period_title=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($data['period']['month_label']),
                $this->formatAuditValue($year),
                $period,
                $this->formatAuditValue($data['period']['title'])
            ),
            $employeeId
        );

        return response()->json($data);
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
