<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Services\Approval\DepartmentApproverVisibility;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationsManagerRetentionWithdrawalApprovalService
{
    public function approve(
        EmployeeRetentionWithdrawalRequest $withdrawal,
        EmployeeModel $operationsManager,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionWithdrawalRequest {
        return DB::transaction(function () use ($withdrawal, $operationsManager, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionWithdrawalRequest::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            $this->assertCanAct($locked, $operationsManager);

            $locked->update([
                'operations_manager_status' => EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_APPROVED,
                'operations_manager_approved_at' => now(),
                'operations_manager_action_user_id' => $actorUserId ?? Auth::id(),
                'operations_manager_action_ip' => $ipAddress,
                'operations_manager_action_user_agent' => $userAgent,
            ]);

            return $locked->fresh();
        });
    }

    public function reject(
        EmployeeRetentionWithdrawalRequest $withdrawal,
        EmployeeModel $operationsManager,
        string $reason,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionWithdrawalRequest {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Disapproval reason is required.']);
        }

        return DB::transaction(function () use ($withdrawal, $operationsManager, $reason, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionWithdrawalRequest::query()->whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
            $this->assertCanAct($locked, $operationsManager);

            $locked->update([
                'status' => EmployeeRetentionWithdrawalRequest::STATUS_REJECTED,
                'operations_manager_status' => EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_REJECTED,
                'operations_manager_rejected_at' => now(),
                'operations_manager_rejection_reason' => $reason,
                'operations_manager_action_user_id' => $actorUserId ?? Auth::id(),
                'operations_manager_action_ip' => $ipAddress,
                'operations_manager_action_user_agent' => $userAgent,
            ]);

            return $locked->fresh();
        });
    }

    private function assertCanAct(EmployeeRetentionWithdrawalRequest $withdrawal, EmployeeModel $operationsManager): void
    {
        $visible = DepartmentApproverVisibility::constrain(
            EmployeeRetentionWithdrawalRequest::query()->whereKey($withdrawal->getKey()),
            $operationsManager,
            'employee_id',
            'id',
            'COALESCE(employee_retention_withdrawal_requests.created_at)',
            ['department_approver_employee_id', 'operations_manager_employee_id'],
        )->exists();
        if (
            $withdrawal->status !== EmployeeRetentionWithdrawalRequest::STATUS_PENDING
            || $withdrawal->operations_manager_status !== EmployeeRetentionWithdrawalRequest::MANAGER_STATUS_PENDING
            || ! $visible
        ) {
            throw ValidationException::withMessages([
                'authorization' => 'This retention withdrawal request is no longer available for your action.',
            ]);
        }
    }
}
