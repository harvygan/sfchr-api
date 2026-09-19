<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetentionApprovalService
{
    public function __construct(
        private readonly RetentionRequestService $requestService,
        private readonly RetentionPayrollSyncService $payrollSyncService
    ) {
    }

    public function approveRequest(
        EmployeeRetentionRequest $request,
        EmployeeModel $employee,
        string $purpose,
        string $approvalStatement,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        $actorUserId ??= Auth::id();
        $purpose = trim($purpose);
        $approvalStatement = trim($approvalStatement);

        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'Purpose is required before approving this retention request.']);
        }

        if ($approvalStatement === '') {
            throw ValidationException::withMessages(['approval_statement' => 'Approval confirmation statement is required.']);
        }

        return DB::transaction(function () use ($request, $employee, $purpose, $approvalStatement, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertEmployeeOwnsRequest($locked, $employee);
            $this->assertEmployeeActionable($locked);
            $this->requestService->assertTransition((string) $locked->status, EmployeeRetentionRequest::STATUS_APPROVED);

            $old = $locked->getOriginal();
            $locked->update([
                'status' => EmployeeRetentionRequest::STATUS_APPROVED,
                'purpose' => $purpose,
                'employee_approved_at' => now(),
                'employee_approval_user_id' => $actorUserId,
                'employee_approval_ip' => $ipAddress,
                'employee_approval_user_agent' => $userAgent,
                'employee_approval_statement' => $approvalStatement,
                'employee_acknowledgment_status' => 'approved',
                'employee_acknowledged_at' => now(),
                'employee_acknowledgment_user_id' => $actorUserId,
            ]);

            $setting = $this->payrollSyncService->createActiveSettingFromApprovedRequest(
                request: $locked->fresh(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            $fresh = $locked->fresh(['approvedSetting']);

            $this->requestService->writeHistory(
                request: $fresh,
                action: 'approved',
                description: sprintf(
                    'Employee approved retention request: reference_no=%s, setting_id=%d, deduction_amount=%s.',
                    $fresh->reference_no,
                    (int) $setting->id,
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

    public function rejectRequest(
        EmployeeRetentionRequest $request,
        EmployeeModel $employee,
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

        return DB::transaction(function () use ($request, $employee, $reason, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertEmployeeOwnsRequest($locked, $employee);
            $this->assertEmployeeActionable($locked);
            $this->requestService->assertTransition((string) $locked->status, EmployeeRetentionRequest::STATUS_REJECTED);

            $old = $locked->getOriginal();
            $locked->update([
                'status' => EmployeeRetentionRequest::STATUS_REJECTED,
                'employee_rejected_at' => now(),
                'employee_rejection_reason' => $reason,
                'employee_approval_user_id' => $actorUserId,
                'employee_approval_ip' => $ipAddress,
                'employee_approval_user_agent' => $userAgent,
            ]);

            $fresh = $locked->fresh();

            $this->requestService->writeHistory(
                request: $fresh,
                action: 'rejected',
                description: sprintf('Employee disapproved retention request: reference_no=%s, reason=%s.', $fresh->reference_no, $reason),
                oldValues: $old,
                newValues: $fresh->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $fresh;
        });
    }

    private function assertEmployeeOwnsRequest(EmployeeRetentionRequest $request, EmployeeModel $employee): void
    {
        if ((int) $request->employee_id !== (int) $employee->id) {
            throw ValidationException::withMessages([
                'authorization' => 'You are not allowed to approve or disapprove this retention request.',
            ]);
        }
    }

    private function assertEmployeeActionable(EmployeeRetentionRequest $request): void
    {
        if ($request->isEmployeeAcknowledgmentActionable()) {
            return;
        }

        throw ValidationException::withMessages([
            'authorization' => 'This Retention authorization is not currently actionable by the employee.',
        ]);
    }
}
