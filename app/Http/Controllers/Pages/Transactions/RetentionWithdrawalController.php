<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\EmployeeRetentionService;
use App\Services\RetentionWithdrawalPrintService;
use App\Services\RetentionScheduleCalculator;
use App\Support\OrganizationFilterOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RetentionWithdrawalController extends Controller
{
    public function __construct(
        private readonly EmployeeRetentionService $retentionService,
        private readonly RetentionWithdrawalPrintService $printService,
        private readonly RetentionScheduleCalculator $scheduleCalculator
    ) {
        $this->middleware('permission:transaction retention withdrawals')->only(['index', 'list', 'show']);
        $this->middleware('permission:transaction retention withdrawals approve')->only(['approve']);
        $this->middleware('permission:transaction retention withdrawals reject')->only(['reject']);
        $this->middleware('permission:transaction retention withdrawals release')->only(['release']);
        $this->middleware('permission:retention withdrawal print')->only(['print']);
        $this->middleware('permission:retention withdrawal print settings manage')->only(['printSettings', 'savePrintSettings']);
    }

    public function index(): View
    {
        return view('pages.transaction.retention_withdrawals', OrganizationFilterOptions::viewData());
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

        $query = OrganizationFilterOptions::applyToEmployeeRelation(EmployeeRetentionWithdrawalRequest::query()
            ->with([
                'employee:id,ecode,fname,mname,lname',
                'retentionSetting.retentionRequest',
                'retentionSetting.withdrawalRequests',
            ])
            ->where(function ($query) {
                $query->whereNull('operations_manager_employee_id')
                    ->orWhere('operations_manager_status', EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_APPROVED)
                    ->orWhere('status', '!=', EmployeeRetentionWithdrawalRequest::STATUS_PENDING);
            })
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->when(!empty($validated['date_from']), function ($query) use ($validated) {
                $query->whereDate('created_at', '>=', $validated['date_from']);
            })
            ->when(!empty($validated['date_to']), function ($query) use ($validated) {
                $query->whereDate('created_at', '<=', $validated['date_to']);
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->whereHas('employee', function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('ecode', 'like', "%{$keyword}%")
                        ->orWhere('fname', 'like', "%{$keyword}%")
                        ->orWhere('mname', 'like', "%{$keyword}%")
                        ->orWhere('lname', 'like', "%{$keyword}%");
                });
            })
            ->orderByDesc('id'), $validated);

        $rows = $query->get()->map(fn (EmployeeRetentionWithdrawalRequest $request) => $this->payload($request));

        return response()->json([
            'status' => true,
            'summary' => [
                'pending' => EmployeeRetentionWithdrawalRequest::where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)->count(),
                'approved' => EmployeeRetentionWithdrawalRequest::where('status', EmployeeRetentionWithdrawalRequest::STATUS_APPROVED)->count(),
                'released' => EmployeeRetentionWithdrawalRequest::where('status', EmployeeRetentionWithdrawalRequest::STATUS_RELEASED)->count(),
                'withdrawn' => abs((float) EmployeeRetentionTransaction::where('transaction_type', EmployeeRetentionTransaction::TYPE_WITHDRAWAL)->sum('amount')),
            ],
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $request = EmployeeRetentionWithdrawalRequest::query()
            ->with([
                'employee.branchDetail',
                'employee.department',
                'transactions',
                'approver',
                'releaser',
                'departmentApprover',
                'operationsManager',
                'retentionSetting.retentionRequest.periodSelections',
                'retentionSetting.periodSelections',
                'retentionSetting.schedules',
            ])
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $this->payload($request, true),
        ]);
    }

    public function approve(int $id): JsonResponse
    {
        $request = EmployeeRetentionWithdrawalRequest::query()->findOrFail($id);
        $this->retentionService->approveWithdrawalRequest($request, Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request approved successfully.',
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $withdrawal = EmployeeRetentionWithdrawalRequest::query()->findOrFail($id);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->retentionService->rejectWithdrawalRequest($withdrawal, $validated['rejection_reason'], Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request disapproved successfully.',
        ]);
    }

    public function release(int $id): JsonResponse
    {
        $request = EmployeeRetentionWithdrawalRequest::query()->findOrFail($id);
        $this->retentionService->releaseWithdrawalRequest($request, Auth::id());

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request marked as released successfully.',
        ]);
    }

    public function print(int $id): View
    {
        return view('pages.print.retention_withdrawal_print', $this->printService->buildPrintablePayload(
            EmployeeRetentionWithdrawalRequest::query()->findOrFail($id)
        ));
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
            'message' => 'Retention withdrawal print settings saved.',
            'settings' => $this->printService->saveSettings($validated, Auth::id()),
        ]);
    }

    private function payload(EmployeeRetentionWithdrawalRequest $request, bool $withDetails = false): array
    {
        $employee = $request->employee;

        $payload = [
            'id' => (int) $request->id,
            'employee_id' => (int) $request->employee_id,
            'employee_code' => $employee?->ecode ?? '',
            'employee_name' => $employee?->full_name ?? '',
            'requested_amount' => (float) $request->requested_amount,
            'current_balance_at_request' => (float) $request->current_balance_at_request,
            'selected_retention_balance' => (float) $request->current_balance_at_request,
            'balance_after_approval' => max(0, round(
                (float) $request->current_balance_at_request - (float) $request->requested_amount,
                2
            )),
            'current_balance' => $this->retentionService->currentBalance((int) $request->employee_id),
            'source_balance' => $request->retentionSetting
                ? $this->retentionService->sourceBalance($request->retentionSetting)
                : (float) $request->current_balance_at_request,
            'source_status' => $request->retentionSetting
                ? ($this->retentionService->isExplicitlyEnded($request->retentionSetting)
                    ? \App\Models\EmployeeRetentionSetting::STATUS_ENDED
                    : $request->retentionSetting->status)
                : null,
            'explicitly_ended' => $request->retentionSetting
                ? $this->retentionService->isExplicitlyEnded($request->retentionSetting)
                : false,
            'status' => $request->status,
            'request_reason' => $request->request_reason,
            'rejection_reason' => $request->rejection_reason,
            'withdrawal_type' => $request->withdrawal_type,
            'operations_manager_status' => $request->operations_manager_status,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'approved_at' => optional($request->approved_at)->format('Y-m-d H:i:s'),
            'released_at' => optional($request->released_at)->format('Y-m-d H:i:s'),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['department'] = $employee?->department?->name ?? '';
        $payload['branch'] = $employee?->branchDetail?->name ?? '';
        $payload['approved_by'] = $request->approver?->fullname ?? $request->approver?->username ?? '';
        $payload['department_approver_name'] = $request->departmentApprover?->full_name
            ?? $request->operationsManager?->full_name
            ?? '';
        $payload['department_approver_status'] = $request->operations_manager_status;
        $payload['released_by'] = $request->releaser?->fullname ?? $request->releaser?->username ?? '';
        $payload['retention'] = $this->retentionDetails($request);
        $payload['effective_retention_end_date'] = optional($request->effective_retention_end_date)->format('Y-m-d');
        $payload['transactions'] = EmployeeRetentionTransaction::query()
            ->where('employee_id', (int) $request->employee_id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (EmployeeRetentionTransaction $transaction) => [
                'created_at' => optional($transaction->created_at)->format('Y-m-d H:i:s'),
                'transaction_type' => $transaction->transaction_type,
                'amount' => (float) $transaction->amount,
                'running_balance' => (float) $transaction->running_balance,
                'remarks' => $transaction->remarks,
            ]);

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
}
