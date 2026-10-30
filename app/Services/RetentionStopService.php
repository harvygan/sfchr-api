<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionStopRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class RetentionStopService
{
    public function __construct(private readonly DepartmentApproverResolver $departmentApproverResolver)
    {
    }

    public function create(int $employeeId, int $settingId, string $reason, ?int $actorUserId = null): EmployeeRetentionStopRequest
    {
        $actorUserId ??= Auth::id();
        $reason = trim($reason);
        if ($reason === '') throw ValidationException::withMessages(['stop_reason' => 'A stop reason is required.']);

        return DB::transaction(function () use ($employeeId, $settingId, $reason, $actorUserId) {
            $setting = EmployeeRetentionSetting::query()->with(['retentionRequest', 'employee'])->whereKey($settingId)->lockForUpdate()->firstOrFail();
            if ((int) $setting->employee_id !== $employeeId || $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) {
                throw ValidationException::withMessages(['setting' => 'Only your active Retention authorization can be stopped.']);
            }
            if (EmployeeRetentionStopRequest::query()->where('retention_setting_id', $settingId)->whereIn('status', [EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER, EmployeeRetentionStopRequest::STATUS_PENDING_HR])->exists()) {
                throw ValidationException::withMessages(['setting' => 'A Stop Retention Request is already pending for this authorization.']);
            }
            $managerId = $setting->retentionRequest?->operations_manager_employee_id;
            if (!$managerId) {
                throw ValidationException::withMessages(['setting' => 'This authorization has no assigned Operations Manager and cannot enter the stop-approval workflow.']);
            }
            $request = EmployeeRetentionStopRequest::create([
                'retention_request_id' => $setting->retention_request_id,
                'retention_setting_id' => $setting->id,
                'employee_id' => $employeeId,
                'operations_manager_employee_id' => $managerId,
                'reference_no' => 'STOP-' . now()->format('Y') . '-' . Str::upper(Str::random(10)),
                'stop_reason' => $reason,
                'status' => EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER,
                'manager_status' => 'pending',
                'hr_status' => null,
                'employee_snapshot' => $setting->employee?->full_name,
                'operations_manager_snapshot' => $setting->retentionRequest?->operations_manager_snapshot,
            ]);
            if ($setting->retentionRequest) {
                EmployeeRetentionRequestHistory::create([
                    'employee_retention_request_id' => $setting->retention_request_id,
                    'employee_id' => $employeeId,
                    'action' => 'stop_requested',
                    'description' => 'Employee requested to stop Retention authorization ' . $setting->retention_request_id . '.',
                    'new_values' => $request->toArray(), 'actor_user_id' => $actorUserId, 'created_at' => now(),
                ]);
            }
            return $request->fresh(['setting', 'retentionRequest']);
        });
    }

    public function managerApprove(EmployeeRetentionStopRequest $request, int $managerId, ?int $actorUserId = null): EmployeeRetentionStopRequest
    {
        $actorUserId ??= Auth::id();
        return DB::transaction(function () use ($request, $managerId, $actorUserId) {
            $locked = EmployeeRetentionStopRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->assertManagerCanAct($locked, $managerId);
            $locked->update(['status'=>EmployeeRetentionStopRequest::STATUS_PENDING_HR,'manager_status'=>'approved','manager_action_user_id'=>$actorUserId,'manager_decided_at'=>now(),'hr_status'=>'pending']);
            $this->history($locked, 'stop_manager_approved', 'Operations Manager approved the Retention stop request.', $actorUserId);
            return $locked->fresh();
        });
    }

    public function managerReject(EmployeeRetentionStopRequest $request, int $managerId, string $reason, ?int $actorUserId = null): EmployeeRetentionStopRequest
    {
        $actorUserId ??= Auth::id();
        if (trim($reason) === '') throw ValidationException::withMessages(['rejection_reason' => 'A disapproval reason is required.']);
        return DB::transaction(function () use ($request, $managerId, $reason, $actorUserId) {
            $locked = EmployeeRetentionStopRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->assertManagerCanAct($locked, $managerId);
            $locked->update(['status'=>EmployeeRetentionStopRequest::STATUS_REJECTED_MANAGER,'manager_status'=>'rejected','manager_action_user_id'=>$actorUserId,'manager_decided_at'=>now(),'manager_rejection_reason'=>trim($reason)]);
            $this->history($locked, 'stop_manager_rejected', 'Operations Manager disapproved the Retention stop request: ' . trim($reason), $actorUserId);
            return $locked->fresh();
        });
    }

    public function hrApprove(EmployeeRetentionStopRequest $request, ?int $actorUserId = null): EmployeeRetentionStopRequest
    {
        $actorUserId ??= Auth::id();
        return DB::transaction(function () use ($request, $actorUserId) {
            $locked = EmployeeRetentionStopRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $setting = EmployeeRetentionSetting::query()->whereKey($locked->retention_setting_id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== EmployeeRetentionStopRequest::STATUS_PENDING_HR || $locked->manager_status !== 'approved' || $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) throw ValidationException::withMessages(['request' => 'This stop request is no longer actionable.']);
            $locked->update(['status'=>EmployeeRetentionStopRequest::STATUS_APPROVED,'hr_status'=>'approved','hr_action_user_id'=>$actorUserId,'hr_decided_at'=>now(),'approved_at'=>now(),'effective_at'=>now()]);
            $setting->update(['status'=>EmployeeRetentionSetting::STATUS_STOPPED,'ended_at'=>now(),'stopped_at'=>now(),'stopped_by'=>$actorUserId,'stop_request_id'=>$locked->id,'updated_by'=>$actorUserId]);
            $setting->schedules()->whereIn('status', ['pending', 'reversed'])->update(['status' => 'cancelled']);
            $this->history($locked, 'stop_hr_approved', 'HR/Payroll approved the Retention stop request; the authorization is no longer eligible for future payroll deductions.', $actorUserId);
            return $locked->fresh(['setting']);
        });
    }

    public function hrReject(EmployeeRetentionStopRequest $request, string $reason, ?int $actorUserId = null): EmployeeRetentionStopRequest
    {
        $actorUserId ??= Auth::id();
        if (trim($reason) === '') throw ValidationException::withMessages(['rejection_reason' => 'A disapproval reason is required.']);
        return DB::transaction(function () use ($request, $reason, $actorUserId) {
            $locked = EmployeeRetentionStopRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== EmployeeRetentionStopRequest::STATUS_PENDING_HR) throw ValidationException::withMessages(['request' => 'This stop request is no longer actionable.']);
            $locked->update(['status'=>'rejected_hr','hr_status'=>'rejected','hr_action_user_id'=>$actorUserId,'hr_decided_at'=>now(),'hr_rejection_reason'=>trim($reason)]);
            $this->history($locked, 'stop_hr_rejected', 'HR/Payroll disapproved the Retention stop request: ' . trim($reason), $actorUserId);
            return $locked->fresh();
        });
    }

    private function history(EmployeeRetentionStopRequest $stopRequest, string $action, string $description, ?int $actorUserId): void
    {
        if (!$stopRequest->retention_request_id) {
            return;
        }

        EmployeeRetentionRequestHistory::create([
            'employee_retention_request_id' => $stopRequest->retention_request_id,
            'employee_id' => $stopRequest->employee_id,
            'action' => $action,
            'description' => $description,
            'new_values' => $stopRequest->toArray(),
            'actor_user_id' => $actorUserId,
            'created_at' => now(),
        ]);
    }

    private function assertManagerCanAct(EmployeeRetentionStopRequest $stopRequest, int $managerId): void
    {
        $retentionRequest = $stopRequest->retentionRequest
            ?? EmployeeRetentionRequest::query()->find($stopRequest->retention_request_id);
        $manager = EmployeeModel::query()->find($managerId);
        $isSavedApprover = (int) $stopRequest->operations_manager_employee_id === $managerId
            || (int) ($retentionRequest?->department_approver_employee_id ?? 0) === $managerId;
        $isConfiguredApprover = $manager
            && $retentionRequest
            && $retentionRequest->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $manager,
                (int) $retentionRequest->employee_id,
                'retention'
            );

        if (! $manager || $stopRequest->status !== EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER || (! $isSavedApprover && ! $isConfiguredApprover)) {
            throw ValidationException::withMessages(['authorization' => 'You cannot act on this stop request.']);
        }
    }
}
