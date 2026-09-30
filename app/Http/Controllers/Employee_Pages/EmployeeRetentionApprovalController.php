<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Services\RetentionApprovalService;
use App\Services\RetentionPrintService;
use App\Services\RetentionScheduleCalculator;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeRetentionApprovalController extends Controller
{
    private const APPROVAL_STATEMENT = 'I confirm that I reviewed this Authorization to Deduct request and voluntarily authorize the company to deduct the specified retention amount from my salary according to the approved schedule.';

    public function __construct(
        private readonly RetentionApprovalService $approvalService,
        private readonly RetentionScheduleCalculator $scheduleCalculator,
        private readonly RetentionPrintService $printService
    ) {
    }

    public function index(): View
    {
        return view('pages.employee_page.retention.approvals');
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        $query = EmployeeRetentionRequest::query()
            ->with(['requestedBy:id,fullname,username', 'periodSelections', 'approvedSetting.periodSelections'])
            ->employeeOwnedBy((int) $employee->id)
            ->where(fn ($query) => $query->where('status', '!=', EmployeeRetentionRequest::STATUS_PENDING)->orWhere('operations_manager_status', 'approved'))
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->orderByDesc('id');

        $rows = $query->get()->map(fn (EmployeeRetentionRequest $request) => $this->payload($request));

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $request = EmployeeRetentionRequest::query()
            ->with(['requestedBy', 'employeeApprovalUser', 'cancelledBy', 'periodSelections', 'approvedSetting.periodSelections', 'approvedSetting', 'histories.actorUser'])
            ->employeeOwnedBy((int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        return response()->json([
            'status' => true,
            'data' => $this->payload($request, true),
        ]);
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();
        $request = EmployeeRetentionRequest::query()
            ->with(['employee.department', 'employee.position', 'departmentApprover', 'operationsManager', 'periodSelections', 'approvedSetting.periodSelections'])
            ->employeeOwnedBy((int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        return view('pages.report.retention_atd_print', $this->printService->buildPrintablePayload($request));
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'purpose' => ['required', 'string', 'max:2000'],
            'approval_confirmed' => ['accepted'],
        ]);

        $retentionRequest = EmployeeRetentionRequest::query()
            ->employeeActionable((int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        $approved = $this->approvalService->approveRequest(
            request: $retentionRequest,
            employee: $employee,
            purpose: $validated['purpose'],
            approvalStatement: self::APPROVAL_STATEMENT,
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention authorization approved successfully.',
            'data' => [
                'id' => (int) $approved->id,
                'status' => $approved->status,
            ],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $retentionRequest = EmployeeRetentionRequest::query()
            ->employeeActionable((int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        $rejected = $this->approvalService->rejectRequest(
            request: $retentionRequest,
            employee: $employee,
            reason: $validated['rejection_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention authorization disapproved successfully.',
            'data' => [
                'id' => (int) $rejected->id,
                'status' => $rejected->status,
            ],
        ]);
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
                ? rtrim(rtrim(number_format((float) $request->deduction_percentage, 4, '.', ''), '0'), '.').' %'
                : number_format((float) $request->deduction_amount, 2, '.', ''),
            'category_label' => match ($request->retention_type) {
                EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY => 'Mandatory Retention',
                EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY => 'Discretionary Retention',
                default => 'Retention',
            },
            'number_of_installments' => $request->scheduled_installment_count,
            'frequency_label' => $this->scheduleCalculator->label($request->deduction_frequency),
            'total_amount' => $request->total_amount !== null ? (float) $request->total_amount : null,
            'status' => $request->status,
            'operations_manager_status' => $request->operations_manager_status,
            'employee_acknowledgment_status' => $request->employee_acknowledgment_status,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'requested_by' => $this->userName($request->requestedBy),
            'request_origin' => $request->request_origin,
            'request_source' => $request->request_origin === EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED
                ? 'Employee Filed'
                : ($request->request_origin === EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED ? 'Admin Created' : 'Unspecified'),
            'can_approve' => $request->isEmployeeAcknowledgmentActionable(),
            'can_reject' => $request->isEmployeeAcknowledgmentActionable(),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['deduction_type'] = $request->deduction_type;
        $payload['deduction_frequency'] = $request->deduction_frequency;
        $payload['deduction_start_date'] = optional($request->deduction_start_date)->format('Y-m-d');
        $payload['mode_of_payment'] = $request->mode_of_payment;
        $payload['payment_schedule'] = $request->payment_schedule;
        $payload['start_month'] = $request->start_month;
        $payload['start_year'] = $request->start_year;
        $payload['start_pay_period'] = $request->start_pay_period;
        $payload['end_month'] = $request->end_month;
        $payload['end_year'] = $request->end_year;
        $payload['end_pay_period'] = $request->end_pay_period;
        $coverageType = $request->payroll_coverage_type ?: ($request->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff');
        $selections = $request->approvedSetting?->periodSelections?->isNotEmpty()
            ? $request->approvedSetting->periodSelections
            : ($request->relationLoaded('periodSelections') ? $request->periodSelections : collect());
        $selectedLabels = $this->scheduleCalculator->selectedPeriodLabels($selections, $coverageType, $request->deduction_frequency);
        $selectedDisplay = $coverageType === 'weekly'
            ? implode(', ', $selectedLabels)
            : ($coverageType === 'whole_month'
                ? '15th & 30th of the Month'
                : (count($selectedLabels) > 1 ? '15th & 30th of the Month' : ($selectedLabels[0] ?? '')));
        $payload['coverage_type'] = $coverageType;
        $payload['coverage_label'] = $this->scheduleCalculator->coverageLabel($coverageType);
        $payload['deduction_frequency_label'] = $this->scheduleCalculator->label($request->deduction_frequency);
        $payload['selected_period_labels'] = $selectedLabels;
        $payload['deduction_weeks'] = $coverageType === 'weekly' ? $selectedDisplay : '';
        $payload['deduction_period_label'] = $coverageType === 'weekly' ? '' : $selectedDisplay;
        $payload['deduction_start_label'] = $this->cutoffLabel($request->start_year, $request->start_month, $request->start_pay_period, $coverageType);
        $payload['deduction_end_label'] = $this->cutoffLabel($request->end_year, $request->end_month, $request->end_pay_period, $coverageType);
        $payload['purpose'] = $request->purpose;
        $payload['approval_statement'] = self::APPROVAL_STATEMENT;

        $payload['snapshots'] = [
            'employee_name' => $request->employee_name_snapshot,
            'employee_code' => $request->employee_code_snapshot,
            'department' => $request->department_snapshot,
            'position' => EmployeeModel::displayPositionValue($request->position_snapshot),
            'date_hired' => $this->dateText($request->date_hired_snapshot),
            'company_name' => $request->company_name_snapshot,
            'company_address' => $request->company_address_snapshot,
            'noted_by' => $request->noted_by_snapshot,
            'operations_manager' => $request->operations_manager_snapshot,
        ];

        $payload['approval'] = [
            'approved_at' => optional($request->employee_approved_at)->format('Y-m-d H:i:s'),
            'approved_by' => $this->userName($request->employeeApprovalUser),
            'approval_ip' => $request->employee_approval_ip,
            'approval_statement' => $request->employee_approval_statement,
            'rejected_at' => optional($request->employee_rejected_at)->format('Y-m-d H:i:s'),
            'rejection_reason' => $request->employee_rejection_reason,
            'cancelled_at' => optional($request->cancelled_at)->format('Y-m-d H:i:s'),
            'cancelled_by' => $this->userName($request->cancelledBy),
            'cancelled_reason' => $request->cancelled_reason,
            'completed_at' => optional($request->completed_at)->format('Y-m-d H:i:s'),
        ];

        $payload['setting'] = $request->approvedSetting ? [
            'id' => (int) $request->approvedSetting->id,
            'status' => $request->approvedSetting->status,
            'deduction_amount' => (float) $request->approvedSetting->deduction_amount,
            'started_at' => optional($request->approvedSetting->started_at)->format('Y-m-d H:i:s'),
        ] : null;

        $payload['histories'] = $request->histories
            ->map(fn (EmployeeRetentionRequestHistory $history) => [
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $this->userName($history->actorUser),
            ])
            ->values();

        return $payload;
    }

    private function cutoffLabel(mixed $year, mixed $month, mixed $period, string $coverageType = 'cutoff'): string
    {
        if (!$year || !$month || !$period) {
            return '';
        }

        if ($coverageType === 'whole_month') {
            return (new \App\ValueObjects\WholeMonthPayrollPeriod((int) $year, (int) $month))->label();
        }

        return $coverageType === 'weekly'
            ? (new \App\ValueObjects\WeeklyPayrollPeriod((int) $year, (int) $month, max(1, (int) $period - 3)))->label()
            : (in_array((int) $period, [1, 2], true)
                ? (new \App\ValueObjects\PayrollCutoff((int) $year, (int) $month, (int) $period))->label()
                : '');
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user && !empty($user->employee_id), 401);

        return EmployeeModel::query()
            ->whereKey((int) $user->employee_id)
            ->firstOrFail();
    }

    private function userName($user): string
    {
        return trim((string) ($user?->fullname ?? $user?->username ?? ''));
    }

    private function dateText($value): string
    {
        if (!$value) {
            return '';
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
