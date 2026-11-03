<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationsManagerRetentionApprovalService
{
    public function __construct(
        private readonly RetentionRequestService $requestService,
        private readonly RetentionPayrollSyncService $payrollSyncService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
    }

    public function approve(
        EmployeeRetentionRequest $request,
        EmployeeModel $operationsManager,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $operationsManager, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertAssignedOperationsManager($locked, $operationsManager);
            $this->requestService->assertTransition((string) $locked->status, EmployeeRetentionRequest::STATUS_APPROVED);

            $old = $locked->getOriginal();
            $locked->update([
                'status' => $locked->request_origin === EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED
                    ? EmployeeRetentionRequest::STATUS_PENDING
                    : EmployeeRetentionRequest::STATUS_APPROVED,
                'operations_manager_status' => 'approved',
                'operations_manager_approved_at' => now(),
                'operations_manager_action_user_id' => $actorUserId,
                'operations_manager_action_ip' => $ipAddress,
                'operations_manager_action_user_agent' => $userAgent,
            ]);

            $setting = null;
            if ($locked->request_origin !== EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED) {
                $setting = $this->payrollSyncService->createActiveSettingFromApprovedRequest(
                    request: $locked->fresh(), actorUserId: $actorUserId, ipAddress: $ipAddress, userAgent: $userAgent
                );
            }

            $fresh = $locked->fresh(['approvedSetting']);

            $this->requestService->writeHistory(
                request: $fresh,
                action: 'approved',
                description: sprintf(
                    'Operations Manager approved retention request: reference_no=%s, setting_id=%s, deduction_amount=%s.',
                    $fresh->reference_no,
                    $setting ? (string) $setting->id : 'pending employee acknowledgment',
                    number_format((float) $fresh->deduction_amount, 2, '.', '')
                ),
                oldValues: $old,
                newValues: $fresh->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $fresh;
        });
    }

    public function reject(
        EmployeeRetentionRequest $request,
        EmployeeModel $operationsManager,
        string $reason,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        $actorUserId ??= Auth::id();
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Disapproval reason is required.']);
        }

        return DB::transaction(function () use ($request, $operationsManager, $reason, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertAssignedOperationsManager($locked, $operationsManager);
            $this->requestService->assertTransition((string) $locked->status, EmployeeRetentionRequest::STATUS_REJECTED);

            $old = $locked->getOriginal();
            $locked->update([
                'status' => EmployeeRetentionRequest::STATUS_REJECTED,
                'operations_manager_status' => 'rejected',
                'operations_manager_rejected_at' => now(),
                'operations_manager_rejection_reason' => $reason,
                'operations_manager_action_user_id' => $actorUserId,
                'operations_manager_action_ip' => $ipAddress,
                'operations_manager_action_user_agent' => $userAgent,
            ]);

            $fresh = $locked->fresh();

            $this->requestService->writeHistory(
                request: $fresh,
                action: 'rejected',
                description: sprintf(
                    'Operations Manager disapproved employee-filed retention request: reference_no=%s, reason=%s.',
                    $fresh->reference_no,
                    $reason
                ),
                oldValues: $old,
                newValues: $fresh->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $fresh;
        });
    }

    private function assertAssignedOperationsManager(EmployeeRetentionRequest $request, EmployeeModel $operationsManager): void
    {
        $isSavedApprover = (int) $request->operations_manager_employee_id === (int) $operationsManager->id
            || (int) $request->department_approver_employee_id === (int) $operationsManager->id;
        $isConfiguredApprover = $request->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $operationsManager,
                (int) $request->employee_id,
                'retention'
            );

        if (! $isSavedApprover && ! $isConfiguredApprover) {
            throw ValidationException::withMessages([
                'authorization' => 'You are not allowed to approve or disapprove this retention request.',
            ]);
        }
    }
}
