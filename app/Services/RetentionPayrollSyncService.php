<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionPeriodSelection;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionSchedule;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use App\ValueObjects\WholeMonthPayrollPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RetentionPayrollSyncService
{
    public function __construct(
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
        private readonly RetentionScheduleCalculator $scheduleCalculator
    ) {
    }

    public function createActiveSettingFromApprovedRequest(
        EmployeeRetentionRequest $request,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionSetting {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $actorUserId, $ipAddress, $userAgent) {
            $lockedRequest = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== EmployeeRetentionRequest::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'status' => 'Only approved retention requests can be synced to payroll.',
                ]);
            }

            if ($lockedRequest->approved_setting_id) {
                $existingSetting = EmployeeRetentionSetting::query()
                    ->whereKey($lockedRequest->approved_setting_id)
                    ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
                    ->first();

                if ($existingSetting) {
                    return $existingSetting;
                }

                throw ValidationException::withMessages([
                    'payroll_setting' => 'This retention request is already linked to a non-active payroll setting.',
                ]);
            }

            $method = (string) ($lockedRequest->deduction_method ?: $lockedRequest->deduction_type);
            $frequency = $this->cutoffSchedule->normalizeFrequency((string) $lockedRequest->deduction_frequency);
            $coverageType = (string) ($lockedRequest->payroll_coverage_type ?: ($frequency === PayrollDeductionScheduleService::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff'));
            $selectedWeeks = $coverageType === 'weekly' ? $this->selectedWeeklyPeriods($lockedRequest) : null;
            $filingStart = null;
            if ($lockedRequest->start_year && $lockedRequest->start_month && $lockedRequest->start_pay_period) {
                $filingStart = $coverageType === 'weekly'
                    ? new WeeklyPayrollPeriod((int) $lockedRequest->start_year, (int) $lockedRequest->start_month, max(1, (int) $lockedRequest->start_pay_period - 3))
                    : ($coverageType === 'whole_month'
                        ? new WholeMonthPayrollPeriod((int) $lockedRequest->start_year, (int) $lockedRequest->start_month)
                    : new PayrollCutoff((int) $lockedRequest->start_year, (int) $lockedRequest->start_month, (int) $lockedRequest->start_pay_period));
            }
            $manualStart = $lockedRequest->start_period_mode === 'manual' && $filingStart !== null;
            if ($coverageType === 'whole_month') {
                $start = $manualStart
                    ? $filingStart
                    : $this->cutoffSchedule->resolveNextAvailableWholeMonthForEmployee((int) $lockedRequest->employee_id);
                $end = new WholeMonthPayrollPeriod((int) $lockedRequest->end_year, (int) $lockedRequest->end_month);
                $scheduleRows = $this->scheduleCalculator->scheduleWholeMonth(
                    $start,
                    $end,
                    $method === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $lockedRequest->deduction_amount : null,
                );
                $startPeriod = 3;
                $endPeriod = 3;
            } elseif ($coverageType === 'weekly') {
                $start = $manualStart
                    ? $filingStart
                    : $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee((int) $lockedRequest->employee_id, null, $filingStart, $selectedWeeks);
                $end = new WeeklyPayrollPeriod((int) $lockedRequest->end_year, (int) $lockedRequest->end_month, max(1, (int) $lockedRequest->end_pay_period - 3));
                $scheduleRows = $this->scheduleCalculator->scheduleWeekly(
                    $start,
                    $end,
                    $method === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $lockedRequest->deduction_amount : null,
                    $selectedWeeks
                );
                $startPeriod = $start->period + 3;
                $endPeriod = $end->period + 3;
            } else {
                $start = $manualStart
                    ? $filingStart
                    : $this->cutoffSchedule->resolveNextAvailableForEmployee(
                        (int) $lockedRequest->employee_id,
                        $frequency,
                        null,
                        $filingStart
                    );
                $end = new PayrollCutoff((int) $lockedRequest->end_year, (int) $lockedRequest->end_month, (int) $lockedRequest->end_pay_period);
                $scheduleRows = $this->scheduleCalculator->schedule(
                    $start,
                    $end,
                    $frequency,
                    $method === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $lockedRequest->deduction_amount : null
                );
                $startPeriod = $start->cutoff;
                $endPeriod = $end->cutoff;
            }
            $total = $method === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT
                ? round(array_sum(array_map(static fn (array $row): float => (float) ($row['amount'] ?? 0), $scheduleRows)), 2)
                : null;

            $lockedRequest->update([
                'start_year' => $start->year,
                'start_month' => $start->month,
                'start_pay_period' => $startPeriod,
                'scheduled_installment_count' => count($scheduleRows),
                'total_amount' => $total,
            ]);

            $setting = EmployeeRetentionSetting::create($this->filterExistingColumns('employee_retention_settings', [
                'employee_id' => (int) $lockedRequest->employee_id,
                'retention_request_id' => (int) $lockedRequest->id,
                'deduction_amount' => round((float) $lockedRequest->deduction_amount, 2),
                'deduction_percentage' => $lockedRequest->deduction_percentage,
                'deduction_frequency' => $lockedRequest->deduction_frequency ?: 'semi_monthly',
                'deduction_start_date' => null,
                'deduction_type' => $lockedRequest->deduction_type,
                'deduction_method' => $method,
                'payroll_coverage_type' => $coverageType,
                'policy_branch_id' => $lockedRequest->policy_branch_id,
                'policy_department_id' => $lockedRequest->policy_department_id,
                'policy_minimum_percentage' => $lockedRequest->policy_minimum_percentage,
                'policy_source' => $lockedRequest->policy_source,
                'policy_id' => $lockedRequest->policy_id,
                'start_year' => $start->year,
                'start_month' => $start->month,
                'start_pay_period' => $startPeriod,
                'end_year' => $end->year,
                'end_month' => $end->month,
                'end_pay_period' => $endPeriod,
                'status' => EmployeeRetentionSetting::STATUS_ACTIVE,
                'started_at' => now(),
                'ended_at' => null,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]));

            $this->linkWeeklyPeriodSelections($lockedRequest, $setting, $selectedWeeks);

            foreach ($scheduleRows as $row) {
                EmployeeRetentionSchedule::create($this->filterExistingColumns('employee_retention_schedules', [
                    'employee_retention_setting_id' => (int) $setting->id,
                    'employee_retention_request_id' => (int) $lockedRequest->id,
                    'installment_sequence' => (int) $row['installment'],
                    'payroll_year' => (int) $row['year'],
                    'payroll_month' => (int) $row['month'],
                    'payroll_period' => (int) $row['cutoff'],
                    'payroll_coverage_type' => $coverageType,
                    'deduction_method' => $method,
                    'scheduled_amount' => $row['amount'],
                    'deducted_amount' => 0,
                    'status' => EmployeeRetentionSchedule::STATUS_PENDING,
                ]));
            }

            $old = $lockedRequest->getOriginal();
            $lockedRequest->update([
                'approved_setting_id' => (int) $setting->id,
                'activation_at' => now(),
            ]);

            $this->writeHistory(
                request: $lockedRequest->fresh(),
                action: 'synced_to_payroll',
                description: sprintf(
                    'Created active payroll retention setting: request_id=%d, setting_id=%d, deduction_amount=%s.',
                    (int) $lockedRequest->id,
                    (int) $setting->id,
                    number_format((float) $setting->deduction_amount, 2, '.', '')
                ),
                oldValues: $old,
                newValues: $lockedRequest->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $setting->fresh(['retentionRequest', 'schedules']);
        });
    }

    public function cancelPayrollSettingForRequest(
        EmployeeRetentionRequest $request,
        ?int $actorUserId = null,
        ?string $reason = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        $actorUserId ??= Auth::id();

        DB::transaction(function () use ($request, $actorUserId, $reason, $ipAddress, $userAgent) {
            $lockedRequest = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedRequest->approved_setting_id) {
                return;
            }

            $setting = EmployeeRetentionSetting::query()
                ->whereKey($lockedRequest->approved_setting_id)
                ->lockForUpdate()
                ->first();

            if (!$setting || $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) {
                return;
            }

            $old = $setting->getOriginal();
            $setting->update([
                'status' => EmployeeRetentionSetting::STATUS_CANCELLED,
                'ended_at' => now(),
                'updated_by' => $actorUserId,
            ]);

            $this->writeHistory(
                request: $lockedRequest->fresh(),
                action: 'payroll_setting_cancelled',
                description: sprintf(
                    'Cancelled active payroll retention setting: setting_id=%d, reason=%s.',
                    (int) $setting->id,
                    $reason ?: 'No reason provided'
                ),
                oldValues: $old,
                newValues: $setting->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );
        });
    }

    public function completePayrollSettingForRequest(
        EmployeeRetentionRequest $request,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        $actorUserId ??= Auth::id();

        DB::transaction(function () use ($request, $actorUserId, $ipAddress, $userAgent) {
            $lockedRequest = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedRequest->approved_setting_id) {
                return;
            }

            $setting = EmployeeRetentionSetting::query()
                ->whereKey($lockedRequest->approved_setting_id)
                ->lockForUpdate()
                ->first();

            if (!$setting || $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) {
                return;
            }

            $old = $setting->getOriginal();
            $setting->update([
                'status' => EmployeeRetentionSetting::STATUS_COMPLETED,
                'ended_at' => now(),
                'updated_by' => $actorUserId,
            ]);

            $this->writeHistory(
                request: $lockedRequest->fresh(),
                action: 'payroll_setting_completed',
                description: sprintf('Completed payroll retention setting: setting_id=%d.', (int) $setting->id),
                oldValues: $old,
                newValues: $setting->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );
        });
    }

    private function deactivateOtherActiveSettings(int $employeeId, int $actorUserId, int $excludeRequestId, string $reason): void
    {
        $activeSettings = EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->lockForUpdate()
            ->get();

        foreach ($activeSettings as $setting) {
            if ((int) ($setting->retention_request_id ?? 0) === $excludeRequestId) {
                continue;
            }

            $old = $setting->getOriginal();
            $setting->update([
                'status' => EmployeeRetentionSetting::STATUS_INACTIVE,
                'ended_at' => now(),
                'updated_by' => $actorUserId,
            ]);

            if (!$setting->retentionRequest) {
                continue;
            }

            $this->writeHistory(
                request: $setting->retentionRequest,
                action: 'payroll_setting_cancelled',
                description: sprintf(
                    'Deactivated previous active retention setting: setting_id=%d, reason=%s.',
                    (int) $setting->id,
                    $reason
                ),
                oldValues: $old,
                newValues: $setting->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: null,
                userAgent: null
            );
        }
    }

    private function writeHistory(
        EmployeeRetentionRequest $request,
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues,
        ?int $actorUserId,
        ?string $ipAddress,
        ?string $userAgent
    ): EmployeeRetentionRequestHistory {
        return EmployeeRetentionRequestHistory::create([
            'employee_retention_request_id' => (int) $request->id,
            'employee_id' => (int) $request->employee_id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'actor_user_id' => $actorUserId,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }

    private function filterExistingColumns(string $table, array $attributes): array
    {
        return array_filter($attributes, fn ($value, $column): bool => Schema::hasColumn($table, (string) $column), ARRAY_FILTER_USE_BOTH);
    }

    /** @return list<int> Raw weekly periods 1 through 5. */
    private function selectedWeeklyPeriods(EmployeeRetentionRequest $request): array
    {
        if (!Schema::hasTable('employee_retention_period_selections')) {
            return [1, 2, 3, 4, 5];
        }

        $periods = EmployeeRetentionPeriodSelection::query()
            ->where('employee_retention_request_id', (int) $request->id)
            ->where('payroll_coverage_type', 'weekly')
            ->orderBy('payroll_period')
            ->pluck('payroll_period')
            ->map(fn ($period): int => (int) $period - 3)
            ->filter(fn (int $period): bool => $period >= 1 && $period <= 5)
            ->values()
            ->all();

        return $periods !== [] ? $periods : [1, 2, 3, 4, 5];
    }

    private function linkWeeklyPeriodSelections(
        EmployeeRetentionRequest $request,
        EmployeeRetentionSetting $setting,
        ?array $selectedWeeks
    ): void {
        if ($selectedWeeks === null || !Schema::hasTable('employee_retention_period_selections')) {
            return;
        }

        $query = EmployeeRetentionPeriodSelection::query()
            ->where('employee_retention_request_id', (int) $request->id)
            ->where('payroll_coverage_type', 'weekly');

        if (!$query->exists()) {
            foreach ($selectedWeeks as $week) {
                EmployeeRetentionPeriodSelection::create([
                    'employee_retention_request_id' => (int) $request->id,
                    'employee_retention_setting_id' => (int) $setting->id,
                    'payroll_coverage_type' => 'weekly',
                    'payroll_period' => (int) $week + 3,
                ]);
            }
            return;
        }

        $query->update(['employee_retention_setting_id' => (int) $setting->id]);
    }
}
