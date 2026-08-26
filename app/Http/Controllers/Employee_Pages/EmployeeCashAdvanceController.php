<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\EmployeeModel;
use App\Models\EmployeeAccountCharge;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\EmployeeAccountChargeService;
use App\Services\CashAdvancePrintService;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeCashAdvanceController extends Controller
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly CashAdvancePrintService $printService,
        private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:view employee cash advance');
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();

        return view('pages.employee_page.filling.cash_advance.index', [
            'canFileCashAdvance' => $this->isRegularEmployee($employee)
                && (Auth::user()?->can('employee cash advance filing') ?? false),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        $rows = CashAdvance::query()
            ->with(['employeeAccountCharge.schedules', 'employeeAccountCharge.deductions.schedule', 'employeeAccountCharge.additionalDeductionRequests', 'operationsManager', 'approvedByEmployee'])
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

        return response()->json([
            'status' => true,
            'message' => 'Cash advance request form is available.',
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

        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:1'],
            'purpose' => ['required', 'string', 'max:4000'],
            'preferred_terms' => ['nullable', 'string', 'max:255'],
            'authorized_for_deduction' => ['accepted'],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'employee_signature' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $resolution = $this->departmentApproverResolver->resolve($employee, 'cash_advance', now()->toDateString());
        if ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
            if ($resolution->fallbackCandidates === []) {
                throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
            }
            try {
                $approver = $this->departmentApproverResolver->validateManualSelection($employee, 'cash_advance', now()->toDateString(), null, (int) ($validated['department_approver_employee_id'] ?? 0));
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
            }
            $source = DepartmentApproverResolver::SOURCE_MANUAL;
        } else {
            $approver = $resolution->approver;
            $source = $resolution->approverType;
        }
        if (! $approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
        }

        $signaturePath = $request->file('employee_signature')?->store('cash-advance-signatures', 'public');

        $cashAdvance = CashAdvance::create([
            'employee_id' => (int) $employee->id,
            'requested_amount' => round((float) $validated['requested_amount'], 2),
            'purpose' => trim($validated['purpose']),
            'preferred_terms' => $validated['preferred_terms'] ?? null,
            'requested_at' => now(),
            'authorized_for_deduction' => true,
            'authorized_at' => now(),
            'authorized_by_user_id' => Auth::id(),
            'requires_manager_approval' => true,
            'operations_manager_employee_id' => null,
            'department_approver_employee_id' => $approver->id,
            'department_approver_source' => $source,
            'workflow_version' => 'department_head_substitute_v1',
            'approved_by_employee_id' => null,
            'operations_manager_status' => CashAdvance::MANAGER_STATUS_PENDING,
            'employee_signature_path' => $signaturePath,
            'status' => CashAdvance::STATUS_PENDING,
        ]);

        $this->accountChargeService->writeHistory(
            charge: null,
            cashAdvance: $cashAdvance,
            action: 'cash_advance_submitted',
            description: sprintf(
                'Submitted cash advance request: cash_advance_id=%d, employee_id=%d, requested_amount=%s.',
                (int) $cashAdvance->id,
                (int) $employee->id,
                number_format((float) $cashAdvance->requested_amount, 2, '.', '')
            ),
            oldValues: null,
            newValues: $cashAdvance->toArray(),
            actorUserId: Auth::id()
        );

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

        return response()->json([
            'status' => true,
            'message' => 'Cash advance request submitted successfully.',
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
            'requested_effective_date' => ['required', 'date'],
            'authorization_confirmed' => ['accepted'],
            'employee_reason' => ['required', 'string', 'max:4000'],
        ]);
        $charge = EmployeeAccountCharge::query()->whereKey($id)->firstOrFail();
        $created = $this->additionalDeductionService->request($charge, (int) $employee->id, $validated);
        return response()->json(['status' => true, 'message' => 'Additional deduction request submitted.', 'data' => $created]);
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
            ->with([
                'employeeAccountCharge.deduction',
                'employeeAccountCharge.schedules',
                'employeeAccountCharge.deductions.schedule',
                'employeeAccountCharge.additionalDeductionRequests',
                'employeeAccountCharge.histories.actorUser',
                'operationsManager',
                'approvedByEmployee',
            ])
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

    private function cashAdvancePayload(CashAdvance $cashAdvance, bool $withDetails = false): array
    {
        $charge = $cashAdvance->employeeAccountCharge;

        $payload = [
            'id' => (int) $cashAdvance->id,
            'requested_amount' => (float) $cashAdvance->requested_amount,
            'approved_amount' => (float) ($cashAdvance->approved_amount ?? 0),
            'purpose' => $cashAdvance->purpose,
            'preferred_terms' => $cashAdvance->preferred_terms,
            'requested_at' => optional($cashAdvance->requested_at)->format('Y-m-d H:i:s'),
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
            'deduction_interval_days' => (int) ($charge?->deduction_interval_days ?? 0),
            'deduction_frequency' => $charge?->resolvedDeductionFrequency(),
            'deduction_frequency_label' => $charge?->deductionFrequencyLabel() ?? 'Legacy',
            'effective_recurring_deduction' => round((float) ($charge?->deduction_per_payroll ?? 0) + (float) ($charge?->additional_recurring_deduction ?? 0), 2),
            'additional_deduction_effective_date' => optional($charge?->additional_deduction_effective_date)->format('Y-m-d'),
            'projected_remaining_payment_count' => $charge?->schedules?->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->count() ?? 0,
            'projected_completion_date' => optional($charge?->schedules?->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->sortByDesc('scheduled_deduction_date')->first()?->scheduled_deduction_date)->format('Y-m-d'),
            'pending_additional_deduction_request' => (bool) $charge?->additionalDeductionRequests?->contains('status', 'pending'),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedule'] = $charge?->schedules
            ? $charge->schedules->map(fn ($schedule) => [
                'id' => (int) $schedule->id,
                'period' => $schedule->scheduled_deduction_date
                    ? $schedule->scheduled_deduction_date->format('Y-m-d')
                    : ($schedule->payroll_period ? sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period) : ''),
                'scheduled_date' => optional($schedule->scheduled_deduction_date)->format('Y-m-d'),
                'payroll_cutoff_label' => $schedule->scheduled_deduction_date
                    ? ($schedule->scheduled_deduction_date->isLastOfMonth() ? 'Month-End Payroll' : '15th Payroll')
                    : '',
                'installment_sequence' => $schedule->installment_sequence !== null ? (int) $schedule->installment_sequence + 1 : null,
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
            'status' => $item->status, 'employee_reason' => $item->employee_reason, 'rejection_reason' => $item->rejection_reason, 'reviewer_remarks' => $item->reviewer_remarks,
            'reviewed_at' => optional($item->reviewed_at)->format('Y-m-d H:i:s'),
        ])->values()->all() ?? [];

        return $payload;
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
