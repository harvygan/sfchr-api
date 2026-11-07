<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\CashAdvancePurpose;
use App\Models\DeductionModel;
use App\Models\EmployeeModel;
use App\Services\EmployeeAccountChargeService;
use App\Services\CashAdvancePrintService;
use App\Services\BackOfficeNotificationService;
use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\CashAdvanceAttachmentService;
use App\Services\CashAdvanceCanonicalScheduleService;
use App\Services\CashAdvanceFilingService;
use App\Services\CashAdvancePurposeService;
use App\Services\PayrollDeductionScheduleService;
use App\Support\OrganizationFilterOptions;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CashAdvanceController extends Controller
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly CashAdvancePrintService $printService
        ,private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService
        ,private readonly CashAdvanceAttachmentService $attachmentService
        ,private readonly PayrollDeductionScheduleService $cutoffSchedule
        ,private readonly CashAdvanceCanonicalScheduleService $canonicalSchedule
        ,private readonly CashAdvancePurposeService $purposeService
        ,private readonly CashAdvanceFilingService $filingService
    ) {
        $this->middleware('permission:transaction cash advance')->only(['index', 'list', 'show', 'letter', 'schedule', 'history', 'employees', 'deductions']);
        $this->middleware('permission:transaction cash advance approve')->only(['approve']);
        $this->middleware('permission:transaction cash advance reject')->only(['reject']);
        $this->middleware('permission:cash advance print')->only(['print']);
        $this->middleware('permission:cash advance print settings manage')->only(['printSettings', 'savePrintSettings']);
        $this->middleware('permission:transaction cash advance setup manage')->only(['setup', 'saveFilingSettings', 'savePurpose', 'deletePurpose']);
    }

    public function index(Request $request): View
    {
        $notificationState = app(BackOfficeNotificationService::class)->state(Auth::user());

        return view('pages.transaction.cash_advance', [
            ...OrganizationFilterOptions::viewData(),
            'cashAdvanceEmployeeFilingStatus' => $this->filingService->status(),
            'cashAdvanceApprovalGateStatus' => $this->filingService->approvalGateStatus(),
            'cashAdvancePurposes' => $this->purposeService->all(),
            'openCashAdvanceSetup' => $request->boolean('open_setup'),
            'additionalDeductionHasUnread' => (bool) ($notificationState['categories'][BackOfficeNotificationService::CATEGORY_CASH_ADVANCE_ADDITIONAL]['has_unread'] ?? false),
        ]);
    }

    public function setup(): RedirectResponse
    {
        return redirect()->route('transaction.cash_advance.index', ['open_setup' => 1]);
    }

    public function saveFilingSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filing_status' => ['required', 'string', 'in:open,closed'],
        ]);
        $this->filingService->updateStatus($validated['filing_status'], Auth::id());

        return response()->json([
            'status' => true,
            'message' => $validated['filing_status'] === 'open'
                ? 'Employee Cash Advance filing is open. Employees can submit new requests.'
                : 'Employee Cash Advance filing is closed. Employees cannot submit new requests.',
        ]);
    }

    public function saveApprovalGateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'approval_gate_status' => ['required', 'string', 'in:open,closed'],
        ]);
        $released = $this->filingService->updateApprovalGateStatus($validated['approval_gate_status'], Auth::id());

        return response()->json([
            'status' => true,
            'message' => $released > 0
                ? sprintf('Approval queue reopened and %d held request(s) released to approvers.', $released)
                : 'Cash Advance approval queue gate setting saved.',
            'released' => $released,
        ]);
    }

    public function savePurpose(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['nullable', 'integer', 'exists:cash_advance_purposes,id'],
            'code' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9_\-]+$/',
                Rule::unique('cash_advance_purposes', 'code')->ignore($request->input('id')),
            ],
            'name' => ['required', 'string', 'max:160', 'not_regex:/^\s*$/'],
            'is_active' => ['nullable', 'boolean'],
            'is_priority' => ['nullable', 'boolean'],
            'requires_specify' => ['nullable', 'boolean'],
        ]);

        $purpose = isset($validated['id'])
            ? CashAdvancePurpose::query()->findOrFail($validated['id'])
            : new CashAdvancePurpose();
        $purpose->fill([
            'code' => strtolower(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'is_priority' => (bool) ($validated['is_priority'] ?? false),
            'requires_specify' => (bool) ($validated['requires_specify'] ?? false),
            'updated_by_user_id' => Auth::id(),
        ]);
        if (! $purpose->exists) {
            $purpose->created_by_user_id = Auth::id();
        }
        $purpose->save();

        return response()->json(['status' => true, 'message' => 'Cash Advance purpose saved.', 'data' => $purpose]);
    }

    public function deletePurpose(int $id): JsonResponse
    {
        $purpose = CashAdvancePurpose::query()->find($id);

        if (! $purpose) {
            return response()->json([
                'status' => false,
                'message' => 'Cash Advance purpose not found.',
            ], 404);
        }

        // cash_advances.cash_advance_purpose_id is nullable-on-delete, so existing
        // requests keep their snapshot values when a setup purpose is removed.
        $purpose->delete();

        return response()->json([
            'status' => true,
            'message' => 'Cash Advance purpose deleted.',
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'employee' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            ...OrganizationFilterOptions::rules(),
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));

        $rows = OrganizationFilterOptions::applyToEmployeeRelation(CashAdvance::query()
            ->with($this->cashAdvanceRelations())
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->when(!empty($validated['date_from']), function ($query) use ($validated) {
                $query->whereDate('requested_at', '>=', $validated['date_from']);
            })
            ->when(!empty($validated['date_to']), function ($query) use ($validated) {
                $query->whereDate('requested_at', '<=', $validated['date_to']);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->whereHas('employee', function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('ecode', 'like', "%{$keyword}%")
                        ->orWhere('fname', 'like', "%{$keyword}%")
                        ->orWhere('mname', 'like', "%{$keyword}%")
                        ->orWhere('lname', 'like', "%{$keyword}%");
                });
            })
            ->orderByDesc('id'), $validated)
            ->get()
            ->map(fn (CashAdvance $cashAdvance) => $this->cashAdvancePayload($cashAdvance));

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()
            ->with($this->cashAdvanceRelations([
                'employee.branchDetail',
                'employee.department',
                'employeeAccountCharge.deduction',
                'employeeAccountCharge.schedules',
                'employeeAccountCharge.deductions',
                'employeeAccountCharge.additionalDeductionRequests',
                'employeeAccountCharge.histories.actorUser',
                'operationsManager',
                'departmentApprover',
                'approvedByEmployee',
                'approvedBy',
                'operationsManagerActionUser',
                'operationsManagerActionUser.employee',
            ]))
            ->find($id);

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

    public function letter(Request $request, int $id)
    {
        return $this->attachmentService->download(
            CashAdvance::query()->whereKey($id)->firstOrFail(),
            $request->boolean('inline'),
        );
    }

    public function payableTermOptions(Request $request, int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()->findOrFail($id);
        $validated = $request->validate([
            'coverage_type' => ['required', 'string', 'in:cutoff,weekly'],
            'regular_periods' => ['nullable', 'array'],
            'regular_periods.*' => ['integer', 'in:1,2'],
            'weekly_periods' => ['nullable', 'array'],
            'weekly_periods.*' => ['integer', 'between:1,4'],
            ...$this->manualStartRules(),
        ]);

        $selectedPeriods = $this->canonicalSchedule->normalizeSelections(
            $validated['coverage_type'],
            regularPeriods: $validated['regular_periods'] ?? null,
            weeklyPeriods: $validated['weekly_periods'] ?? null,
        );
        $manualStart = $this->usesManualStart($validated)
            ? $this->canonicalSchedule->resolveManualStart($validated['coverage_type'], $validated, $selectedPeriods)
            : null;

        return response()->json([
            'status' => true,
            'data' => $this->canonicalSchedule->payableTermOptions(
                (int) $cashAdvance->employee_id,
                $validated['coverage_type'],
                $selectedPeriods,
                now(),
                $manualStart,
            ),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()->with('employee')->findOrFail($id);

        if ($request->has('coverage_type') || $request->has('payable_term_months')) {
            $validated = $request->validate([
                'approved_amount' => ['required', 'numeric', 'min:0.01'],
                'coverage_type' => ['required', 'string', 'in:cutoff,weekly'],
                'regular_periods' => ['nullable', 'array'],
                'regular_periods.*' => ['integer', 'in:1,2'],
                'weekly_periods' => ['nullable', 'array'],
                'weekly_periods.*' => ['integer', 'between:1,4'],
                'payable_term_months' => ['required', 'integer', 'min:1', 'max:24'],
                'deduction_id' => ['nullable', 'integer', 'exists:deduction,id'],
                'remarks' => ['nullable', 'string', 'max:4000'],
                ...$this->manualStartRules(),
            ]);
            $this->assertNewTermPolicy($cashAdvance, (int) $validated['payable_term_months']);

            $charge = $this->accountChargeService->approveCashAdvance($cashAdvance, $validated, Auth::id());

            return response()->json([
                'status' => true,
                'message' => 'Cash Advance request approved successfully.',
                'data' => [
                    'cash_advance_id' => (int) $cashAdvance->id,
                    'employee_account_charge_id' => (int) $charge->id,
                ],
            ]);
        }

        $request->merge([
            'payroll_type' => $request->input('payroll_type', 'regular_cutoff'),
        ]);

        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'min:0.01'],
            'payroll_type' => ['required', 'string', 'in:regular_cutoff,weekly'],
            'deduction_frequency' => ['required', 'string', 'in:semi_monthly,monthly_first_cutoff,monthly_month_end,weekly'],
            'end_month' => ['required', 'integer', 'between:1,12'],
            'end_year' => ['required', 'integer', 'between:2000,2100'],
            'end_pay_period' => ['required', 'integer', 'between:1,5'],
            'deduction_id' => ['nullable', 'integer', 'exists:deduction,id'],
            'remarks' => ['nullable', 'string', 'max:4000'],
            ...$this->manualStartRules(),
        ]);

        $this->assertPayrollTypeMatchesFrequency($validated['payroll_type'], $validated['deduction_frequency'], $validated['end_pay_period']);

        $charge = $this->accountChargeService->approveCashAdvance($cashAdvance, $validated, Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Cash advance request approved successfully.',
            'data' => [
                'cash_advance_id' => (int) $cashAdvance->id,
                'employee_account_charge_id' => (int) $charge->id,
            ],
        ]);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()->findOrFail($id);

        if ($request->has('coverage_type') || $request->has('payable_term_months')) {
            $validated = $request->validate([
                'approved_amount' => ['required', 'numeric', 'gt:0'],
                'coverage_type' => ['required', 'string', 'in:cutoff,weekly'],
                'regular_periods' => ['nullable', 'array'],
                'regular_periods.*' => ['integer', 'in:1,2'],
                'weekly_periods' => ['nullable', 'array'],
                'weekly_periods.*' => ['integer', 'between:1,4'],
                'payable_term_months' => ['required', 'integer', 'min:1', 'max:24'],
                ...$this->manualStartRules(),
            ]);

            if ((float) $validated['approved_amount'] > (float) $cashAdvance->requested_amount) {
                return response()->json(['message' => 'Approved amount cannot exceed the requested amount.'], 422);
            }

            $allowHistoricalTerm = $this->isUnchangedHistoricalTerm($cashAdvance, (int) $validated['payable_term_months']);
            $this->assertNewTermPolicy($cashAdvance, (int) $validated['payable_term_months']);

            $selectedPeriods = $this->canonicalSchedule->normalizeSelections(
                $validated['coverage_type'],
                regularPeriods: $validated['regular_periods'] ?? null,
                weeklyPeriods: $validated['weekly_periods'] ?? null,
            );
            $manualStart = $this->usesManualStart($validated)
                ? $this->canonicalSchedule->resolveManualStart($validated['coverage_type'], $validated, $selectedPeriods)
                : null;
            $plan = $this->canonicalSchedule->calculate(
                (int) $cashAdvance->employee_id,
                round((float) $validated['approved_amount'], 2),
                $validated['coverage_type'],
                $selectedPeriods,
                (int) $validated['payable_term_months'],
                now(),
                $manualStart,
                $allowHistoricalTerm,
            );

            return response()->json(['status' => true, 'data' => [
                'start' => $plan['start'],
                'end' => $plan['end'],
                'installment_count' => $plan['installments'],
                'regular_amortization' => $plan['regular_amortization'],
                'final_amortization' => $plan['final_amortization'],
                'coverage_type' => $plan['coverage_type'],
                'selected_periods' => $plan['selected_periods'],
                'payable_term_months' => $plan['payable_term_months'],
                'occurrences' => $plan['occurrences'],
            ]]);
        }

        $request->merge([
            'payroll_type' => $request->input('payroll_type', 'regular_cutoff'),
        ]);
        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'gt:0'],
            'payroll_type' => ['required', 'string', 'in:regular_cutoff,weekly'],
            'deduction_frequency' => ['required', 'in:semi_monthly,monthly_first_cutoff,monthly_month_end,weekly'],
            'end_month' => ['required', 'integer', 'between:1,12'],
            'end_year' => ['required', 'integer', 'between:2000,2100'],
            'end_pay_period' => ['required', 'integer', 'between:1,5'],
            ...$this->manualStartRules(),
        ]);
        $this->assertPayrollTypeMatchesFrequency($validated['payroll_type'], $validated['deduction_frequency'], $validated['end_pay_period']);
        if ((float) $validated['approved_amount'] > (float) $cashAdvance->requested_amount) {
            return response()->json(['message' => 'Approved amount cannot exceed the requested amount.'], 422);
        }
        $legacySelectedPeriods = $validated['payroll_type'] === 'weekly'
            ? [4, 5, 6, 7]
            : match ($validated['deduction_frequency']) {
                'monthly_first_cutoff' => [1],
                'monthly_month_end' => [2],
                default => [1, 2],
            };
        if ($validated['payroll_type'] === 'weekly') {
            $start = $this->usesManualStart($validated)
                ? $this->canonicalSchedule->resolveManualStart('weekly', $validated, $legacySelectedPeriods)
                : $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee((int) $cashAdvance->employee_id);
            $end = new \App\ValueObjects\WeeklyPayrollPeriod((int) $validated['end_year'], (int) $validated['end_month'], (int) $validated['end_pay_period']);
            $rows = $this->cutoffSchedule->enumerateWeekly($start, $end);
        } else {
            $start = $this->usesManualStart($validated)
                ? $this->canonicalSchedule->resolveManualStart('cutoff', $validated, $legacySelectedPeriods)
                : $this->cutoffSchedule->resolveNextAvailableForEmployee((int) $cashAdvance->employee_id, $validated['deduction_frequency']);
            $end = new PayrollCutoff((int) $validated['end_year'], (int) $validated['end_month'], (int) $validated['end_pay_period']);
            $rows = $this->cutoffSchedule->enumerate($start, $end, $validated['deduction_frequency']);
        }
        if (count($rows) === 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'end_pay_period' => 'The selected Start Period and End Period must produce at least one payroll deduction.',
            ]);
        }
        $principal = round((float) $validated['approved_amount'], 2);
        $regular = round($principal / count($rows), 2);
        $final = round($principal - ($regular * (count($rows) - 1)), 2);

        return response()->json(['status' => true, 'data' => [
            'start' => $start->toArray(), 'end' => $end->toArray(), 'installment_count' => count($rows),
            'regular_amortization' => $regular, 'final_amortization' => $final,
        ]]);
    }

    private function usesManualStart(array $data): bool
    {
        return array_key_exists('auto_start_period', $data)
            && filter_var($data['auto_start_period'], FILTER_VALIDATE_BOOLEAN) === false;
    }

    private function isUnchangedHistoricalTerm(CashAdvance $cashAdvance, int $termMonths): bool
    {
        return (int) ($cashAdvance->payable_term_months ?? 0) > CashAdvanceCanonicalScheduleService::MAX_NEW_TERM_MONTHS
            && $termMonths === (int) $cashAdvance->payable_term_months;
    }

    private function assertNewTermPolicy(CashAdvance $cashAdvance, int $termMonths): void
    {
        if ($termMonths > CashAdvanceCanonicalScheduleService::MAX_NEW_TERM_MONTHS
            && ! $this->isUnchangedHistoricalTerm($cashAdvance, $termMonths)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payable_term_months' => 'New Cash Advance terms cannot exceed 12 months.',
            ]);
        }
    }

    private function manualStartRules(): array
    {
        return [
            'auto_start_period' => ['sometimes', 'boolean'],
            'start_month' => ['nullable', 'date_format:Y-m', 'required_if:auto_start_period,0'],
            'start_pay_period' => ['nullable', 'integer', 'between:1,4', 'required_if:auto_start_period,0'],
        ];
    }

    private function assertPayrollTypeMatchesFrequency(string $payrollType, string $frequency, int $endPeriod): void
    {
        if ($payrollType === 'weekly' && $frequency !== 'weekly') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'deduction_frequency' => 'Weekly payroll requires the weekly deduction frequency.',
            ]);
        }

        if ($payrollType === 'regular_cutoff' && $frequency === 'weekly') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payroll_type' => 'Select Weekly when using the weekly deduction frequency.',
            ]);
        }

        if ($payrollType === 'regular_cutoff' && !in_array($endPeriod, [1, 2], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'end_pay_period' => 'Regular Cut-Off schedules can end only on the 15th or 30th Cut-Off.',
            ]);
        }
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()->findOrFail($id);

        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:4000'],
        ]);

        $this->accountChargeService->rejectCashAdvance($cashAdvance, $validated['rejected_reason'], Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Cash advance request disapproved successfully.',
        ]);
    }

    public function additionalDeductionRequests(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:all,pending,approved,rejected'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            ...OrganizationFilterOptions::rules(),
        ]);
        $status = (string) ($validated['status'] ?? 'pending');
        $baseQuery = CashAdvanceAdditionalDeductionRequest::query();
        $pendingCount = (clone $baseQuery)->where('status', CashAdvanceAdditionalDeductionRequest::STATUS_PENDING)->count();
        $rows = $baseQuery->with(['accountCharge.cashAdvance.employee'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($validated['date_from'] ?? null, fn ($query, $dateFrom) => $query->whereDate('created_at', '>=', $dateFrom))
            ->when($validated['date_to'] ?? null, fn ($query, $dateTo) => $query->whereDate('created_at', '<=', $dateTo))
            ->when($validated['branch_id'] ?? null, fn ($query, $branchId) => $query->whereHas('accountCharge.cashAdvance.employee', fn ($employee) => $employee->where('branch', (int) $branchId)))
            ->when($validated['department_id'] ?? null, fn ($query, $departmentId) => $query->whereHas('accountCharge.cashAdvance.employee', fn ($employee) => $employee->where('dept', (int) $departmentId)))
            ->latest()->get()->map(fn ($item) => [
                'id' => (int) $item->id, 'employee_id' => (int) $item->employee_id, 'charge_id' => (int) $item->employee_account_charge_id,
                'cash_advance_id' => (int) ($item->accountCharge?->cashAdvance?->id ?? 0),
                'employee_name' => $item->accountCharge?->cashAdvance?->employee?->full_name ?? $item->accountCharge?->employee?->full_name ?? '',
                'approved_cash_advance_amount' => (float) ($item->accountCharge?->approved_amount ?? 0), 'remaining_balance' => (float) ($item->accountCharge?->remaining_balance ?? 0),
                'base_deduction' => (float) ($item->accountCharge?->deduction_per_payroll ?? 0), 'current_additional_recurring_deduction' => (float) ($item->accountCharge?->additional_recurring_deduction ?? 0),
                'requested_amount' => (float) $item->requested_amount, 'requested_effective_date' => optional($item->requested_effective_date)->format('Y-m-d'),
                'requested_effective_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($item->requested_effective_date),
                'requested_at' => optional($item->created_at)->format('Y-m-d H:i:s'), 'employee_reason' => $item->employee_reason, 'status' => $item->status,
            ]);
        return response()->json(['status' => true, 'pending_count' => $pendingCount, 'data' => $rows]);
    }

    public function approveAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['approved_amount' => ['nullable', 'numeric', 'min:0.01'], 'approved_effective_cutoff' => ['required', 'regex:/^\d{4}-\d{2}-[12]$/'], 'reviewer_remarks' => ['nullable', 'string', 'max:4000']]);
        $item = $this->additionalDeductionService->review(CashAdvanceAdditionalDeductionRequest::findOrFail($id), true, isset($validated['approved_amount']) ? (float) $validated['approved_amount'] : null, null, $validated['approved_effective_cutoff'], $validated['reviewer_remarks'] ?? null);
        return response()->json(['status' => true, 'message' => 'Additional deduction approved.', 'data' => $item]);
    }

    public function additionalDeductionCutoffs(int $id): JsonResponse
    {
        $item = CashAdvanceAdditionalDeductionRequest::query()->with('accountCharge')->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $this->additionalDeductionService->eligibleCutoffs($item->accountCharge),
            'requested_cutoff' => $this->additionalDeductionService->cutoffKeyForDate($item->requested_effective_date),
            'requested_cutoff_label' => $this->additionalDeductionService->cutoffLabelForDate($item->requested_effective_date),
            'employee_reason' => $item->employee_reason,
        ]);
    }

    public function rejectAdditionalDeduction(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'max:4000']]);
        $item = $this->additionalDeductionService->review(CashAdvanceAdditionalDeductionRequest::findOrFail($id), false, null, $validated['rejection_reason'], null, $request->input('reviewer_remarks'));
        return response()->json(['status' => true, 'message' => 'Additional deduction disapproved.', 'data' => $item]);
    }

    public function print(int $id): View
    {
        $cashAdvance = CashAdvance::query()->findOrFail($id);

        return view('pages.print.cash_advance_request_print', $this->printService->buildPrintablePayload($cashAdvance));
    }

    public function printSettings(): JsonResponse
    {
        return response()->json(['status' => true, 'settings' => $this->printService->settings()]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'footer_notes' => ['nullable', 'string', 'max:4000'],
            'verified_by_label' => ['nullable', 'string', 'max:255'],
            'verified_by_signature_label' => ['nullable', 'string', 'max:255'],
            'approved_by_label' => ['nullable', 'string', 'max:255'],
            'approved_by_signature_label' => ['nullable', 'string', 'max:255'],
            'noted_by_name' => ['nullable', 'string', 'max:255'],
            'noted_by_label' => ['nullable', 'string', 'max:255'],
            'noted_by_signature_label' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Cash Advance print settings saved successfully.',
            'settings' => $this->printService->saveSettings($validated, Auth::id()),
        ]);
    }

    public function schedule(int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()
            ->with('employeeAccountCharge.schedules')
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $cashAdvance->employeeAccountCharge?->schedules?->map(fn ($schedule) => [
                    'period' => $schedule->payrollCutoffLabel(),
                    'scheduled_amount' => (float) $schedule->scheduled_amount,
                    'deducted_amount' => (float) $schedule->deducted_amount,
                    'remaining_after' => (float) $schedule->remaining_after,
                    'status' => $schedule->status,
                    'due_date' => optional($schedule->due_date)->format('Y-m-d'),
                ])->values() ?? [],
        ]);
    }

    public function history(int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()
            ->with('employeeAccountCharge.histories.actorUser')
            ->findOrFail($id);

        $histories = $cashAdvance->employeeAccountCharge?->histories ?? collect();

        return response()->json([
            'status' => true,
            'data' => $histories->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));

        $rows = EmployeeModel::query()
            ->select('id', 'ecode', 'fname', 'mname', 'lname')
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
            ]);

        return response()->json(['results' => $rows]);
    }

    public function deductions(): JsonResponse
    {
        $deductionId = $this->accountChargeService->cashAdvanceDeductionId();

        $rows = DeductionModel::query()
            ->select('id', 'name')
            ->orderByRaw('id = ? desc', [$deductionId])
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $rows,
            'default_id' => $deductionId,
        ]);
    }

    private function cashAdvancePayload(CashAdvance $cashAdvance, bool $withDetails = false): array
    {
        $employee = $cashAdvance->employee;
        $charge = $cashAdvance->employeeAccountCharge;
        $projectedSchedules = $charge
            ? $this->additionalDeductionService->projectedScheduleRows($charge)
            : collect();
        $usesDepartmentApproverWorkflow = $cashAdvance->usesDepartmentApproverWorkflow()
            || filled($cashAdvance->department_approver_employee_id);
        $approvalOwner = $usesDepartmentApproverWorkflow
            ? ($cashAdvance->departmentApprover ?? $cashAdvance->operationsManager)
            : ($cashAdvance->operationsManager ?? $cashAdvance->departmentApprover);
        $approvalActionUser = $cashAdvance->operationsManagerActionUser;
        $approvalHistoryActor = $charge && $charge->relationLoaded('histories')
            ? $charge->histories
                ->whereIn('action', ['operations_manager_approved', 'operations_manager_rejected'])
                ->sortByDesc('id')
                ->first()?->actorUser
            : null;
        $approvedByName = $cashAdvance->approvedByEmployee?->full_name
            ?? $cashAdvance->approvedBy?->fullname
            ?? $approvalActionUser?->employee?->full_name
            ?? $approvalActionUser?->fullname
            ?? $approvalHistoryActor?->fullname
            ?? ($cashAdvance->operations_manager_status === CashAdvance::MANAGER_STATUS_APPROVED
                ? $approvalOwner?->full_name
                : null)
            ?? '';

        $payload = [
            'id' => (int) $cashAdvance->id,
            'employee_id' => (int) $cashAdvance->employee_id,
            'employee_name' => $employee?->full_name ?? '',
            'employee_code' => $employee?->ecode ?? '',
            'requested_amount' => (float) $cashAdvance->requested_amount,
            'approved_amount' => (float) ($cashAdvance->approved_amount ?? 0),
            'purpose' => $cashAdvance->purpose,
            'purpose_name_snapshot' => $cashAdvance->purpose_name_snapshot,
            'purpose_is_priority_snapshot' => $cashAdvance->purpose_is_priority_snapshot === null ? null : (bool) $cashAdvance->purpose_is_priority_snapshot,
            'purpose_specify' => $cashAdvance->purpose_specify,
            'payable_term_months' => $cashAdvance->payable_term_months ? (int) $cashAdvance->payable_term_months : null,
            'filing_gate_status' => $cashAdvance->filing_gate_status ?: CashAdvance::FILING_GATE_ACTIONABLE,
            'filing_gate_label' => $cashAdvance->filingGateLabel(),
            'held_at' => optional($cashAdvance->held_at)->format('Y-m-d H:i:s'),
            'released_at' => optional($cashAdvance->released_at)->format('Y-m-d H:i:s'),
            'preferred_terms' => $cashAdvance->preferred_terms,
            'authorized_for_deduction' => (bool) $cashAdvance->authorized_for_deduction,
            'authorized_at' => optional($cashAdvance->authorized_at)->format('Y-m-d H:i:s'),
            'requested_at' => optional($cashAdvance->requested_at)->format('Y-m-d H:i:s'),
            'has_cash_advance_letter' => filled($cashAdvance->cash_advance_letter_path),
            'cash_advance_letter_original_name' => filled($cashAdvance->cash_advance_letter_path)
                ? $cashAdvance->cash_advance_letter_original_name
                : null,
            'cash_advance_letter_url' => filled($cashAdvance->cash_advance_letter_path)
                ? route('transaction.cash_advance.letter', ['id' => $cashAdvance->id])
                : null,
            'cash_advance_letter_view_url' => filled($cashAdvance->cash_advance_letter_path)
                ? route('transaction.cash_advance.letter', ['id' => $cashAdvance->id, 'inline' => 1])
                : null,
            'status' => $cashAdvance->status,
            'remaining_balance' => (float) ($charge?->remaining_balance ?? 0),
            'paid_amount' => (float) ($charge?->paid_amount ?? 0),
            'base_deduction_per_payroll' => (float) ($charge?->deduction_per_payroll ?? 0),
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
            'rejected_reason' => $cashAdvance->rejected_reason,
            'existing_balance_amount' => (float) ($cashAdvance->existing_balance_amount ?? $this->activePriorValeBalance($cashAdvance)),
            'operations_manager_status' => $cashAdvance->operations_manager_status,
            'approval_owner_label' => $usesDepartmentApproverWorkflow ? 'Department approver' : 'Operations manager',
            'approval_owner_name' => $approvalOwner?->full_name ?? '',
            'department_approver_name' => $cashAdvance->departmentApprover?->full_name ?? '',
            'operations_manager_name' => $cashAdvance->operationsManager?->full_name ?? '',
            'checked_by_name' => $approvalOwner?->full_name ?? '',
            'approved_by_employee_name' => $cashAdvance->approvedByEmployee?->full_name ?? '',
            'approved_by_name' => $approvedByName,
            'approval_action_user_name' => $approvalActionUser?->employee?->full_name ?? $approvalActionUser?->fullname ?? '',
            'operations_manager_approved_at' => optional($cashAdvance->operations_manager_approved_at)->format('Y-m-d H:i:s'),
            'operations_manager_rejected_at' => optional($cashAdvance->operations_manager_rejected_at)->format('Y-m-d H:i:s'),
            'operations_manager_rejection_reason' => $cashAdvance->operations_manager_rejection_reason,
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['department'] = $employee?->department?->name ?? '';
        $payload['branch'] = $employee?->branchDetail?->name ?? '';
        $payload['charge_id'] = $charge?->id;
        $payload['deduction_name'] = $charge?->deduction?->name ?? '';
        $payload['deduction_per_payroll'] = (float) ($charge?->deduction_per_payroll ?? 0);
        $payload['amortization_basis'] = $charge?->amortization_basis;
        $payload['additional_recurring_deduction'] = (float) ($charge?->additional_recurring_deduction ?? 0);
        $payload['additional_deduction_effective_date'] = optional($charge?->additional_deduction_effective_date)->format('Y-m-d');
        $payload['additional_deduction_effective_cutoff_label'] = $this->additionalDeductionService->cutoffLabelForDate($charge?->additional_deduction_effective_date);
        $payload['carryover_amount'] = (float) ($charge?->carryover_amount ?? 0);
        $payload['successful_deduction_count'] = (int) ($charge?->successful_deduction_count ?? 0);
        $payload['skipped_payroll_count'] = (int) ($charge?->skipped_payroll_count ?? 0);
        $payload['start_deduction_date'] = optional($charge?->start_deduction_date)->format('Y-m-d');
        $payload['deduction_interval_days'] = (int) ($charge?->deduction_interval_days ?? 0);
        $payload['deduction_frequency'] = $charge?->resolvedDeductionFrequency();
        $payload['deduction_frequency_label'] = $charge?->deductionFrequencyLabel() ?? 'Legacy';
        $payload['number_of_payments'] = (int) ($charge?->number_of_payments ?? 0);
        $payload['remarks'] = $cashAdvance->remarks;
        $payload['schedules'] = $charge
            ? $projectedSchedules->map(fn ($schedule) => [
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
            'due_date' => optional($schedule->due_date)->format('Y-m-d'),
        ])->values()
            : [];
        $payload['deductions'] = $charge?->deductions?->map(fn ($deduction) => [
            'period' => $deduction->payroll_period ? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period) : '',
            'amount' => (float) $deduction->amount,
            'base_due_amount' => (float) ($deduction->base_due_amount ?? 0),
            'additional_due_amount' => (float) ($deduction->additional_due_amount ?? 0),
            'carryover_amount' => (float) ($deduction->carryover_amount ?? 0),
            'attempted_amount' => (float) ($deduction->attempted_amount ?? $deduction->amount),
            'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
        ])->values() ?? [];
        $payload['histories'] = $charge?->histories?->map(fn ($history) => [
            'action' => $history->action,
            'description' => $history->description,
            'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
            'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
        ])->values() ?? [];

        return $payload;
    }

    /** @param list<string> $baseRelations @return list<string> */
    private function cashAdvanceRelations(array $baseRelations = []): array
    {
        $relations = $baseRelations !== []
            ? $baseRelations
            : [
                'employee',
                'operationsManager',
                'departmentApprover',
                'approvedByEmployee',
                'approvedBy',
                'operationsManagerActionUser.employee',
                'employeeAccountCharge.schedules',
                'employeeAccountCharge.additionalDeductionRequests',
            ];

        if (Schema::hasTable('cash_advance_period_selections')) {
            $relations[] = 'employeeAccountCharge.cashAdvancePeriodSelections';
        }
        if (Schema::hasTable('cash_advance_purposes')) {
            $relations[] = 'configuredPurpose';
        }

        return $relations;
    }

    private function cutoffLabel(mixed $year, mixed $month, mixed $period): string
    {
        if (!is_numeric($year) || !is_numeric($month) || !is_numeric($period)) {
            return '';
        }

        try {
            return str_replace('Cutoff', 'Cut-off', (new PayrollCutoff((int) $year, (int) $month, (int) $period))->label());
        } catch (\InvalidArgumentException) {
            return '';
        }
    }

    private function activePriorValeBalance(CashAdvance $cashAdvance): float
    {
        return round((float) \App\Models\EmployeeAccountCharge::query()
            ->where('employee_id', (int) $cashAdvance->employee_id)
            ->where('source_type', \App\Models\EmployeeAccountCharge::SOURCE_CASH_ADVANCE)
            ->where('source_id', '!=', (int) $cashAdvance->id)
            ->whereIn('status', ['approved', 'active', 'ongoing'])
            ->sum('remaining_balance'), 2);
    }
}
