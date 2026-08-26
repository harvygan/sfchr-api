<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\EmployeeRetentionService;
use App\Services\RetentionWithdrawalPrintService;
use App\Services\Approval\DepartmentApproverResolver;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeRetentionWithdrawalFilingController extends Controller
{
    public function __construct(
        private readonly EmployeeRetentionService $retentionService,
        private readonly RetentionWithdrawalPrintService $printService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:employee retention withdrawal filing')->except(['print']);
        $this->middleware('permission:employee retention withdrawal print')->only(['print']);
    }

    public function index(): View
    {
        return view('pages.employee_page.filling.retention_withdrawal.index', [
            'employee' => $this->currentEmployee(),
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();
        $rows = EmployeeRetentionWithdrawalRequest::query()
            ->with('operationsManager:id,fname,mname,lname')
            ->where('employee_id', (int) $employee->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionWithdrawalRequest $withdrawal) => $this->payload($withdrawal));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $rows = EmployeeModel::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('ecode', 'like', "%{$search}%")
                        ->orWhere('fname', 'like', "%{$search}%")
                        ->orWhere('mname', 'like', "%{$search}%")
                        ->orWhere('lname', 'like', "%{$search}%");
                });
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(100)
            ->get(['id', 'ecode', 'fname', 'mname', 'lname'])
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'text' => trim(($employee->ecode ? $employee->ecode . ' - ' : '') . $employee->full_name),
            ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function activeSetting(): JsonResponse
    {
        $setting = $this->retentionService->activeSetting((int) $this->currentEmployee()->id);
        $setting?->loadMissing('retentionRequest');

        return response()->json([
            'status' => true,
            'data' => [
                'deduction_start_date' => optional($setting?->retentionRequest?->deduction_start_date ?? $setting?->started_at)->format('Y-m-d'),
                'deduction_end_date' => optional($setting?->retentionRequest?->deduction_end_date ?? $setting?->ended_at)->format('Y-m-d'),
                'deduction_start_cutoff' => $this->cutoffLabel($setting?->start_year, $setting?->start_month, $setting?->start_pay_period),
                'deduction_end_cutoff' => $this->cutoffLabel($setting?->end_year, $setting?->end_month, $setting?->end_pay_period),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'gt:0'],
            'withdrawal_type' => ['required', Rule::in([
                EmployeeRetentionWithdrawalRequest::TYPE_CONTINUE_RETENTION,
                EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION,
            ])],
            'effective_retention_end_date' => [
                Rule::requiredIf(($request->input('withdrawal_type') === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION)),
                'nullable',
                'date',
            ],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'request_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        [$manager, $source] = $this->resolveDepartmentApprover($employee, $validated);

        $setting = $this->retentionService->activeSetting((int) $employee->id);
        if (!$setting) {
            throw ValidationException::withMessages([
                'requested_amount' => 'You do not have an active retention setting.',
            ]);
        }
        $setting->loadMissing('retentionRequest');

        $withdrawal = $this->retentionService->createWithdrawalRequest(
            employeeId: (int) $employee->id,
            amount: (float) $validated['requested_amount'],
            reason: $validated['request_reason'] ?? null,
            actorUserId: Auth::id(),
            withdrawalType: $validated['withdrawal_type'],
            operationsManagerEmployeeId: (int) $manager->id,
            effectiveRetentionEndDate: $validated['effective_retention_end_date'] ?? null,
            snapshotDeductionStartDate: optional($setting->retentionRequest?->deduction_start_date ?? $setting->started_at)->format('Y-m-d'),
            snapshotDeductionEndDate: optional($setting->retentionRequest?->deduction_end_date ?? $setting->ended_at)->format('Y-m-d'),
            snapshotStartYear: $setting->start_year,
            snapshotStartMonth: $setting->start_month,
            snapshotStartPayPeriod: $setting->start_pay_period,
            snapshotEndYear: $setting->end_year,
            snapshotEndMonth: $setting->end_month,
            snapshotEndPayPeriod: $setting->end_pay_period
        );
        $withdrawal->forceFill([
            'department_approver_employee_id' => (int) $manager->id,
            'department_approver_source' => $source,
        ])->save();

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request submitted for Department approval.',
            'data' => $this->payload($withdrawal->loadMissing('operationsManager')),
        ]);
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve($employee, 'retention_withdrawal', now()->toDateString());
        if ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
            if ($resolution->fallbackCandidates === []) {
                throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
            }
            try {
                $candidate = $this->departmentApproverResolver->validateManualSelection($employee, 'retention_withdrawal', now()->toDateString(), null, (int) ($validated['department_approver_employee_id'] ?? 0));
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
            }
            return [$candidate, DepartmentApproverResolver::SOURCE_MANUAL];
        }
        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
        }
        return [$resolution->approver, $resolution->approverType];
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();
        $withdrawal = EmployeeRetentionWithdrawalRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->whereKey($id)
            ->firstOrFail();

        return view('pages.print.retention_withdrawal_print', $this->printService->buildPrintablePayload($withdrawal));
    }

    private function payload(EmployeeRetentionWithdrawalRequest $withdrawal): array
    {
        return [
            'id' => (int) $withdrawal->id,
            'requested_amount' => (float) $withdrawal->requested_amount,
            'withdrawal_type' => $withdrawal->withdrawal_type,
            'operations_manager' => $withdrawal->operationsManager?->full_name ?? '',
            'operations_manager_status' => $withdrawal->operations_manager_status,
            'status' => $withdrawal->status,
            'created_at' => optional($withdrawal->created_at)->format('Y-m-d H:i:s'),
        ];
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

    private function cutoffLabel(mixed $year, mixed $month, mixed $period): string
    {
        if (!$year || !$month || !in_array((int) $period, [1, 2], true)) {
            return '';
        }

        return (new PayrollCutoff((int) $year, (int) $month, (int) $period))->label();
    }
}
