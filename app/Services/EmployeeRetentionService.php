<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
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
        return EmployeeRetentionSetting::query()
            ->where('employee_id', $employeeId)
            ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->first();
    }

    public function saveSetting(EmployeeModel $employee, float $deductionAmount, string $status, ?int $actorUserId = null): EmployeeRetentionSetting
    {
        $actorUserId ??= Auth::id();
        $deductionAmount = round($deductionAmount, 2);

        if ($deductionAmount < 0) {
            throw ValidationException::withMessages([
                'deduction_amount' => 'Retention deduction amount cannot be negative.',
            ]);
        }

        return DB::transaction(function () use ($employee, $deductionAmount, $status, $actorUserId) {
            EmployeeRetentionSetting::query()
                ->where('employee_id', (int) $employee->id)
                ->where('status', EmployeeRetentionSetting::STATUS_ACTIVE)
                ->update([
                    'status' => EmployeeRetentionSetting::STATUS_INACTIVE,
                    'ended_at' => now(),
                    'updated_by' => $actorUserId,
                    'updated_at' => now(),
                ]);

            return EmployeeRetentionSetting::create([
                'employee_id' => (int) $employee->id,
                'deduction_amount' => $deductionAmount,
                'deduction_type' => EmployeeRetentionSetting::TYPE_FIXED_AMOUNT,
                'status' => $status,
                'started_at' => $status === EmployeeRetentionSetting::STATUS_ACTIVE ? now() : null,
                'ended_at' => $status === EmployeeRetentionSetting::STATUS_INACTIVE ? now() : null,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);
        });
    }

    public function createWithdrawalRequest(int $employeeId, float $amount, ?string $reason, ?int $actorUserId = null): EmployeeRetentionWithdrawalRequest
    {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'requested_amount' => 'Requested amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($employeeId, $amount, $reason) {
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
                    'request' => 'Only pending retention withdrawal requests can be rejected.',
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
        ?int $actorUserId = null
    ): EmployeeRetentionTransaction {
        $actorUserId ??= Auth::id();
        $amount = round($amount, 2);
        $runningBalance = round($this->currentBalanceForUpdate($employeeId) + $amount, 2);

        return EmployeeRetentionTransaction::create([
            'employee_id' => $employeeId,
            'withdrawal_request_id' => $withdrawalRequestId,
            'payroll_month' => $payrollMonth,
            'payroll_year' => $payrollYear,
            'payroll_period' => $payrollPeriod,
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
}
