<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationsManagerCashAdvanceApprovalService
{
    public function __construct(
        private readonly EmployeeAccountChargeService $accountChargeService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
    }

    public function approve(
        CashAdvance $cashAdvance,
        EmployeeModel $operationsManager,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): CashAdvance {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($cashAdvance, $operationsManager, $actorUserId, $ipAddress, $userAgent) {
            $locked = CashAdvance::query()->whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();
            $this->assertActionAllowed($locked, $operationsManager);
            $old = $locked->getOriginal();

            $locked->update([
                'operations_manager_status' => CashAdvance::MANAGER_STATUS_APPROVED,
                'operations_manager_approved_at' => now(),
                'operations_manager_action_user_id' => $actorUserId,
                'operations_manager_action_ip' => $ipAddress,
                'operations_manager_action_user_agent' => $userAgent,
            ]);

            $fresh = $locked->fresh(['operationsManager']);
            $this->accountChargeService->writeHistory(
                charge: null,
                cashAdvance: $fresh,
                action: 'operations_manager_approved',
                description: sprintf(
                    'Department approver approved cash advance: cash_advance_id=%d, employee_id=%d, approver_employee_id=%d.',
                    (int) $fresh->id,
                    (int) $fresh->employee_id,
                    (int) $operationsManager->id
                ),
                oldValues: $old,
                newValues: $fresh->toArray(),
                actorUserId: $actorUserId
            );

            return $fresh;
        });
    }

    public function reject(
        CashAdvance $cashAdvance,
        EmployeeModel $operationsManager,
        string $reason,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): CashAdvance {
        $actorUserId ??= Auth::id();
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Disapproval reason is required.']);
        }

        return DB::transaction(function () use ($cashAdvance, $operationsManager, $reason, $actorUserId, $ipAddress, $userAgent) {
            $locked = CashAdvance::query()->whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();
            $this->assertActionAllowed($locked, $operationsManager);
            $old = $locked->getOriginal();

            $locked->update([
                'status' => CashAdvance::STATUS_REJECTED,
                'operations_manager_status' => CashAdvance::MANAGER_STATUS_REJECTED,
                'operations_manager_rejected_at' => now(),
                'operations_manager_rejection_reason' => $reason,
                'operations_manager_action_user_id' => $actorUserId,
                'operations_manager_action_ip' => $ipAddress,
                'operations_manager_action_user_agent' => $userAgent,
            ]);

            $fresh = $locked->fresh(['operationsManager']);
            $this->accountChargeService->writeHistory(
                charge: null,
                cashAdvance: $fresh,
                action: 'operations_manager_rejected',
                description: sprintf(
                    'Operations Manager disapproved vale request: cash_advance_id=%d, employee_id=%d, reason=%s.',
                    (int) $fresh->id,
                    (int) $fresh->employee_id,
                    $reason
                ),
                oldValues: $old,
                newValues: $fresh->toArray(),
                actorUserId: $actorUserId
            );

            return $fresh;
        });
    }

    private function assertActionAllowed(CashAdvance $cashAdvance, EmployeeModel $operationsManager): void
    {
        $assignedApproverId = (int) ($cashAdvance->usesDepartmentApproverWorkflow()
            ? $cashAdvance->department_approver_employee_id
            : $cashAdvance->operations_manager_employee_id);
        $isConfiguredApprover = $cashAdvance->usesDepartmentApproverWorkflow()
            && $cashAdvance->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $operationsManager,
                (int) $cashAdvance->employee_id,
                'cash_advance'
            );

        if (
            !$cashAdvance->requires_manager_approval
            || ($assignedApproverId !== (int) $operationsManager->id && ! $isConfiguredApprover)
        ) {
            throw ValidationException::withMessages([
                'authorization' => 'You are not allowed to approve or disapprove this vale request.',
            ]);
        }

        if (
            $cashAdvance->status !== CashAdvance::STATUS_PENDING
            || $cashAdvance->operations_manager_status !== CashAdvance::MANAGER_STATUS_PENDING
        ) {
            throw ValidationException::withMessages([
                'status' => $cashAdvance->usesDepartmentApproverWorkflow()
                    ? 'Only pending cash advances can be processed by the assigned Department approver.'
                    : 'Only pending vale requests can be processed by the assigned Operations Manager.',
            ]);
        }

        if ($cashAdvance->isHeldByFilingGate()) {
            throw ValidationException::withMessages([
                'status' => 'This Cash Advance is held until the approval queue reopens.',
            ]);
        }
    }
}
