<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\EmployeeRetentionService;
use App\Services\RetentionWithdrawalPrintService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\RetentionScheduleCalculator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class EmployeeRetentionWithdrawalFilingController extends Controller
{
    public function __construct(
        private readonly EmployeeRetentionService $retentionService,
        private readonly RetentionWithdrawalPrintService $printService,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
        private readonly RetentionScheduleCalculator $scheduleCalculator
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
            ->with([
                'departmentApprover:id,fname,mname,lname',
                'operationsManager:id,fname,mname,lname',
            ])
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
        $employee = $this->currentEmployee();
        $settings = $this->retentionService->activeSettings((int) $employee->id);
        $settings->loadMissing([
            'retentionRequest.periodSelections',
            'periodSelections',
            'transactions',
        ]);
        $options = $this->retentionOptions($settings, (int) $employee->id);

        return response()->json([
            'status' => true,
            'data' => [
                'available_balance' => $this->retentionService->currentBalance((int) $employee->id),
                'default_setting_id' => $options[0]['id'] ?? null,
                'settings' => $options,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'gt:0'],
            'retention_setting_id' => ['required', 'integer'],
            'withdrawal_type' => ['required', 'in:continue_retention,end_retention'],
            'effective_retention_end_date' => ['nullable', 'date', 'required_if:withdrawal_type,end_retention'],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'request_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $setting = EmployeeRetentionSetting::query()
            ->whereKey((int) $validated['retention_setting_id'])
            ->where('employee_id', (int) $employee->id)
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->with(['retentionRequest', 'periodSelections', 'schedules'])
            ->first();

        if (!$setting) {
            throw ValidationException::withMessages([
                'retention_setting_id' => 'Please select an active retention to withdraw from.',
            ]);
        }

        if ($validated['withdrawal_type'] === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION) {
            $coverageType = $this->retentionCoverageType($setting);
            $allowedEndDates = collect($this->retentionEndPeriodOptions($setting, $coverageType))
                ->pluck('value')
                ->all();

            if (!in_array($validated['effective_retention_end_date'] ?? null, $allowedEndDates, true)) {
                throw ValidationException::withMessages([
                    'effective_retention_end_date' => 'Choose an end date from the selected retention schedule.',
                ]);
            }
        }

        [$manager, $source] = $this->resolveDepartmentApprover($employee, $validated);

        $withdrawal = $this->retentionService->createWithdrawalRequest(
            employeeId: (int) $employee->id,
            amount: (float) $validated['requested_amount'],
            reason: $validated['request_reason'] ?? null,
            actorUserId: Auth::id(),
            withdrawalType: $validated['withdrawal_type'],
            operationsManagerEmployeeId: (int) $manager->id,
            effectiveRetentionEndDate: $validated['withdrawal_type'] === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION
                ? ($validated['effective_retention_end_date'] ?? null)
                : null,
            snapshotDeductionStartDate: optional($setting->retentionRequest?->deduction_start_date ?? $setting->started_at)->format('Y-m-d'),
            snapshotDeductionEndDate: optional($setting->retentionRequest?->deduction_end_date ?? $setting->ended_at)->format('Y-m-d'),
            snapshotStartYear: $setting->start_year,
            snapshotStartMonth: $setting->start_month,
            snapshotStartPayPeriod: $setting->start_pay_period,
            snapshotEndYear: $setting->end_year,
            snapshotEndMonth: $setting->end_month,
            snapshotEndPayPeriod: $setting->end_pay_period,
            retentionSettingId: (int) $setting->id
        );
        $withdrawal->forceFill([
            'department_approver_employee_id' => (int) $manager->id,
            'department_approver_source' => $source,
        ])->save();

        return response()->json([
            'status' => true,
            'message' => 'Retention withdrawal request submitted for Department approval.',
            'data' => $this->payload($withdrawal->loadMissing(['departmentApprover', 'operationsManager'])),
        ]);
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve($employee, 'retention_withdrawal', now()->toDateString());
        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.']);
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
            'retention_setting_id' => $withdrawal->retention_setting_id ? (int) $withdrawal->retention_setting_id : null,
            'requested_amount' => (float) $withdrawal->requested_amount,
            'withdrawal_type' => $withdrawal->withdrawal_type,
            'department_approver' => $withdrawal->departmentApprover?->full_name ?? $withdrawal->operationsManager?->full_name ?? '',
            'department_approver_status' => $withdrawal->operations_manager_status,
            'status' => $withdrawal->status,
            'created_at' => optional($withdrawal->created_at)->format('Y-m-d H:i:s'),
        ];
    }

    private function retentionOptions($settings, int $employeeId): array
    {
        $globalBalance = $this->retentionService->currentBalance($employeeId);
        $singleSetting = $settings->count() === 1;

        return $settings->map(function (EmployeeRetentionSetting $setting) use ($globalBalance, $singleSetting): array {
            $request = $setting->retentionRequest;
            $coverageType = $this->retentionCoverageType($setting);
            $periodSelections = $setting->periodSelections->isNotEmpty()
                ? $setting->periodSelections
                : ($request?->periodSelections ?? collect());
            $selectedPeriods = $this->scheduleCalculator->selectedPeriodLabels(
                $periodSelections,
                $coverageType,
                $setting->deduction_frequency
            );
            $schedules = $setting->schedules->sortBy('installment_sequence')->values();
            $firstSchedule = $schedules->first();
            $lastSchedule = $schedules->last();
            $deductionStart = $firstSchedule
                ? $this->schedulePeriodLabel($firstSchedule, $coverageType)
                : $this->settingPeriodLabel($setting->start_year, $setting->start_month, $setting->start_pay_period, $setting->deduction_start_date, $coverageType);
            $deductionEnd = $lastSchedule
                ? $this->schedulePeriodLabel($lastSchedule, $coverageType)
                : $this->settingPeriodLabel($setting->end_year, $setting->end_month, $setting->end_pay_period, $setting->ended_at, $coverageType);
            $balance = round((float) $setting->transactions->sum('amount'), 2);
            if ($balance <= 0 && $singleSetting) {
                $balance = $globalBalance;
            }
            $deductionMethod = $setting->deduction_method ?: $setting->deduction_type;
            $deductionLabel = $deductionMethod === EmployeeRetentionRequest::TYPE_PERCENTAGE
                ? number_format((float) $setting->deduction_percentage, 2) . '% of Gross Income'
                : 'PHP ' . number_format((float) $setting->deduction_amount, 2);
            $reference = $request?->reference_no ?: 'Retention #' . $setting->id;

            return [
                'id' => (int) $setting->id,
                'reference_no' => $reference,
                'label' => $reference . ' — ' . $deductionLabel,
                'deduction_label' => $deductionLabel,
                'coverage_type' => $coverageType,
                'coverage_label' => $this->scheduleCalculator->coverageLabel($coverageType),
                'selected_periods' => $selectedPeriods,
                'deduction_period_label' => $this->periodSelectionLabel($selectedPeriods, $coverageType),
                'deduction_start_label' => $deductionStart,
                'deduction_end_label' => $deductionEnd,
                'end_period_options' => $this->retentionEndPeriodOptions($setting, $coverageType),
                'balance' => max(0, $balance),
            ];
        })->values()->all();
    }

    private function retentionCoverageType(EmployeeRetentionSetting $setting): string
    {
        $request = $setting->retentionRequest;

        return (string) ($request?->payroll_coverage_type
            ?: ($setting->payroll_coverage_type ?: ($setting->deduction_frequency === 'weekly' ? 'weekly' : 'cutoff')));
    }

    private function retentionEndPeriodOptions(EmployeeRetentionSetting $setting, string $coverageType): array
    {
        $schedules = $setting->relationLoaded('schedules')
            ? $setting->schedules->sortBy('installment_sequence')->values()
            : $setting->schedules()->orderBy('installment_sequence')->get();

        $options = $schedules
            ->map(function ($schedule) use ($coverageType): ?array {
                $scheduleCoverage = (string) ($schedule->payroll_coverage_type ?: $coverageType);
                $year = (int) $schedule->payroll_year;
                $month = (int) $schedule->payroll_month;
                $period = (int) $schedule->payroll_period;
                $value = $this->retentionPeriodDate($year, $month, $period, $scheduleCoverage);

                if (!$value) {
                    return null;
                }

                return [
                    'value' => $value,
                    'label' => $this->scheduleCalculator->periodLabel($year, $month, $period, $scheduleCoverage),
                    'coverage_label' => $this->scheduleCalculator->coverageLabel($scheduleCoverage),
                ];
            })
            ->filter()
            ->unique('value')
            ->values();

        $today = now()->toDateString();
        $futureOptions = $options->filter(fn (array $option): bool => $option['value'] >= $today)->values();

        return ($futureOptions->isNotEmpty() ? $futureOptions : $options->slice(-1)->values())->all();
    }

    private function retentionPeriodDate(int $year, int $month, int $period, string $coverageType): ?string
    {
        if ($year < 2000 || $month < 1 || $month > 12) {
            return null;
        }

        try {
            $date = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));

            if ($coverageType === 'weekly') {
                $week = $period - 3;
                if ($week < 1 || $week > 5) {
                    return null;
                }

                $day = $week === 5 ? (int) $date->format('t') : min($week * 7, (int) $date->format('t'));

                return $date->setDate($year, $month, $day)->format('Y-m-d');
            }

            if ($coverageType === 'whole_month') {
                return $date->modify('last day of this month')->format('Y-m-d');
            }

            if (!in_array($period, [1, 2], true)) {
                return null;
            }

            return ($period === 1 ? $date->setDate($year, $month, 15) : $date->modify('last day of this month'))
                ->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function schedulePeriodLabel(object $schedule, string $fallbackCoverage): string
    {
        return $this->settingPeriodLabel(
            $schedule->payroll_year,
            $schedule->payroll_month,
            $schedule->payroll_period,
            null,
            $schedule->payroll_coverage_type ?: $fallbackCoverage
        );
    }

    private function settingPeriodLabel($year, $month, $period, $legacyDate, string $coverageType): string
    {
        if ($year && $month && $period) {
            return $this->scheduleCalculator->periodLabel((int) $year, (int) $month, (int) $period, $coverageType);
        }

        return optional($legacyDate)->format('Y-m-d') ?: '';
    }

    private function periodSelectionLabel(array $selectedPeriods, string $coverageType): string
    {
        if ($coverageType === 'whole_month') {
            return '15th & 30th of the Month';
        }

        return implode(', ', $selectedPeriods);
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
