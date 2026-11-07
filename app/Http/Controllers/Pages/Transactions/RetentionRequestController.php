<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionSetting;
use App\Models\RetentionPercentagePolicy;
use App\Services\RetentionPercentagePolicyService;
use App\Services\RetentionRequestService;
use App\Services\RetentionStopService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\PayrollDeductionScheduleService;
use App\Services\RetentionPercentagePreviewService;
use App\Services\RetentionScheduleCalculator;
use App\Services\EmployeeRetentionFilingPrintService;
use App\Services\ManualPayrollStartPeriodResolver;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\Support\OrganizationFilterOptions;
use App\Models\EmployeeRetentionStopRequest;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class RetentionRequestController extends Controller
{
    public function __construct(
        private readonly RetentionRequestService $retentionRequestService
        ,private readonly RetentionStopService $stopService
        ,private readonly DepartmentApproverResolver $departmentApproverResolver
        ,private readonly PayrollDeductionScheduleService $cutoffSchedule
        ,private readonly RetentionScheduleCalculator $scheduleCalculator
        ,private readonly RetentionPercentagePreviewService $percentagePreview
        ,private readonly RetentionPercentagePolicyService $percentagePolicies
        ,private readonly EmployeeRetentionFilingPrintService $printService
        ,private readonly ManualPayrollStartPeriodResolver $manualStartPeriodResolver
    ) {
        $this->middleware('permission:transaction retention requests view')->only([
            'index',
            'list',
            'show',
        ]);

        $this->middleware('permission:transaction retention requests create')->only([
            'store',
            'employees',
        ]);

        $this->middleware('permission:transaction retention requests cancel')->only([
            'cancel',
        ]);
        $this->middleware('permission:transaction retention direct stop')->only([
            'directStop',
        ]);
        $this->middleware('permission:transaction retention stop requests view')->only(['stopList']);
        $this->middleware('permission:transaction retention stop requests approve')->only(['stopApprove']);
        $this->middleware('permission:transaction retention stop requests reject')->only(['stopReject']);
    }

    public function index(): View
    {
        $canManageMinimum = Auth::user()?->can('transaction retention percentage policies manage') ?? false;

        return view('pages.transaction.retention_requests', [
            ...OrganizationFilterOptions::viewData(),
            'retentionMinimumFallback' => $canManageMinimum ? $this->percentagePolicies->fallback() : null,
            'retentionMinimumBranches' => $canManageMinimum
                ? ComBranch::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'retentionMinimumDepartments' => $canManageMinimum
                ? DepartmentModel::query()->orderBy('name')->get(['id', 'combranch', 'name'])
                : collect(),
            'retentionMinimumOverrides' => $canManageMinimum
                ? RetentionPercentagePolicy::query()
                    ->where('scope_type', RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT)
                    ->orderBy('branch_id')
                    ->orderBy('department_id')
                    ->get()
                : collect(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'employee' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            ...OrganizationFilterOptions::rules(),
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));

        $query = OrganizationFilterOptions::applyToEmployeeRelation(EmployeeRetentionRequest::query()
            ->with([
                'employee:id,ecode,fname,mname,lname',
                'requestedBy:id,fullname,username',
                'employeeApprovalUser:id,fullname,username',
                'operationsManager:id,fname,mname,lname',
                'operationsManagerActionUser:id,fullname,username',
                'approvedSetting:id,retention_request_id,status,deduction_amount,deduction_percentage,deduction_method,deduction_frequency,payroll_coverage_type,started_at,ended_at,stop_request_id',
                'approvedSetting.stopRequest',
            ])
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                if ($validated['status'] === EmployeeRetentionSetting::STATUS_STOPPED) {
                    $query->where('status', EmployeeRetentionRequest::STATUS_APPROVED)
                        ->whereHas('approvedSetting', fn ($settingQuery) => $settingQuery->where('status', EmployeeRetentionSetting::STATUS_STOPPED));
                    return;
                }

                $query->where('status', $validated['status']);
            })
            ->when(!empty($validated['date_from']), function ($query) use ($validated) {
                $query->whereDate('created_at', '>=', $validated['date_from']);
            })
            ->when(!empty($validated['date_to']), function ($query) use ($validated) {
                $query->whereDate('created_at', '<=', $validated['date_to']);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($requestQuery) use ($keyword) {
                    $requestQuery->where('reference_no', 'like', "%{$keyword}%")
                        ->orWhere('employee_name_snapshot', 'like', "%{$keyword}%")
                        ->orWhere('employee_code_snapshot', 'like', "%{$keyword}%")
                        ->orWhereHas('employee', function ($employeeQuery) use ($keyword) {
                            $employeeQuery->where('ecode', 'like', "%{$keyword}%")
                                ->orWhere('fname', 'like', "%{$keyword}%")
                                ->orWhere('mname', 'like', "%{$keyword}%")
                                ->orWhere('lname', 'like', "%{$keyword}%");
                        });
                });
            })
            ->orderByDesc('id'), $validated);

        $rows = $query->get()->map(fn (EmployeeRetentionRequest $retentionRequest) => $this->payload($retentionRequest));

        return response()->json([
            'status' => true,
            'summary' => [
                'pending' => EmployeeRetentionRequest::where('status', EmployeeRetentionRequest::STATUS_PENDING)->count(),
                'approved' => EmployeeRetentionRequest::where('status', EmployeeRetentionRequest::STATUS_APPROVED)->count(),
                'rejected' => EmployeeRetentionRequest::where('status', EmployeeRetentionRequest::STATUS_REJECTED)->count(),
                'cancelled' => EmployeeRetentionRequest::where('status', EmployeeRetentionRequest::STATUS_CANCELLED)->count(),
                'completed' => EmployeeRetentionRequest::where('status', EmployeeRetentionRequest::STATUS_COMPLETED)->count(),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $retentionRequest = EmployeeRetentionRequest::query()
            ->with([
                'employee.department',
                'employee.position',
                'requestedBy',
                'employeeApprovalUser',
                'operationsManager',
                'operationsManagerActionUser',
                'cancelledBy',
                'approvedSetting.stopRequest',
                'approvedSetting',
                'histories.actorUser',
            ])
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $this->payload($retentionRequest, true),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'deduction_method' => ['required', 'in:fixed_amount,percentage'],
            'deduction_amount' => ['nullable', 'required_if:deduction_method,fixed_amount', 'numeric', 'min:0.01'],
            'deduction_percentage' => ['nullable', 'required_if:deduction_method,percentage', 'numeric', 'gt:0', 'max:100'],
            'mode_of_payment' => ['nullable', 'in:payroll_deduction'],
            'payment_schedule' => ['nullable', 'string', 'max:255'],
            'payroll_coverage_type' => ['nullable', 'in:cutoff,weekly'],
            'deduction_frequency' => ['required', 'in:semi_monthly,monthly_first_cutoff,monthly_month_end,weekly'],
            'weekly_periods' => ['nullable', 'array', 'min:1'],
            'weekly_periods.*' => ['integer', 'between:1,4'],
            'regular_periods' => ['nullable', 'array'],
            'regular_periods.*' => ['integer', 'in:1,2'],
            'end_month' => ['required', 'integer', 'between:1,12'],
            'end_year' => ['required', 'integer', 'between:2000,2100'],
            'end_pay_period' => ['required', 'integer', 'between:1,4'],
            'purpose' => ['required', 'string', 'max:2000'],
            'retention_type' => ['required', Rule::in([
                EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY,
                EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY,
            ])],
            ...$this->manualStartRules(),
        ]);

        $employee = EmployeeModel::query()->findOrFail((int) $validated['employee_id']);
        $validated['payroll_coverage_type'] = $validated['payroll_coverage_type'] ?? ($validated['deduction_frequency'] === 'weekly' ? 'weekly' : 'cutoff');
        $validated['request_origin'] = EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED;
        $validated['deduction_type'] = $validated['deduction_method'];

        if ($validated['retention_type'] === EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY) {
            $retentionRequest = $this->retentionRequestService->createMandatoryRequest(
                employee: $employee, data: $validated, actorUserId: Auth::id(),
                ipAddress: $request->ip(), userAgent: (string) $request->userAgent()
            );

            return response()->json([
                'status' => true,
                'message' => 'Mandatory Retention created and activated successfully.',
                'data' => ['id' => (int) $retentionRequest->id, 'reference_no' => $retentionRequest->reference_no],
            ]);
        }

        $resolution = $this->departmentApproverResolver->resolve($employee, 'retention', now()->toDateString());
        $manager = $resolution->approver;
        $source = $resolution->approverType;
        abort_if(! $manager, 422, 'No eligible configured Department Approver can approve this filing. Please contact an administrator.');
        // Keep the existing queue/status columns as the single approval stage
        // for compatibility; the assigned person is now the resolved
        // The configured assignment snapshot remains the sole Department approval owner.
        $validated['operations_manager_employee_id'] = (int) $manager->id;
        $validated['operations_manager_snapshot'] = $manager->full_name;
        $validated['department_approver_employee_id'] = (int) $manager->id;
        $validated['department_approver_source'] = $source;

        $retentionRequest = $this->retentionRequestService->createRequest(
            employee: $employee,
            data: $validated,
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention authorization request created successfully.',
            'data' => [
                'id' => (int) $retentionRequest->id,
                'reference_no' => $retentionRequest->reference_no,
            ],
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'deduction_method' => ['required', 'in:fixed_amount,percentage'],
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
        $employeeId = (int) $validated['employee_id'];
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
                : $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee($employeeId, null, null, $weeklyPeriods);
            if ($this->usesManualStart($validated)) {
                $this->manualStartPeriodResolver->assertSelected('weekly', $start, array_map(static fn (int $period): int => $period + 3, $weeklyPeriods));
            }
            $end = new WeeklyPayrollPeriod((int) $validated['end_year'], (int) $validated['end_month'], $endWeek);
            $rows = $this->scheduleCalculator->scheduleWeekly($start, $end,
                $validated['deduction_method'] === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $validated['deduction_amount'] : null,
                $weeklyPeriods);
        } else {
            $start = $this->usesManualStart($validated)
                ? $this->manualStartPeriodResolver->resolve('cutoff', $validated['start_month'] ?? null, $validated['start_pay_period'] ?? null)
                : $this->cutoffSchedule->resolveNextAvailableForEmployee($employeeId, $validated['deduction_frequency']);
            if ($this->usesManualStart($validated)) {
                $selection = match ($validated['deduction_frequency']) {
                    'monthly_first_cutoff' => [1],
                    'monthly_month_end' => [2],
                    default => ! empty($validated['regular_periods']) ? array_map('intval', $validated['regular_periods']) : [1, 2],
                };
                $this->manualStartPeriodResolver->assertSelected('cutoff', $start, $selection);
            }
            $end = new PayrollCutoff((int) $validated['end_year'], (int) $validated['end_month'], (int) $validated['end_pay_period']);
            $rows = $this->scheduleCalculator->schedule($start, $end, $validated['deduction_frequency'],
                $validated['deduction_method'] === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $validated['deduction_amount'] : null);
        }
        $data = ['start' => $start->toArray(), 'end' => $end->toArray(), 'schedule' => $rows, 'schedule_count' => count($rows),
            'calculated_total' => $validated['deduction_method'] === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT
                ? round(array_sum(array_map(static fn (array $row): float => (float) ($row['amount'] ?? 0), $rows)), 2) : null];
        if ($validated['deduction_method'] === EmployeeRetentionRequest::TYPE_PERCENTAGE) {
            $data['percentage_preview'] = $this->percentagePreview->preview($employeeId, (float) $validated['deduction_percentage'], count($rows));
        }

        return response()->json(['status' => true, 'data' => $data]);
    }

    public function stopList(Request $request): JsonResponse
    {
        $validated = $request->validate(OrganizationFilterOptions::rules());
        $rows = OrganizationFilterOptions::applyToEmployeeRelation(
            EmployeeRetentionStopRequest::query()->with(['setting.retentionRequest', 'employee'])
                ->where('status', EmployeeRetentionStopRequest::STATUS_PENDING_HR),
            $validated,
        )->latest('id')->get();

        return response()->json(['status'=>true,'data'=>$rows->map(fn($row)=>['id'=>(int)$row->id,'reference_no'=>$row->reference_no,'employee'=>$row->employee?->full_name,'retention_reference'=>$row->setting?->retentionRequest?->reference_no,'authorized_amount'=>(float)($row->setting?->retentionRequest?->total_amount ?? 0),'deduction_amount'=>(float)($row->setting?->deduction_amount ?? 0),'frequency'=>$row->setting?->deduction_frequency,'stop_reason'=>$row->stop_reason,'status'=>$row->status,'requested_at'=>optional($row->created_at)->format('Y-m-d H:i:s')])->values()]);
    }

    public function print(int $id): View
    {
        $retentionRequest = EmployeeRetentionRequest::query()
            ->with(['employee.branchDetail', 'employee.department', 'employee.position', 'operationsManager', 'departmentApprover', 'periodSelections', 'approvedSetting.periodSelections'])
            ->findOrFail($id);

        return view(
            'pages.employee_page.filling.retention.retention_request_employee_print',
            $this->printService->buildPayload($retentionRequest)
        );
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

    public function stopApprove(int $id): JsonResponse
    {
        $row=EmployeeRetentionStopRequest::query()->whereKey($id)->firstOrFail();
        return response()->json(['status'=>true,'message'=>'Retention stopped successfully.','data'=>$this->stopService->hrApprove($row,Auth::id())]);
    }

    public function stopReject(Request $request, int $id): JsonResponse
    {
        $validated=$request->validate(['rejection_reason'=>['required','string','max:2000']]); $row=EmployeeRetentionStopRequest::query()->whereKey($id)->firstOrFail();
        return response()->json(['status'=>true,'message'=>'Stop request disapproved.','data'=>$this->stopService->hrReject($row,$validated['rejection_reason'],Auth::id())]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'cancelled_reason' => ['required', 'string', 'max:2000'],
        ]);

        $retentionRequest = EmployeeRetentionRequest::query()->findOrFail($id);

        $this->retentionRequestService->cancelRequest(
            request: $retentionRequest,
            reason: $validated['cancelled_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention request cancelled successfully.',
        ]);
    }

    public function directStop(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'stop_reason' => ['required', 'string', 'max:2000'],
            'confirmed' => ['accepted'],
        ]);

        $retentionRequest = EmployeeRetentionRequest::query()
            ->with('approvedSetting')
            ->findOrFail($id);
        $stop = $this->stopService->directStopByAdmin(
            retentionRequest: $retentionRequest,
            actorUserId: (int) Auth::id(),
            reason: $validated['stop_reason'],
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention stopped successfully. Future deductions for this authorization are cancelled.',
            'data' => [
                'request_id' => (int) $id,
                'setting_id' => (int) $stop->retention_setting_id,
                'stop_request_id' => (int) $stop->id,
                'status' => EmployeeRetentionSetting::STATUS_STOPPED,
                'origin' => 'admin_direct',
                'effective_at' => optional($stop->effective_at)->format('Y-m-d H:i:s'),
            ],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));

        $rows = EmployeeModel::query()
            ->with(['department:id,name', 'position:id,title'])
            ->select('id', 'ecode', 'fname', 'mname', 'lname', 'dept', 'empos', 'designation', 'entrydate', 'dateperma', 'dateeffect')
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where('ecode', 'like', "%{$keyword}%")
                    ->orWhere('fname', 'like', "%{$keyword}%")
                    ->orWhere('mname', 'like', "%{$keyword}%")
                    ->orWhere('lname', 'like', "%{$keyword}%");
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(100)
            ->get()
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'text' => trim(($employee->ecode ? $employee->ecode . ' - ' : '') . $employee->full_name),
                'employee_code' => $employee->ecode ?? '',
                'employee_name' => $employee->full_name,
                'department' => $employee->department?->name ?? '',
                'position' => $employee->displayPositionTitle(),
                'date_hired' => $this->hiredDate($employee),
            ]);

        return response()->json(['results' => $rows]);
    }

    private function payload(EmployeeRetentionRequest $request, bool $withDetails = false): array
    {
        $employee = $request->employee;

        $payload = [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'employee_id' => (int) $request->employee_id,
            'employee_code' => $request->employee_code_snapshot ?: ($employee?->ecode ?? ''),
            'employee_name' => $request->employee_name_snapshot ?: ($employee?->full_name ?? ''),
            'deduction_amount' => (float) $request->deduction_amount,
            'deduction_percentage' => $request->deduction_percentage,
            'deduction_method' => $request->deduction_method,
            'deduction_display' => $this->deductionDisplay($request),
            'total_amount' => $request->total_amount !== null ? (float) $request->total_amount : null,
            'retention_type' => $request->retention_type,
            'retention_type_label' => $this->retentionTypeLabel($request->retention_type),
            'deduction_type' => $request->deduction_type,
            'mode_of_payment' => $request->mode_of_payment,
            'payment_schedule' => $request->payment_schedule,
            'deduction_frequency' => $request->deduction_frequency,
            'payroll_coverage_type' => $request->payroll_coverage_type ?: 'cutoff',
            'policy_minimum_percentage' => $request->policy_minimum_percentage,
            'policy_source' => $request->policy_source,
            'deduction_start_date' => optional($request->deduction_start_date)->format('Y-m-d'),
            'start_month' => $request->start_month,
            'start_year' => $request->start_year,
            'start_pay_period' => $request->start_pay_period,
            'start_period_mode' => $request->start_period_mode ?: 'automatic',
            'end_month' => $request->end_month,
            'end_year' => $request->end_year,
            'end_pay_period' => $request->end_pay_period,
            'scheduled_installment_count' => (int) $request->scheduled_installment_count,
            'purpose' => $request->purpose,
            'status' => $this->effectiveStatus($request),
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'approval_date' => optional($request->employee_approved_at ?? $request->operations_manager_approved_at)->format('Y-m-d H:i:s'),
            'created_by' => $this->userName($request->requestedBy),
            'request_origin' => $request->request_origin,
            'operations_manager_status' => $request->operations_manager_status,
            'employee_acknowledgment_status' => $request->employee_acknowledgment_status,
            'setting_id' => $request->approvedSetting ? (int) $request->approvedSetting->id : null,
            'setting_status' => $request->approvedSetting?->status,
            'stop_request_status' => $request->approvedSetting?->stopRequest?->status,
            'direct_stop_eligible' => (bool) (
                Auth::user()?->can('transaction retention direct stop')
                && $request->status === EmployeeRetentionRequest::STATUS_APPROVED
                && $request->approvedSetting?->status === EmployeeRetentionSetting::STATUS_ACTIVE
                && $request->approvedSetting?->ended_at === null
                && ! $request->approvedSetting?->isExplicitlyEnded()
                && !in_array($request->approvedSetting?->stopRequest?->status, [
                    EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER,
                    EmployeeRetentionStopRequest::STATUS_PENDING_HR,
                ], true)
            ),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['snapshots'] = [
            'company_name' => $request->company_name_snapshot,
            'company_address' => $request->company_address_snapshot,
            'company_contact' => $request->company_contact_snapshot,
            'company_email' => $request->company_email_snapshot,
            'department' => $request->department_snapshot,
            'position' => EmployeeModel::displayPositionValue($request->position_snapshot),
            'date_hired' => optional($request->date_hired_snapshot)->format('Y-m-d'),
        ];

        $payload['approval'] = [
            'approved_at' => optional($request->employee_approved_at ?? $request->operations_manager_approved_at)->format('Y-m-d H:i:s'),
            'approved_by' => $this->userName($request->employeeApprovalUser ?: $request->operationsManagerActionUser),
            'approval_ip' => $request->employee_approval_ip ?: $request->operations_manager_action_ip,
            'approval_statement' => $request->employee_approval_statement,
            'rejected_at' => optional($request->employee_rejected_at)->format('Y-m-d H:i:s'),
            'rejection_reason' => $request->employee_rejection_reason,
            'cancelled_at' => optional($request->cancelled_at)->format('Y-m-d H:i:s'),
            'cancelled_by' => $this->userName($request->cancelledBy),
            'cancelled_reason' => $request->cancelled_reason,
            'completed_at' => optional($request->completed_at)->format('Y-m-d H:i:s'),
            'operations_manager' => $request->operations_manager_snapshot ?: $request->operationsManager?->full_name,
            'operations_manager_approved_at' => optional($request->operations_manager_approved_at)->format('Y-m-d H:i:s'),
            'operations_manager_rejected_at' => optional($request->operations_manager_rejected_at)->format('Y-m-d H:i:s'),
            'operations_manager_rejection_reason' => $request->operations_manager_rejection_reason,
            'operations_manager_action_by' => $this->userName($request->operationsManagerActionUser),
            'operations_manager_action_ip' => $request->operations_manager_action_ip,
        ];

        $payload['setting'] = $request->approvedSetting ? [
            'id' => (int) $request->approvedSetting->id,
            'status' => $request->approvedSetting->status,
            'deduction_amount' => (float) $request->approvedSetting->deduction_amount,
            'deduction_percentage' => $request->approvedSetting->deduction_percentage,
            'deduction_method' => $request->approvedSetting->deduction_method,
            'deduction_frequency' => $request->approvedSetting->deduction_frequency,
            'payroll_coverage_type' => $request->approvedSetting->payroll_coverage_type,
            'started_at' => optional($request->approvedSetting->started_at)->format('Y-m-d H:i:s'),
            'ended_at' => optional($request->approvedSetting->ended_at)->format('Y-m-d H:i:s'),
        ] : null;

        $payload['histories'] = $request->histories
            ->map(fn (EmployeeRetentionRequestHistory $history) => [
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $this->userName($history->actorUser),
                'ip_address' => $history->ip_address,
            ])
            ->values();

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

    private function retentionTypeLabel(?string $type): string
    {
        return match ($type) {
            EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY => 'Mandatory',
            EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY => 'Discretionary',
            default => 'Unspecified',
        };
    }

    private function deductionDisplay(EmployeeRetentionRequest $request): string
    {
        if ($request->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE) {
            $rate = rtrim(rtrim(number_format((float) $request->deduction_percentage, 4, '.', ''), '0'), '.');

            return $rate . '% of Gross Income';
        }

        return number_format((float) $request->deduction_amount, 2);
    }

    private function userName($user): string
    {
        return trim((string) ($user?->fullname ?? $user?->name ?? $user?->username ?? ''));
    }

    private function hiredDate(EmployeeModel $employee): string
    {
        foreach ([$employee->entrydate, $employee->dateperma, $employee->dateeffect] as $value) {
            if (!$value || $value === '0000-00-00') {
                continue;
            }

            try {
                return Carbon::parse($value)->toDateString();
            } catch (\Throwable) {
            }
        }

        return '';
    }
}
