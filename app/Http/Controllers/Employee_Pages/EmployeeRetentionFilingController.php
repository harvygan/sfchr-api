<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Services\EmployeeRetentionFilingPrintService;
use App\Services\RetentionRequestService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\PayrollDeductionScheduleService;
use App\Services\RetentionPercentagePreviewService;
use App\Services\RetentionScheduleCalculator;
use App\Services\ManualPayrollStartPeriodResolver;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeRetentionFilingController extends Controller
{
    private const FIXED_NOTED_BY = 'AR. ARMANDO S. TAN / EDINA L. TAN';

    public function __construct(
        private readonly RetentionRequestService $requestService,
        private readonly EmployeeRetentionFilingPrintService $printService,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
        private readonly RetentionScheduleCalculator $scheduleCalculator,
        private readonly RetentionPercentagePreviewService $percentagePreview,
        private readonly ManualPayrollStartPeriodResolver $manualStartPeriodResolver
    ) {
        $this->middleware('permission:employee retention filing')->except(['print']);
        $this->middleware('permission:employee retention filing print')->only(['print']);
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();

        return view('pages.employee_page.filling.retention.index', [
            'employee' => $employee->loadMissing(['branchDetail', 'position']),
            'today' => now()->toDateString(),
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $rows = EmployeeRetentionRequest::query()
            ->with([
                'operationsManager:id,fname,mname,lname',
                'approvedSetting:id,retention_request_id,status',
            ])
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionRequest $request) => $this->payload($request));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $rows = EmployeeModel::query()
            ->when(filled($validated['search'] ?? null), function ($query) use ($validated) {
                $search = trim((string) $validated['search']);
                $query->where(function ($query) use ($search) {
                    $query->where('ecode', 'like', '%' . $search . '%')
                        ->orWhere('fname', 'like', '%' . $search . '%')
                        ->orWhere('mname', 'like', '%' . $search . '%')
                        ->orWhere('lname', 'like', '%' . $search . '%');
                });
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(100)
            ->get(['id', 'ecode', 'fname', 'mname', 'lname'])
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'code' => $employee->ecode,
                'name' => $employee->full_name,
            ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'deduction_method' => ['required', Rule::in([EmployeeRetentionRequest::TYPE_FIXED_AMOUNT, EmployeeRetentionRequest::TYPE_PERCENTAGE])],
            'deduction_amount' => ['nullable', 'required_if:deduction_method,fixed_amount', 'numeric', 'gt:0'],
            'deduction_percentage' => ['nullable', 'required_if:deduction_method,percentage', 'numeric', 'gt:0', 'max:100'],
            'retention_type' => ['required', Rule::in([EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY])],
            'payroll_coverage_type' => ['nullable', 'in:cutoff,weekly'],
            'deduction_frequency' => ['required', 'in:semi_monthly,monthly_first_cutoff,monthly_month_end,weekly'],
            'weekly_periods' => ['nullable', 'array', 'min:1'],
            'weekly_periods.*' => ['integer', 'between:1,4'],
            'regular_periods' => ['nullable', 'array'],
            'regular_periods.*' => ['integer', 'in:1,2'],
            'end_month' => ['required', 'integer', 'between:1,12'],
            'end_year' => ['required', 'integer', 'between:2000,2100'],
            'end_pay_period' => ['required', 'integer', 'between:1,4'],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'purpose' => ['nullable', 'string', 'max:2000'],
            ...$this->manualStartRules(),
        ]);

        $coverageType = $validated['payroll_coverage_type'] ?? ($validated['deduction_frequency'] === 'weekly' ? 'weekly' : 'cutoff');

        [$manager, $source] = $this->resolveDepartmentApprover($employee, $validated);

        $retentionRequest = $this->requestService->createRequest(
            employee: $employee,
            data: [
                'deduction_amount' => $validated['deduction_amount'] ?? null,
                'deduction_percentage' => $validated['deduction_percentage'] ?? null,
                'deduction_type' => $validated['deduction_method'],
                'deduction_method' => $validated['deduction_method'],
                'mode_of_payment' => EmployeeRetentionRequest::MODE_PAYROLL_DEDUCTION,
                'purpose' => filled($validated['purpose'] ?? null) ? $validated['purpose'] : 'Employee retention savings request',
                'request_origin' => EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED,
                'retention_type' => $validated['retention_type'],
                'deduction_frequency' => $validated['deduction_frequency'],
                'weekly_periods' => $validated['weekly_periods'] ?? null,
                'regular_periods' => $validated['regular_periods'] ?? null,
                'payroll_coverage_type' => $validated['payroll_coverage_type'] ?? ($validated['deduction_frequency'] === 'weekly' ? 'weekly' : 'cutoff'),
                'end_month' => $validated['end_month'],
                'end_year' => $validated['end_year'],
                'end_pay_period' => $validated['end_pay_period'],
                'auto_start_period' => $validated['auto_start_period'] ?? true,
                'start_month' => $validated['start_month'] ?? null,
                'start_pay_period' => $validated['start_pay_period'] ?? null,
                'operations_manager_employee_id' => (int) $manager->id,
                'department_approver_employee_id' => (int) $manager->id,
                'department_approver_source' => $source,
                'operations_manager_snapshot' => $manager->full_name,
                'noted_by_snapshot' => self::FIXED_NOTED_BY,
            ],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention request filed successfully.',
            'data' => $this->payload($retentionRequest->loadMissing('operationsManager')),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deduction_method' => ['required', Rule::in([EmployeeRetentionRequest::TYPE_FIXED_AMOUNT, EmployeeRetentionRequest::TYPE_PERCENTAGE])],
            'deduction_amount' => ['nullable', 'required_if:deduction_method,fixed_amount', 'numeric', 'gt:0'],
            'deduction_percentage' => ['nullable', 'required_if:deduction_method,percentage', 'numeric', 'gt:0', 'max:100'],
            'payroll_coverage_type' => ['nullable', 'in:cutoff,weekly'],
            'deduction_frequency' => ['required', 'in:semi_monthly,monthly_first_cutoff,monthly_month_end,weekly'],
            'weekly_periods' => ['nullable', 'array', 'min:1'],
            'weekly_periods.*' => ['integer', 'between:1,4'],
            'regular_periods' => ['nullable', 'array'],
            'regular_periods.*' => ['integer', 'in:1,2'],
            'end_month' => ['required', 'integer', 'between:1,12'],
            'end_year' => ['required', 'integer', 'between:2000,2100'],
            'end_pay_period' => ['required', 'integer', 'between:1,4'],
            ...$this->manualStartRules(),
        ]);
        $employee = $this->currentEmployee();
        $coverageType = $validated['payroll_coverage_type'] ?? ($validated['deduction_frequency'] === 'weekly' ? 'weekly' : 'cutoff');
        if (($coverageType === 'weekly') !== ($validated['deduction_frequency'] === 'weekly')) {
            throw ValidationException::withMessages(['payroll_coverage_type' => 'Weekly Retention requires the Weekly coverage and frequency selections together.']);
        }
        if ($coverageType === 'weekly' && ! empty($validated['regular_periods'])) {
            throw ValidationException::withMessages(['regular_periods' => 'Weekly Retention cannot be combined with regular Cut-off selections.']);
        }
        $weeklyPeriods = $this->normalizeWeeklyPeriods($validated['weekly_periods'] ?? null, $coverageType === 'weekly');
        if ($coverageType === 'weekly') {
            $endWeek = (int) $validated['end_pay_period'];
            if (!in_array($endWeek, $weeklyPeriods, true)) {
                $endWeek = max($weeklyPeriods);
            }
            $start = $this->usesManualStart($validated)
                ? $this->manualStartPeriodResolver->resolve('weekly', $validated['start_month'] ?? null, $validated['start_pay_period'] ?? null)
                : $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee((int) $employee->id, null, null, $weeklyPeriods);
            if ($this->usesManualStart($validated)) {
                $this->manualStartPeriodResolver->assertSelected('weekly', $start, array_map(static fn (int $period): int => $period + 3, $weeklyPeriods));
            }
            $end = new WeeklyPayrollPeriod((int) $validated['end_year'], (int) $validated['end_month'], $endWeek);
            $rows = $this->scheduleCalculator->scheduleWeekly(
                $start, $end,
                $validated['deduction_method'] === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $validated['deduction_amount'] : null,
                $weeklyPeriods
            );
        } else {
            $start = $this->usesManualStart($validated)
                ? $this->manualStartPeriodResolver->resolve('cutoff', $validated['start_month'] ?? null, $validated['start_pay_period'] ?? null)
                : $this->cutoffSchedule->resolveNextAvailableForEmployee((int) $employee->id, $validated['deduction_frequency']);
            if ($this->usesManualStart($validated)) {
                $selection = match ($validated['deduction_frequency']) {
                    'monthly_first_cutoff' => [1],
                    'monthly_month_end' => [2],
                    default => ! empty($validated['regular_periods']) ? array_map('intval', $validated['regular_periods']) : [1, 2],
                };
                $this->manualStartPeriodResolver->assertSelected('cutoff', $start, $selection);
            }
            $end = new PayrollCutoff((int) $validated['end_year'], (int) $validated['end_month'], (int) $validated['end_pay_period']);
            $rows = $this->scheduleCalculator->schedule(
                $start, $end, $validated['deduction_frequency'],
                $validated['deduction_method'] === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $validated['deduction_amount'] : null
            );
        }
        $data = [
            'start' => $start->toArray(), 'end' => $end->toArray(), 'schedule' => $rows,
            'schedule_count' => count($rows),
            'calculated_total' => $validated['deduction_method'] === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT
                ? round(array_sum(array_map(static fn (array $row): float => (float) ($row['amount'] ?? 0), $rows)), 2) : null,
        ];
        if ($validated['deduction_method'] === EmployeeRetentionRequest::TYPE_PERCENTAGE) {
            $data['percentage_preview'] = $this->percentagePreview->preview((int) $employee->id, (float) $validated['deduction_percentage'], count($rows));
        }

        return response()->json(['status' => true, 'data' => $data]);
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve($employee, 'retention', now()->toDateString());
        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.']);
        }
        return [$resolution->approver, $resolution->approverType];
    }

    private function usesManualStart(array $data): bool
    {
        return array_key_exists('auto_start_period', $data)
            && filter_var($data['auto_start_period'], FILTER_VALIDATE_BOOLEAN) === false;
    }

    private function manualStartRules(): array
    {
        return [
            'auto_start_period' => ['sometimes', 'boolean'],
            'start_month' => ['nullable', 'date_format:Y-m', 'required_if:auto_start_period,0'],
            'start_pay_period' => ['nullable', 'integer', 'between:1,4', 'required_if:auto_start_period,0'],
        ];
    }

    /** @return list<int> */
    private function normalizeWeeklyPeriods(?array $periods, bool $required): array
    {
        $normalized = array_values(array_unique(array_map('intval', $periods ?? [])));
        sort($normalized);
        $normalized = array_values(array_filter($normalized, fn (int $period): bool => $period >= 1 && $period <= 4));
        if ($required && $normalized === []) {
            throw ValidationException::withMessages(['weekly_periods' => 'Select at least one weekly deduction period.']);
        }

        return $normalized;
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $request = $this->ownRequest($employee, $id);

        return response()->json(['status' => true, 'data' => $this->payload($request, true)]);
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();
        $request = $this->ownRequest($employee, $id);

        return view(
            'pages.employee_page.filling.retention.retention_request_employee_print',
            $this->printService->buildPayload($request)
        );
    }

    private function ownRequest(EmployeeModel $employee, int $id): EmployeeRetentionRequest
    {
        return EmployeeRetentionRequest::query()
            ->with(['operationsManager', 'approvedSetting'])
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function payload(EmployeeRetentionRequest $request, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'deduction_amount' => (float) $request->deduction_amount,
            'deduction_percentage' => $request->deduction_percentage,
            'deduction_method' => $request->deduction_method,
            'deduction_display' => $request->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE
                ? rtrim(rtrim(number_format((float) $request->deduction_percentage, 4, '.', ''), '0'), '.').'%'
                : number_format((float) $request->deduction_amount, 2, '.', ''),
            'retention_type' => $request->retention_type,
            'deduction_start_date' => optional($request->deduction_start_date)->format('Y-m-d'),
            'start' => ['year' => $request->start_year, 'month' => $request->start_month, 'cutoff' => $request->start_pay_period],
            'start_label' => $this->periodLabel($request, true),
            'deduction_frequency' => $request->deduction_frequency,
            'payroll_coverage_type' => $request->payroll_coverage_type ?: 'cutoff',
            'deduction_frequency_label' => app(\App\Services\RetentionScheduleCalculator::class)->label($request->deduction_frequency),
            'deduction_end_date' => optional($request->deduction_end_date)->format('Y-m-d'),
            'end' => ['year' => $request->end_year, 'month' => $request->end_month, 'cutoff' => $request->end_pay_period],
            'end_label' => $this->periodLabel($request, false),
            'schedule_count' => (int) $request->scheduled_installment_count,
            'total_amount' => $request->total_amount,
            'operations_manager' => $request->operations_manager_snapshot ?: $request->operationsManager?->full_name,
            'department_approver' => $request->operations_manager_snapshot ?: $request->operationsManager?->full_name,
            'status' => $this->effectiveStatus($request),
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
        ];

        if ($withDetails) {
            $payload['purpose'] = $request->purpose;
            $payload['payroll_setting_status'] = $request->approvedSetting?->status;
            $payload['operations_manager_status'] = $request->operations_manager_status;
            $payload['rejection_reason'] = $request->operations_manager_rejection_reason;
        }

        return $payload;
    }

    private function effectiveStatus(EmployeeRetentionRequest $request): string
    {
        if ($request->approvedSetting && $request->approvedSetting->isExplicitlyEnded()) {
            return EmployeeRetentionSetting::STATUS_ENDED;
        }

        if ($request->status === EmployeeRetentionRequest::STATUS_APPROVED
            && $request->approvedSetting?->status === EmployeeRetentionSetting::STATUS_STOPPED) {
            return EmployeeRetentionSetting::STATUS_STOPPED;
        }

        return (string) $request->status;
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id) && ($employee = EmployeeModel::query()->find($user->employee_id))) {
            return $employee;
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null]) as $accountName) {
            if ($employee = EmployeeModel::query()->where('accname', $accountName)->first()) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }

    private function periodLabel(EmployeeRetentionRequest $request, bool $start): string
    {
        $year = (int) ($start ? $request->start_year : $request->end_year);
        $month = (int) ($start ? $request->start_month : $request->end_month);
        $period = (int) ($start ? $request->start_pay_period : $request->end_pay_period);

        if (($request->payroll_coverage_type ?: 'cutoff') === 'weekly') {
            return (new WeeklyPayrollPeriod($year, $month, max(1, $period - 3)))->label();
        }

        if (($request->payroll_coverage_type ?: 'cutoff') === 'whole_month') {
            return (new WholeMonthPayrollPeriod($year, $month))->label();
        }

        return (new PayrollCutoff($year, $month, $period))->label();
    }
}
