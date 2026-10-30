<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\OperationsManagerRetentionWithdrawalApprovalService;
use App\Services\RetentionScheduleCalculator;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OperationsManagerRetentionWithdrawalApprovalController extends Controller
{
    public function __construct(
        private readonly OperationsManagerRetentionWithdrawalApprovalService $approvalService,
        private readonly RetentionScheduleCalculator $scheduleCalculator,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:operations manager retention withdrawal approvals view')->only(['index', 'list', 'show']);
        $this->middleware('permission:operations manager retention withdrawal approvals approve')->only(['approve']);
        $this->middleware('permission:operations manager retention withdrawal approvals reject')->only(['reject']);
    }

    public function index(): View
    {
        return view('pages.employee_page.approval.retention_withdrawals.index');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate(['status' => ['nullable', 'string', 'max:30']]);
        $rows = $this->visibleRequestsQuery($this->currentEmployee())
            ->with(['employee.department', 'departmentApprover'])
            ->when(filled($validated['status'] ?? null) && $validated['status'] !== 'all', fn ($query) => $query->where('operations_manager_status', $validated['status']))
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionWithdrawalRequest $withdrawal) => $this->payload($withdrawal));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->payload($this->assignedRequest($id), true)]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $approved = $this->approvalService->approve(
            withdrawal: $this->assignedRequest($id),
            operationsManager: $this->currentEmployee(),
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Retention withdrawal forwarded to HR/Payroll.', 'data' => $this->payload($approved)]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:2000']]);
        $rejected = $this->approvalService->reject(
            withdrawal: $this->assignedRequest($id),
            operationsManager: $this->currentEmployee(),
            reason: $validated['rejection_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json(['status' => true, 'message' => 'Retention withdrawal request disapproved.', 'data' => $this->payload($rejected)]);
    }

    private function assignedRequest(int $id): EmployeeRetentionWithdrawalRequest
    {
        return $this->visibleRequestsQuery($this->currentEmployee())
            ->with([
                'employee.department',
                'departmentApprover',
                'retentionSetting.retentionRequest.periodSelections',
                'retentionSetting.periodSelections',
                'retentionSetting.schedules',
            ])
            ->whereKey($id)
            ->firstOrFail();
    }

    private function visibleRequestsQuery(EmployeeModel $approver)
    {
        return EmployeeRetentionWithdrawalRequest::query()->where(function ($scope) use ($approver): void {
            $this->departmentApproverResolver->constrainForApprover(
                $scope,
                $approver,
                'department_approver_employee_id',
                'retention_withdrawal'
            )->orWhere('operations_manager_employee_id', (int) $approver->id);
        });
    }

    private function payload(EmployeeRetentionWithdrawalRequest $withdrawal, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $withdrawal->id,
            'employee_name' => $withdrawal->employee?->full_name ?? '',
            'department' => $withdrawal->employee?->department?->name ?? '',
            'department_approver_name' => $withdrawal->departmentApprover?->full_name ?? '',
            'requested_amount' => (float) $withdrawal->requested_amount,
            'current_balance_at_request' => (float) $withdrawal->current_balance_at_request,
            'selected_retention_balance' => (float) $withdrawal->current_balance_at_request,
            'balance_after_approval' => max(0, round(
                (float) $withdrawal->current_balance_at_request - (float) $withdrawal->requested_amount,
                2
            )),
            'withdrawal_type' => $withdrawal->withdrawal_type,
            'created_at' => optional($withdrawal->created_at)->format('Y-m-d H:i:s'),
            'operations_manager_status' => $withdrawal->operations_manager_status,
            'can_approve' => $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_PENDING
                && $withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING,
            'can_reject' => $withdrawal->status === EmployeeRetentionWithdrawalRequest::STATUS_PENDING
                && $withdrawal->operations_manager_status === EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING,
        ];

        if ($withDetails) {
            $payload['retention'] = $this->retentionDetails($withdrawal);
            $payload['request_reason'] = $withdrawal->request_reason;
            $payload['deduction_start_date'] = optional($withdrawal->snapshot_deduction_start_date)->format('Y-m-d');
            $payload['deduction_end_date'] = optional($withdrawal->snapshot_deduction_end_date)->format('Y-m-d');
            $payload['deduction_start_label'] = $this->cutoffLabel($withdrawal->snapshot_start_year, $withdrawal->snapshot_start_month, $withdrawal->snapshot_start_pay_period);
            $payload['deduction_end_label'] = $this->cutoffLabel($withdrawal->snapshot_end_year, $withdrawal->snapshot_end_month, $withdrawal->snapshot_end_pay_period);
            $payload['effective_retention_end_date'] = optional($withdrawal->effective_retention_end_date)->format('Y-m-d');
        }

        return $payload;
    }

    private function retentionDetails(EmployeeRetentionWithdrawalRequest $withdrawal): array
    {
        $setting = $withdrawal->retentionSetting;
        $request = $setting?->retentionRequest;
        $coverageType = (string) ($request?->payroll_coverage_type
            ?: ($setting?->payroll_coverage_type
                ?: ($setting?->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff')));
        $periodSelections = $setting?->periodSelections?->isNotEmpty()
            ? $setting->periodSelections
            : ($request?->periodSelections ?? collect());
        $selectedPeriods = $this->scheduleCalculator->selectedPeriodLabels(
            $periodSelections,
            $coverageType,
            $setting?->deduction_frequency
        );
        $schedules = $setting?->schedules?->sortBy('installment_sequence')->values() ?? collect();
        $firstSchedule = $schedules->first();
        $lastSchedule = $schedules->last();
        $deductionStart = $firstSchedule
            ? $this->schedulePeriodLabel($firstSchedule, $coverageType)
            : $this->cutoffLabel($withdrawal->snapshot_start_year, $withdrawal->snapshot_start_month, $withdrawal->snapshot_start_pay_period);
        $deductionEnd = $lastSchedule
            ? $this->schedulePeriodLabel($lastSchedule, $coverageType)
            : $this->cutoffLabel($withdrawal->snapshot_end_year, $withdrawal->snapshot_end_month, $withdrawal->snapshot_end_pay_period);
        $deductionMethod = $setting?->deduction_method ?: $setting?->deduction_type;

        return [
            'reference' => $request?->reference_no ?? ($setting ? 'Retention #' . $setting->id : 'Legacy retention record'),
            'deduction' => $deductionMethod === EmployeeRetentionRequest::TYPE_PERCENTAGE
                ? number_format((float) $setting?->deduction_percentage, 2) . '% of Gross Income'
                : ($setting ? 'PHP ' . number_format((float) $setting->deduction_amount, 2) : '-'),
            'coverage' => $this->scheduleCalculator->coverageLabel($coverageType),
            'periods' => $coverageType === 'whole_month'
                ? '15th & 30th of the Month'
                : implode(', ', $selectedPeriods),
            'deduction_start' => $deductionStart ?: '-',
            'deduction_end' => $deductionEnd ?: '-',
            'effective_end' => $this->effectiveEndLabel($withdrawal->effective_retention_end_date, $coverageType),
        ];
    }

    private function schedulePeriodLabel(object $schedule, string $fallbackCoverage): string
    {
        $coverageType = (string) ($schedule->payroll_coverage_type ?: $fallbackCoverage);

        return $this->scheduleCalculator->periodLabel(
            (int) $schedule->payroll_year,
            (int) $schedule->payroll_month,
            (int) $schedule->payroll_period,
            $coverageType
        );
    }

    private function effectiveEndLabel(mixed $value, string $coverageType): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            $date = \Carbon\Carbon::parse((string) $value);
            $monthYear = $date->format('F Y');

            if ($coverageType === 'weekly') {
                $day = (int) $date->day;
                $week = $day === $date->daysInMonth && $day >= 28 ? 5 : min(4, (int) ceil($day / 7));
                $ordinal = match ($week) {
                    1 => '1st',
                    2 => '2nd',
                    3 => '3rd',
                    default => '4th',
                };

                return $monthYear . ' — ' . $ordinal . ' Week';
            }

            if ($coverageType === 'whole_month') {
                return $monthYear . ' — 15th & 30th of the Month';
            }

            return $monthYear . ' — ' . ((int) $date->day <= 15 ? '15th' : '30th') . ' Cut-off';
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function cutoffLabel(mixed $year, mixed $month, mixed $period): string
    {
        return $year && $month && in_array((int) $period, [1, 2], true)
            ? (new \App\ValueObjects\PayrollCutoff((int) $year, (int) $month, (int) $period))->label()
            : '';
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
}
