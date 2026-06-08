<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\CashAdvance;
use App\Models\DeductionModel;
use App\Models\EmployeeModel;
use App\Services\EmployeeAccountChargeService;
use App\Services\CashAdvancePrintService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashAdvanceController extends Controller
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly CashAdvancePrintService $printService
    ) {
        $this->middleware('permission:transaction cash advance')->only(['index', 'list', 'show', 'schedule', 'history', 'employees', 'deductions']);
        $this->middleware('permission:transaction cash advance approve')->only(['approve']);
        $this->middleware('permission:transaction cash advance reject')->only(['reject']);
        $this->middleware('permission:cash advance print')->only(['print']);
        $this->middleware('permission:cash advance print settings manage')->only(['printSettings', 'savePrintSettings']);
    }

    public function index(): View
    {
        return view('pages.transaction.cash_advance');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'employee' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));

        $rows = CashAdvance::query()
            ->with(['employee', 'operationsManager', 'approvedByEmployee', 'employeeAccountCharge'])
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
            ->orderByDesc('id')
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
            ->with([
                'employee.branchDetail',
                'employee.department',
                'employeeAccountCharge.deduction',
                'employeeAccountCharge.schedules',
                'employeeAccountCharge.deductions',
                'employeeAccountCharge.histories.actorUser',
                'operationsManager',
                'approvedByEmployee',
                'operationsManagerActionUser',
            ])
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

    public function approve(Request $request, int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()->with('employee')->findOrFail($id);

        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'min:1'],
            'deduction_per_payroll' => ['required', 'numeric', 'min:1'],
            'number_of_payments' => ['required', 'integer', 'min:1'],
            'start_month' => ['required', 'integer', 'between:1,12'],
            'start_year' => ['required', 'integer', 'between:2000,2100'],
            'start_pay_period' => ['required', 'integer', 'in:1,2'],
            'deduction_id' => ['nullable', 'integer', 'exists:deduction,id'],
            'remarks' => ['nullable', 'string', 'max:4000'],
        ]);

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

    public function reject(Request $request, int $id): JsonResponse
    {
        $cashAdvance = CashAdvance::query()->findOrFail($id);

        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:4000'],
        ]);

        $this->accountChargeService->rejectCashAdvance($cashAdvance, $validated['rejected_reason'], Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Cash advance request rejected successfully.',
        ]);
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
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Vale print settings saved successfully.',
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
                    'period' => sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period),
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

        $payload = [
            'id' => (int) $cashAdvance->id,
            'employee_id' => (int) $cashAdvance->employee_id,
            'employee_name' => $employee?->full_name ?? '',
            'employee_code' => $employee?->ecode ?? '',
            'requested_amount' => (float) $cashAdvance->requested_amount,
            'approved_amount' => (float) ($cashAdvance->approved_amount ?? 0),
            'purpose' => $cashAdvance->purpose,
            'preferred_terms' => $cashAdvance->preferred_terms,
            'authorized_for_deduction' => (bool) $cashAdvance->authorized_for_deduction,
            'authorized_at' => optional($cashAdvance->authorized_at)->format('Y-m-d H:i:s'),
            'requested_at' => optional($cashAdvance->requested_at)->format('Y-m-d H:i:s'),
            'status' => $cashAdvance->status,
            'remaining_balance' => (float) ($charge?->remaining_balance ?? 0),
            'paid_amount' => (float) ($charge?->paid_amount ?? 0),
            'rejected_reason' => $cashAdvance->rejected_reason,
            'existing_balance_amount' => (float) ($cashAdvance->existing_balance_amount ?? $this->activePriorValeBalance($cashAdvance)),
            'operations_manager_status' => $cashAdvance->operations_manager_status,
            'operations_manager_name' => $cashAdvance->operationsManager?->full_name ?? '',
            'checked_by_name' => $cashAdvance->operationsManager?->full_name ?? '',
            'approved_by_employee_name' => $cashAdvance->approvedByEmployee?->full_name ?? '',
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
        $payload['number_of_payments'] = (int) ($charge?->number_of_payments ?? 0);
        $payload['remarks'] = $cashAdvance->remarks;
        $payload['schedules'] = $charge?->schedules?->map(fn ($schedule) => [
            'period' => sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period),
            'scheduled_amount' => (float) $schedule->scheduled_amount,
            'deducted_amount' => (float) $schedule->deducted_amount,
            'remaining_after' => (float) $schedule->remaining_after,
            'status' => $schedule->status,
            'due_date' => optional($schedule->due_date)->format('Y-m-d'),
        ])->values() ?? [];
        $payload['deductions'] = $charge?->deductions?->map(fn ($deduction) => [
            'period' => sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
            'amount' => (float) $deduction->amount,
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
