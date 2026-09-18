<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Models\EmployeeRetentionWithdrawalRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeRetentionService
{
    public function currentBalance(int $employeeId): float
    {
        return round((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->sum('amount'), 2);
    }

    public function activeSetting(int $employeeId): ?EmployeeRetentionSetting
    {
        return $this->activeSettings($employeeId)->first();
    }

    public function activeSettings(int $employeeId)
    {
        return EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->with(['retentionRequest', 'stopRequest', 'schedules'])
            ->orderBy('id')
            ->get();
    }

    public function createWithdrawalRequest(
        int $employeeId,
        float $amount,
        ?string $reason,
        ?int $actorUserId = null,
        ?string $withdrawalType = null,
        ?int $operationsManagerEmployeeId = null,
        ?string $effectiveRetentionEndDate = null,
        ?string $snapshotDeductionStartDate = null,
        ?string $snapshotDeductionEndDate = null,
        ?int $snapshotStartYear = null,
        ?int $snapshotStartMonth = null,
        ?int $snapshotStartPayPeriod = null,
        ?int $snapshotEndYear = null,
        ?int $snapshotEndMonth = null,
        ?int $snapshotEndPayPeriod = null
    ): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'requested_amount' => 'Requested amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($employeeId, $amount, $reason, $withdrawalType, $operationsManagerEmployeeId, $effectiveRetentionEndDate, $snapshotDeductionStartDate, $snapshotDeductionEndDate, $snapshotStartYear, $snapshotStartMonth, $snapshotStartPayPeriod, $snapshotEndYear, $snapshotEndMonth, $snapshotEndPayPeriod) {
            $pendingExists = EmployeeRetentionWithdrawalRequest::query()
                ->where('employee_id', $employeeId)
                ->where('status', EmployeeRetentionWithdrawalRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();

            if ($pendingExists) {
                throw ValidationException::withMessages([
                    'requested_amount' => 'You already have a pending retention withdrawal request.',
                ]);
            }

            $balance = $this->currentBalanceForUpdate($employeeId);
            if ($amount > $balance) {
                throw ValidationException::withMessages([
                    'requested_amount' => 'Requested amount cannot exceed your current retention balance.',
                ]);
            }

            return EmployeeRetentionWithdrawalRequest::create([
                'employee_id' => $employeeId,
                'requested_amount' => $amount,
                'current_balance_at_request' => $balance,
                'withdrawal_type' => $withdrawalType,
                'effective_retention_end_date' => $effectiveRetentionEndDate,
                'operations_manager_employee_id' => $operationsManagerEmployeeId,
                'operations_manager_status' => $operationsManagerEmployeeId
                    ? EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING
                    : null,
                'snapshot_deduction_start_date' => $snapshotDeductionStartDate,
                'snapshot_deduction_end_date' => $snapshotDeductionEndDate,
                'snapshot_start_year' => $snapshotStartYear,
                'snapshot_start_month' => $snapshotStartMonth,
                'snapshot_start_pay_period' => $snapshotStartPayPeriod,
                'snapshot_end_year' => $snapshotEndYear,
                'snapshot_end_month' => $snapshotEndMonth,
                'snapshot_end_pay_period' => $snapshotEndPayPeriod,
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_PENDING,
                'request_reason' => filled($reason) ? trim((string) $reason) : null,
            ]);
        });
    }

    public function approveWithdrawalRequest(EmployeeRetentionWithdrawalRequest $request, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $actorUserId) {
            $locked = EmployeeRetentionWithdrawalRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeRetentionWithdrawalRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'request' => 'Only pending retention withdrawal requests can be approved.',
                ]);
            }

            if (
                $locked->operations_manager_employee_id
                && $locked->operations_manager_status !== EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_APPROVED
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Operations Manager approval is required before HR/Payroll approval.',
                ]);
            }

            $balance = $this->currentBalanceForUpdate((int) $locked->employee_id);
            if ((float) $locked->requested_amount > $balance) {
                throw ValidationException::withMessages([
                    'request' => 'The employee no longer has enough retention balance for this request.',
                ]);
            }

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_APPROVED,
                'approved_by' => $actorUserId,
                'approved_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function rejectWithdrawalRequest(EmployeeRetentionWithdrawalRequest $request, string $reason, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $reason, $actorUserId) {
            $locked = EmployeeRetentionWithdrawalRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeRetentionWithdrawalRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'request' => 'Only pending retention withdrawal requests can be disapproved.',
                ]);
            }

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_REJECTED,
                'rejection_reason' => trim($reason),
                'approved_by' => $actorUserId,
                'approved_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    public function releaseWithdrawalRequest(EmployeeRetentionWithdrawalRequest $request, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $actorUserId) {
            $locked = EmployeeRetentionWithdrawalRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeRetentionWithdrawalRequest::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'request' => 'Only approved retention withdrawal requests can be released.',
                ]);
            }

            $balance = $this->currentBalanceForUpdate((int) $locked->employee_id);
            if ((float) $locked->requested_amount > $balance) {
                throw ValidationException::withMessages([
                    'request' => 'The employee no longer has enough retention balance for release.',
                ]);
            }

            $this->createTransaction(
                employeeId: (int) $locked->employee_id,
                type: EmployeeRetentionTransaction::TYPE_WITHDRAWAL,
                amount: -1 * round((float) $locked->requested_amount, 2),
                remarks: 'Released retention withdrawal request #' . $locked->id . '.',
                sourceType: 'retention_withdrawal',
                referenceNo: (string) $locked->id,
                withdrawalRequestId: (int) $locked->id,
                actorUserId: $actorUserId
            );

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_RELEASED,
                'released_by' => $actorUserId,
                'released_at' => now(),
            ]);

            if (
                $locked->withdrawal_type === EmployeeRetentionWithdrawalRequest::TYPE_END_RETENTION
                && $locked->effective_retention_end_date
            ) {
                $this->scheduleRetentionEnd(
                    employeeId: (int) $locked->employee_id,
                    effectiveEndDate: $locked->effective_retention_end_date->toDateString(),
                    actorUserId: $actorUserId
                );
            }

            return $locked->fresh();
        });
    }

    public function createTransaction(
        int $employeeId,
        string $type,
        float $amount,
        ?string $remarks = null,
        ?string $sourceType = null,
        ?string $referenceNo = null,
        ?int $withdrawalRequestId = null,
        ?int $payrollMonth = null,
        ?int $payrollYear = null,
        ?int $payrollPeriod = null,
        ?int $actorUserId = null,
        ?int $retentionSettingId = null,
        ?int $retentionScheduleId = null,
        ?string $payrollRunKey = null,
        ?string $payrollCoverageType = null,
        ?string $payrollCoverageFrom = null,
        ?string $payrollCoverageTo = null
    ): EmployeeRetentionTransaction {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);
        $runningBalance = round($this->currentBalanceForUpdate($employeeId) + $amount, 2);

        return EmployeeRetentionTransaction::create([
            'employee_id' => $employeeId,
            'retention_setting_id' => $retentionSettingId,
            'employee_retention_schedule_id' => $retentionScheduleId,
            'withdrawal_request_id' => $withdrawalRequestId,
            'payroll_month' => $payrollMonth,
            'payroll_year' => $payrollYear,
            'payroll_period' => $payrollPeriod,
            'payroll_run_key' => $payrollRunKey,
            'payroll_coverage_type' => $payrollCoverageType,
            'payroll_coverage_from' => $payrollCoverageFrom,
            'payroll_coverage_to' => $payrollCoverageTo,
            'transaction_type' => $type,
            'amount' => $amount,
            'running_balance' => $runningBalance,
            'remarks' => $remarks,
            'source_type' => $sourceType,
            'reference_no' => $referenceNo,
            'created_by' => $actorUserId,
        ]);
    }

    private function currentBalanceForUpdate(int $employeeId): float
    {
        return round((float) EmployeeRetentionTransaction::query()
            ->where('employee_id', $employeeId)
            ->lockForUpdate()
            ->sum('amount'), 2);
    }

    private function scheduleRetentionEnd(int $employeeId, string $effectiveEndDate, ?int $actorUserId): void
    {
        $settings = EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->lockForUpdate()
            ->get();

        foreach ($settings as $setting) {
            $setting->update([
                // Keep the setting queryable for historical payroll regeneration.
                // Payroll skips only periods after this effective end date.
                'status' => EmployeeRetentionSetting::STATUS_ACTIVE,
                'ended_at' => $effectiveEndDate . ' 23:59:59',
                'updated_by' => $actorUserId,
            ]);
        }
    }
}
