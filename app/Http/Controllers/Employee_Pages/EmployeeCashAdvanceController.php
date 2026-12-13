<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\EmployeeModel;
use App\Models\EmployeeAccountCharge;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\CashAdvanceAttachmentService;
use App\Services\CashAdvanceCanonicalScheduleService;
use App\Services\CashAdvanceFilingService;
use App\Services\CashAdvancePurposeService;
use App\Services\EmployeeAccountChargeService;
use App\Services\CashAdvancePrintService;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class EmployeeCashAdvanceController extends Controller
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly CashAdvancePrintService $printService,
        private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService,
        private readonly CashAdvanceAttachmentService $attachmentService,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
        private readonly CashAdvancePurposeService $purposeService,
        private readonly CashAdvanceFilingService $filingService,
        private readonly CashAdvanceCanonicalScheduleService $canonicalSchedule,
    ) {
        $this->middleware('permission:view employee cash advance');
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();

        return view('pages.employee_page.filling.cash_advance.index', [
            'canFileCashAdvance' => $this->isRegularEmployee($employee)
                && (Auth::user()?->can('employee cash advance filing') ?? false),
            'cashAdvancePurposes' => $this->purposeService->active(),
            'cashAdvanceEmployeeFilingStatus' => $this->filingService->status(),
            'cashAdvanceApprovalGateStatus' => $this->filingService->approvalGateStatus(),
            'employeeCashAdvanceFilingOpen' => $this->filingService->employeeFilingIsOpen(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        $rows = CashAdvance::query()
            ->with($this->cashAdvanceRelations())
            ->where('employee_id', $employee->id)
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->orderByDesc('id')
            ->get()
            ->map(fn (CashAdvance $cashAdvance) => $this->cashAdvancePayload($cashAdvance));

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function create(): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (!$this->isRegularEmployee($employee)) {
            return response()->json([
                'status' => false,
                'message' => 'Only regular employees can file a cash advance request.',
            ], 422);
        }

        if (! $this->filingService->employeeFilingIsOpen()) {
            return response()->json([
                'status' => false,
                'message' => 'Cash Advance filing is currently closed. You cannot submit a new request right now. Please check back later or contact HR/Admin.',
            ], 422);
        }

        return response()->json([
            'status' => true,
            'message' => 'Cash advance request form is available.',
        ]);
    }

    public function payableTermOptions(): JsonResponse
    {
        $employee = $this->currentEmployee();
        $options = $this->canonicalSchedule->payableTermOptions(
            (int) $employee->id,
            'cutoff',
            [1, 2],
            now(),
        );

        return response()->json([
            'status' => true,
            'data' => $options,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (!$this->isRegularEmployee($employee)) {
            throw ValidationException::withMessages([
                'employee_status' => 'Only regular employees can file a cash advance request.',
            ]);
        }

        if (! $this->filingService->employeeFilingIsOpen()) {
            throw ValidationException::withMessages([
                'filing_status' => 'Cash Advance filing is currently closed. You cannot submit a new request right now. Please check back later or contact HR/Admin.',
            ]);
        }

        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:1'],
            'purpose_id' => ['required', 'integer'],
            'purpose_specify' => ['nullable', 'string', 'max:4000'],
            'payable_term_months' => ['required', 'integer', 'min:1', 'max:12'],
            'cash_advance_letter' => $this->attachmentService->validationRules(),
            'authorization_confirmed' => ['accepted'],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
        ], [
            'purpose_id.required' => 'Please select a Purpose / Reason.',
            'purpose_id.integer' => 'Please select a valid Purpose / Reason.',
            'authorization_confirmed.accepted' => 'Please authorize the salary deduction before submitting the request.',
        ]);

        $termOptions = $this->canonicalSchedule->payableTermOptions(
            (int) $employee->id,
            'cutoff',
            [1, 2],
            now(),
        );
        if (! $termOptions['available']) {
            throw ValidationException::withMessages([
                'payable_term_months' => CashAdvanceCanonicalScheduleService::NO_ELIGIBLE_TERM_MESSAGE,
            ]);
        }
        $this->canonicalSchedule->validateTerm(
            $validated['payable_term_months'],
            (int) $termOptions['maximum_term_months'],
        );

        $purpose = $this->purposeService->resolveForFiling(
            (int) $validated['purpose_id'],
            $validated['purpose_specify'] ?? null,
        );
        $filingGateStatus = $this->filingService->isOpen() || $purpose->is_priority
            ? CashAdvance::FILING_GATE_ACTIONABLE
            : CashAdvance::FILING_GATE_HELD;
        $purposeText = $purpose->name;
        if ($purpose->requires_specify && trim((string) ($validated['purpose_specify'] ?? '')) !== '') {
            $purposeText .= ': ' . trim((string) $validated['purpose_specify']);
        }

        $resolution = $this->departmentApproverResolver->resolve($employee, 'cash_advance', now()->toDateString());
        $approver = $resolution->approver;
        $source = $resolution->approverType;
        if (! $approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.']);
        }

        $employee->loadMissing('branchDetail');
        $branchIdAtFiling = $employee->branchDetail?->getKey();
        $storedPath = null;

        try {
            $cashAdvance = DB::transaction(function () use (
                $employee,
                $branchIdAtFiling,
                $purpose,
                $purposeText,
                $filingGateStatus,
                $approver,
                $source,
                $validated,
                &$storedPath,
            ): CashAdvance {
                $cashAdvance = CashAdvance::create([
                    'employee_id' => (int) $employee->id,
                    'requested_amount' => round((float) $validated['requested_amount'], 2),
                    'purpose' => $purposeText,
                    'preferred_terms' => $validated['payable_term_months'] . ' months',
                    'cash_advance_purpose_id' => $purpose->id,
                    'purpose_name_snapshot' => $purpose->name,
                    'purpose_is_priority_snapshot' => (bool) $purpose->is_priority,
                    'purpose_specify' => $purpose->requires_specify ? trim((string) ($validated['purpose_specify'] ?? '')) : null,
                    'payable_term_months' => (int) $validated['payable_term_months'],
                    'filing_gate_status' => $filingGateStatus,
                    'held_at' => $filingGateStatus === CashAdvance::FILING_GATE_HELD ? now() : null,
                    'hold_reason' => $filingGateStatus === CashAdvance::FILING_GATE_HELD
                        ? 'Cash Advance approval queue gate is closed for non-priority purposes.'
                        : null,
                    'requested_at' => now(),
                    'authorized_for_deduction' => true,
                    'authorized_at' => now(),
                    'authorized_by_user_id' => Auth::id(),
                    'requires_manager_approval' => true,
                    'operations_manager_employee_id' => null,
                    'department_approver_employee_id' => $approver->id,
                    'department_approver_source' => $source,
                    'workflow_version' => CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2,
                    'approved_by_employee_id' => null,
                    'operations_manager_status' => CashAdvance::MANAGER_STATUS_PENDING,
                    'status' => CashAdvance::STATUS_PENDING,
                ]);

                $attachment = $this->attachmentService->store($cashAdvance, $validated['cash_advance_letter']);
                $storedPath = $attachment['path'];
                $cashAdvanceAttributes = [
                    'cash_advance_letter_path' => $attachment['path'],
                    'cash_advance_letter_original_name' => $attachment['original_name'],
                    'cash_advance_letter_mime_type' => $attachment['mime_type'],
                    'cash_advance_letter_size_bytes' => $attachment['size_bytes'],
                    'cash_advance_letter_checksum_sha256' => $attachment['checksum_sha256'],
                ];
                if (Schema::hasColumn('cash_advances', 'branch_id_at_filing')) {
                    $cashAdvanceAttributes['branch_id_at_filing'] = $branchIdAtFiling === null
                        ? null
                        : (int) $branchIdAtFiling;
                }
                $cashAdvance->forceFill($cashAdvanceAttributes)->save();

                $this->accountChargeService->writeHistory(
                    charge: null,
                    cashAdvance: $cashAdvance,
                    action: 'cash_advance_submitted',
                    description: sprintf(
                        'Submitted cash advance request: cash_advance_id=%d, employee_id=%d, requested_amount=%s, filing_gate=%s.',
                        (int) $cashAdvance->id,
                        (int) $employee->id,
                        number_format((float) $cashAdvance->requested_amount, 2, '.', ''),
                        $filingGateStatus,
                    ),
                    oldValues: null,
                    newValues: $cashAdvance->toArray(),
                    actorUserId: Auth::id()
                );

                if ($filingGateStatus === CashAdvance::FILING_GATE_HELD) {
                    $this->accountChargeService->writeHistory(
                        charge: null,
                        cashAdvance: $cashAdvance,
                        action: 'filing_gate_held',
                        description: 'Cash Advance request is held until the approval queue reopens.',
                        oldValues: null,
                        newValues: ['filing_gate_status' => CashAdvance::FILING_GATE_HELD],
                        actorUserId: Auth::id(),
                    );
                }

                $this->accountChargeService->writeHistory(
                    charge: null,
                    cashAdvance: $cashAdvance,
                    action: 'deduction_authorized',
                    description: sprintf(
                        'Authorized salary deduction for cash advance request: cash_advance_id=%d, employee_id=%d.',
                        (int) $cashAdvance->id,
                        (int) $employee->id
                    ),
                    oldValues: null,
                    newValues: [
                        'authorized_for_deduction' => true,
                        'authorized_at' => $cashAdvance->authorized_at,
                        'authorized_by_user_id' => $cashAdvance->authorized_by_user_id,
                    ],
                    actorUserId: Auth::id()
                );

                return $cashAdvance;
            });
        } catch (Throwable $exception) {
            $this->attachmentService->delete($storedPath);
            throw $exception;
        }

        return response()->json([
            'status' => true,
                'message' => $filingGateStatus === CashAdvance::FILING_GATE_HELD
                    ? 'Cash Advance request submitted and held until the approval queue reopens.'
                    : 'Cash Advance request submitted successfully.',
            'data' => $this->cashAdvancePayload($cashAdvance->fresh(['employeeAccountCharge'])),
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $keyword = trim((string) $request->query('q', ''));

        $rows = EmployeeModel::query()
            ->select('id', 'ecode', 'fname', 'mname', 'lname')
            ->whereKeyNot($employee->id)
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($search) use ($keyword) {
                    $search->where('ecode', 'like', "%{$keyword}%")
                        ->orWhere('fname', 'like', "%{$keyword}%")
                        ->orWhere('mname', 'like', "%{$keyword}%")
                        ->orWhere('lname', 'like', "%{$keyword}%");
                });
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(100)
            ->get()
            ->map(fn (EmployeeModel $row) => [
                'id' => (int) $row->id,
                'text' => trim(($row->ecode ? $row->ecode . ' - ' : '') . $row->full_name),
            ]);

        return response()->json(['results' => $rows]);
    }

    public function requestAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:0.01'],
            'requested_effective_cutoff' => ['required', 'regex:/^\d{4}-\d{2}-[12]$/'],
            'authorization_confirmed' => ['accepted'],
            'employee_reason' => ['required', 'string', 'max:4000'],
        ]);
        $charge = EmployeeAccountCharge::query()->whereKey($id)->firstOrFail();
        $created = $this->additionalDeductionService->request($charge, (int) $employee->id, $validated);
        return response()->json(['status' => true, 'message' => 'Additional deduction request submitted.', 'data' => $created]);
    }

    public function additionalDeductionCutoffs(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()
            ->where('employee_id', $this->currentEmployee()->id)
            ->where('source_type', EmployeeAccountCharge::SOURCE_CASH_ADVANCE)
            ->findOrFail($id);

        return response()->json(['status' => true, 'data' => $this->additionalDeductionService->eligibleCutoffs($charge)]);
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();
        $cashAdvance = CashAdvance::query()
            ->where('employee_id', (int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        return view('pages.print.cash_advance_request_print', $this->printService->buildPrintablePayload($cashAdvance));
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $cashAdvance = CashAdvance::query()
            ->with($this->cashAdvanceRelations([
                'employeeAccountCharge.deduction',
                'employeeAccountCharge.schedules',
                'employeeAccountCharge.deductions.schedule',
                'employeeAccountCharge.additionalDeductionRequests',
                'employeeAccountCharge.histories.actorUser',
                'operationsManager',
                'approvedByEmployee',
            ]))
            ->where('employee_id', $employee->id)
            ->whereKey($id)
            ->first();

        if (!$cashAdvance) {
            return response()->json([
                'status' => false,
                'message' => 'Cash advance request not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->cashAdvancePayload($cashAdvance, true),
        ]);
    }

    public function history(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $cashAdvance = CashAdvance::query()
            ->where('employee_id', $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        $rows = $cashAdvance->employeeAccountCharge?->histories()
            ->with('actorUser:id,fullname,username,uname')
            ->orderByDesc('created_at')
            ->get()
            ?->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ]) ?? collect();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function letter(int $id)
    {
        $cashAdvance = CashAdvance::query()
            ->where('employee_id', $this->currentEmployee()->id)
            ->whereKey($id)
            ->firstOrFail();

        return $this->attachmentService->download($cashAdvance);
    }

    private function cashAdvancePayload(CashAdvance $cashAdvance, bool $withDetails = false): array
    {
        $charge = $cashAdvance->employeeAccountCharge;
        $projectedSchedules = $charge
            ? $this->additionalDeductionService->projectedScheduleRows($charge)
            : collect();

        $payload = [
            'id' => (int) $cashAdvance->id,
            'employee_account_charge_id' => $charge ? (int) $charge->id : null,
            'requested_amount' => (float) $cashAdvance->requested_amount,
            'approved_amount' => (float) ($cashAdvance->approved_amount ?? 0),
            'purpose' => $cashAdvance->purpose,
            'purpose_id' => $cashAdvance->cash_advance_purpose_id ? (int) $cashAdvance->cash_advance_purpose_id : null,
            'purpose_name_snapshot' => $cashAdvance->purpose_name_snapshot,
            'purpose_is_priority_snapshot' => $cashAdvance->purpose_is_priority_snapshot === null ? null : (bool) $cashAdvance->purpose_is_priority_snapshot,
            'purpose_specify' => $cashAdvance->purpose_specify,
            'payable_term_months' => $cashAdvance->payable_term_months ? (int) $cashAdvance->payable_term_months : null,
            'filing_gate_status' => $cashAdvance->filing_gate_status ?: CashAdvance::FILING_GATE_ACTIONABLE,
            'filing_gate_label' => $cashAdvance->filingGateLabel(),
            'held_at' => optional($cashAdvance->held_at)->format('Y-m-d H:i:s'),
            'released_at' => optional($cashAdvance->released_at)->format('Y-m-d H:i:s'),
            'preferred_terms' => $cashAdvance->preferred_terms,
            'requested_at' => optional($cashAdvance->requested_at)->format('Y-m-d H:i:s'),
            'has_cash_advance_letter' => filled($cashAdvance->cash_advance_letter_path),
            'cash_advance_letter_original_name' => filled($cashAdvance->cash_advance_letter_path)
                ? $cashAdvance->cash_advance_letter_original_name
                : null,
            'cash_advance_letter_url' => filled($cashAdvance->cash_advance_letter_path)
                ? route('employee_page.filling.cash_advance.letter', ['id' => $cashAdvance->id])
                : null,
            'authorized_for_deduction' => (bool) $cashAdvance->authorized_for_deduction,
            'authorized_at' => optional($cashAdvance->authorized_at)->format('Y-m-d H:i:s'),
            'status' => $cashAdvance->status,
            'operations_manager_status' => $cashAdvance->operations_manager_status,
            'operations_manager_name' => $cashAdvance->operationsManager?->full_name ?? '',
            'checked_by_name' => $cashAdvance->operationsManager?->full_name ?? '',
            'approved_by_employee_name' => $cashAdvance->approvedByEmployee?->full_name ?? '',
            'rejected_reason' => $cashAdvance->rejected_reason,
            'remaining_balance' => (float) ($charge?->remaining_balance ?? 0),
            'paid_amount' => (float) ($charge?->paid_amount ?? 0),
            'deduction_per_payroll' => (float) ($charge?->deduction_per_payroll ?? 0),
            'additional_recurring_deduction' => (float) ($charge?->additional_recurring_deduction ?? 0),
            'carryover_amount' => (float) ($charge?->carryover_amount ?? 0),
            'successful_deduction_count' => (int) ($charge?->successful_deduction_count ?? 0),
            'skipped_payroll_count' => (int) ($charge?->skipped_payroll_count ?? 0),
            'start_deduction_date' => optional($charge?->start_deduction_date)->format('Y-m-d'),
            'start_cutoff_label' => $charge?->startCutoffLabel() ?? '',
            'end_cutoff_label' => $charge?->endCutoffLabel() ?? '',
            'deduction_interval_days' => (int) ($charge?->deduction_interval_days ?? 0),
            'deduction_frequency' => $charge?->resolvedDeductionFrequency(),
            'deduction_frequency_label' => $charge?->deductionFrequencyLabel() ?? 'Legacy',
            'coverage_type' => $charge?->cash_advance_coverage_type,
            'coverage_label' => $charge?->cashAdvanceCoverageLabel() ?? 'Legacy',
            'cash_advance_payable_term_months' => $charge?->cash_advance_payable_term_months ? (int) $charge->cash_advance_payable_term_months : null,
            'selected_periods' => Schema::hasTable('cash_advance_period_selections')
                ? ($charge?->cashAdvancePeriodSelections?->pluck('payroll_period')->map(fn ($period) => (int) $period)->values()->all() ?? [])
                : [],
            'effective_recurring_deduction' => round((float) ($charge?->deduction_per_payroll ?? 0) + (float) ($charge?->additional_recurring_deduction ?? 0), 2),
            'additional_deduction_effective_date' => optional($charge?->additional_deduction_effective_date)->format('Y-m-d'),
            'additional_deduction_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($charge?->additional_deduction_effective_date),
            'projected_remaining_payment_count' => $projectedSchedules->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->count(),
            'projected_completion_date' => $charge ? $this->additionalDeductionService->projectedCompletionLabel($charge) : '',
            'pending_additional_deduction_request' => (bool) $charge?->additionalDeductionRequests?->contains('status', 'pending'),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedule'] = $charge
            ? $projectedSchedules->map(fn ($schedule) => [
                'id' => (int) $schedule->id,
                'period' => $schedule->payrollCutoffLabel(),
                'scheduled_date' => optional($schedule->scheduled_deduction_date)->format('Y-m-d'),
                'payroll_cutoff_label' => $schedule->payrollCutoffLabel(),
                'installment_sequence' => $schedule->displayInstallmentSequence(),
                'scheduled_amount' => (float) $schedule->scheduled_amount,
                'base_amount' => (float) $schedule->scheduled_amount,
                'additional_amount' => (float) ($schedule->projected_additional_amount ?? 0),
                'projected_total' => (float) (($schedule->projected_total_amount ?? 0) ?: ((float) $schedule->scheduled_amount + (float) ($schedule->projected_additional_amount ?? 0))),
                'deducted_amount' => (float) $schedule->deducted_amount,
                'remaining_after' => (float) $schedule->remaining_after,
                'status' => $schedule->status,
                'status_display' => $schedule->employeeStatusDisplay(),
                'due_date' => optional($schedule->due_date)->format('Y-m-d'),
            ])->values()
            : [];

        $payload['deductions'] = $charge?->deductions
            ? $charge->deductions->map(fn ($deduction) => [
                'period' => $deduction->payroll_period ? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period) : '',
                'scheduled_date' => optional($deduction->schedule?->scheduled_deduction_date)->format('Y-m-d'),
                'coverage' => trim(($deduction->payroll_coverage_from ?? '') . ' to ' . ($deduction->payroll_coverage_to ?? '')),
                'amount' => (float) $deduction->amount,
                'base_due_amount' => (float) ($deduction->base_due_amount ?? 0),
                'additional_due_amount' => (float) ($deduction->additional_due_amount ?? 0),
                'carryover_amount' => (float) ($deduction->carryover_amount ?? 0),
                'attempted_amount' => (float) ($deduction->attempted_amount ?? $deduction->amount),
                'status' => $deduction->status,
                'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
            ])->values()
            : [];

        $payload['additional_deduction_requests'] = $charge?->additionalDeductionRequests?->map(fn ($item) => [
            'id' => (int) $item->id, 'requested_amount' => (float) $item->requested_amount, 'approved_amount' => $item->approved_amount === null ? null : (float) $item->approved_amount,
            'requested_effective_date' => optional($item->requested_effective_date)->format('Y-m-d'), 'approved_effective_date' => optional($item->approved_effective_date)->format('Y-m-d'),
            'requested_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($item->requested_effective_date),
            'approved_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($item->approved_effective_date),
            'status' => $item->status, 'employee_reason' => $item->employee_reason, 'rejection_reason' => $item->rejection_reason, 'reviewer_remarks' => $item->reviewer_remarks,
            'reviewed_at' => optional($item->reviewed_at)->format('Y-m-d H:i:s'),
        ])->values()->all() ?? [];

        return $payload;
    }

    /** @param list<string> $baseRelations @return list<string> */
    private function cashAdvanceRelations(array $baseRelations = []): array
    {
        $relations = $baseRelations !== []
            ? $baseRelations
            : ['employeeAccountCharge.schedules', 'employeeAccountCharge.deductions.schedule', 'employeeAccountCharge.additionalDeductionRequests', 'operationsManager', 'approvedByEmployee'];

        if (Schema::hasTable('cash_advance_period_selections')) {
            $relations[] = 'employeeAccountCharge.cashAdvancePeriodSelections';
        }

        if (Schema::hasTable('cash_advance_purposes')) {
            $relations[] = 'configuredPurpose';
        }

        return $relations;
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);
            if ($employee) {
                return $employee;
            }
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null, $user->fullname ?? null]) as $accountName) {
            $employee = EmployeeModel::query()->where('accname', $accountName)->first();
            if ($employee) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }

    private function isRegularEmployee(EmployeeModel $employee): bool
    {
        $salary = DB::table('emsalary')
            ->where('emid', (int) $employee->id)
            ->first(['emstat']);

        return $salary !== null && (int) ($salary->emstat ?? 1) === 0;
    }
}
