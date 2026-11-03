<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionStopRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionSchedule;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;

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
            if (EmployeeRetentionStopRequest::query()->where('retention_setting_id', $settingId)->whereIn('status', [EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER, EmployeeRetentionStopRequest::STATUS_PENDING_HR])->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['setting' => 'A Stop Retention Request is already pending for this authorization.']);
            }
            $managerId = $setting->retentionRequest?->operations_manager_employee_id;
            if (!$managerId) {
                throw ValidationException::withMessages(['setting' => 'This authorization has no assigned Operations Manager and cannot enter the stop-approval workflow.']);
            }
            $stopData = [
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
            ];
            $this->addTraceabilityColumns($stopData, EmployeeRetentionStopRequest::ORIGIN_EMPLOYEE_REQUEST);
            $request = EmployeeRetentionStopRequest::create($stopData);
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
            $setting = EmployeeRetentionSetting::query()
                ->whereKey($request->retention_setting_id)
                ->lockForUpdate()
                ->firstOrFail();
            $locked = EmployeeRetentionStopRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== EmployeeRetentionStopRequest::STATUS_PENDING_HR || $locked->manager_status !== 'approved' || $setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) throw ValidationException::withMessages(['request' => 'This stop request is no longer actionable.']);
            $locked->update(['status'=>EmployeeRetentionStopRequest::STATUS_APPROVED,'hr_status'=>'approved','hr_action_user_id'=>$actorUserId,'hr_decided_at'=>now(),'approved_at'=>now(),'effective_at'=>now()]);
            $setting->update(['status'=>EmployeeRetentionSetting::STATUS_STOPPED,'ended_at'=>now(),'stopped_at'=>now(),'stopped_by'=>$actorUserId,'stop_request_id'=>$locked->id,'updated_by'=>$actorUserId]);
            $setting->schedules()->whereIn('status', ['pending', 'reversed'])->update(['status' => 'cancelled']);
            $this->history($locked, 'stop_hr_approved', 'HR/Payroll approved the Retention stop request; the authorization is no longer eligible for future payroll deductions.', $actorUserId);
            return $locked->fresh(['setting']);
        });
    }

    public function directStopByAdmin(
        EmployeeRetentionRequest $retentionRequest,
        int $actorUserId,
        string $reason,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionStopRequest {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['stop_reason' => 'A stop reason is required.']);
        }
        if (mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages(['stop_reason' => 'The stop reason may not be greater than 2000 characters.']);
        }

        $this->assertDirectStopTraceabilityAvailable();

        return DB::transaction(function () use ($retentionRequest, $actorUserId, $reason, $ipAddress, $userAgent) {
            $lockedRequest = EmployeeRetentionRequest::query()
                ->whereKey($retentionRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            $settingId = (int) ($lockedRequest->approved_setting_id ?? 0);
            $setting = $settingId > 0
                ? EmployeeRetentionSetting::query()
                    ->with(['retentionRequest', 'employee'])
                    ->whereKey($settingId)
                    ->where('retention_request_id', (int) $lockedRequest->id)
                    ->where('employee_id', (int) $lockedRequest->employee_id)
                    ->lockForUpdate()
                    ->first()
                : null;

            if (!$setting) {
                throw ValidationException::withMessages([
                    'setting' => 'The selected Retention authorization is not linked to this request and cannot be stopped.',
                ]);
            }

            if ($lockedRequest->status !== EmployeeRetentionRequest::STATUS_APPROVED) {
                throw ValidationException::withMessages([
                    'setting' => 'Only an approved Retention authorization with an active setting can be stopped.',
                ]);
            }

            if ($setting->status !== EmployeeRetentionSetting::STATUS_ACTIVE) {
                $message = match ($setting->status) {
                    EmployeeRetentionSetting::STATUS_STOPPED => 'This Retention authorization is already stopped.',
                    EmployeeRetentionSetting::STATUS_COMPLETED => 'Completed Retention cannot be stopped.',
                    EmployeeRetentionSetting::STATUS_ENDED => 'Ended Retention cannot be stopped.',
                    EmployeeRetentionSetting::STATUS_CANCELLED => 'Cancelled Retention cannot be stopped.',
                    default => 'Only an active Retention authorization can be stopped.',
                };

                throw ValidationException::withMessages(['setting' => $message]);
            }

            if ($setting->ended_at !== null || $setting->isExplicitlyEnded()) {
                throw ValidationException::withMessages(['setting' => 'Ended Retention cannot be stopped.']);
            }

            $pendingStop = EmployeeRetentionStopRequest::query()
                ->where('retention_setting_id', (int) $setting->id)
                ->whereIn('status', [
                    EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER,
                    EmployeeRetentionStopRequest::STATUS_PENDING_HR,
                ])
                ->lockForUpdate()
                ->first();

            if ($pendingStop) {
                throw ValidationException::withMessages([
                    'setting' => 'A Stop Retention Request is pending for this authorization. Resolve it through the existing employee stop workflow before using Direct Stop Retention.',
                ]);
            }

            $effectiveAt = now();
            $previousSetting = [
                'id' => (int) $setting->id,
                'status' => (string) $setting->status,
                'ended_at' => optional($setting->ended_at)->format('Y-m-d H:i:s'),
                'stopped_at' => optional($setting->stopped_at)->format('Y-m-d H:i:s'),
                'stopped_by' => $setting->stopped_by,
                'stop_request_id' => $setting->stop_request_id,
            ];

            $stopData = [
                'retention_request_id' => (int) $lockedRequest->id,
                'retention_setting_id' => (int) $setting->id,
                'employee_id' => (int) $lockedRequest->employee_id,
                'operations_manager_employee_id' => null,
                'reference_no' => 'ADMIN-STOP-' . $effectiveAt->format('Y') . '-' . Str::upper(Str::random(10)),
                'stop_reason' => $reason,
                'status' => EmployeeRetentionStopRequest::STATUS_APPROVED,
                'manager_status' => null,
                'manager_action_user_id' => null,
                'manager_decided_at' => null,
                'manager_rejection_reason' => null,
                'hr_status' => null,
                'hr_action_user_id' => null,
                'hr_decided_at' => null,
                'hr_rejection_reason' => null,
                'approved_at' => null,
                'effective_at' => $effectiveAt,
                'employee_snapshot' => $setting->employee?->full_name,
                'operations_manager_snapshot' => null,
            ];
            $this->addTraceabilityColumns($stopData, EmployeeRetentionStopRequest::ORIGIN_ADMIN_DIRECT, $actorUserId);
            $stop = EmployeeRetentionStopRequest::create($stopData);

            $setting->update([
                'status' => EmployeeRetentionSetting::STATUS_STOPPED,
                'ended_at' => $effectiveAt,
                'stopped_at' => $effectiveAt,
                'stopped_by' => $actorUserId,
                'stop_request_id' => (int) $stop->id,
                'updated_by' => $actorUserId,
            ]);

            $cancelledScheduleIds = $setting->schedules()
                ->whereIn('status', [
                    EmployeeRetentionSchedule::STATUS_PENDING,
                    EmployeeRetentionSchedule::STATUS_REVERSED,
                ])
                ->lockForUpdate()
                ->get()
                ->map(function (EmployeeRetentionSchedule $schedule): int {
                    $schedule->update(['status' => EmployeeRetentionSchedule::STATUS_CANCELLED]);
                    return (int) $schedule->id;
                })
                ->values()
                ->all();

            $newSetting = $setting->fresh();
            $this->history(
                $stop,
                'retention_admin_direct_stopped',
                sprintf(
                    'Admin/HR directly stopped Retention authorization %s. Reason: %s',
                    (string) $lockedRequest->reference_no,
                    $reason
                ),
                $actorUserId,
                [
                    'setting' => $previousSetting,
                    'origin' => 'direct_admin_hr',
                ],
                [
                    'retention_request_id' => (int) $lockedRequest->id,
                    'retention_setting_id' => (int) $setting->id,
                    'employee_id' => (int) $lockedRequest->employee_id,
                    'stop_request_id' => (int) $stop->id,
                    'stop_reason' => $reason,
                    'origin' => 'direct_admin_hr',
                    'effective_at' => $effectiveAt->format('Y-m-d H:i:s'),
                    'previous_status' => $previousSetting['status'],
                    'new_status' => (string) $newSetting->status,
                    'cancelled_schedule_ids' => $cancelledScheduleIds,
                ],
                $ipAddress,
                $userAgent
            );

            return $stop->fresh(['setting', 'retentionRequest']);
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

    private function history(
        EmployeeRetentionStopRequest $stopRequest,
        string $action,
        string $description,
        ?int $actorUserId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void
    {
        if (!$stopRequest->retention_request_id) {
            return;
        }

        EmployeeRetentionRequestHistory::create([
            'employee_retention_request_id' => $stopRequest->retention_request_id,
            'employee_id' => $stopRequest->employee_id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues ?? $stopRequest->toArray(),
            'actor_user_id' => $actorUserId,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }

    private function addTraceabilityColumns(array &$stopData, string $origin, ?int $directActorUserId = null): void
    {
        if (Schema::hasColumn('employee_retention_stop_requests', 'origin')) {
            $stopData['origin'] = $origin;
        }

        if ($directActorUserId !== null && Schema::hasColumn('employee_retention_stop_requests', 'direct_actor_user_id')) {
            $stopData['direct_actor_user_id'] = $directActorUserId;
        }
    }

    private function assertDirectStopTraceabilityAvailable(): void
    {
        if (! Schema::hasTable('employee_retention_stop_requests')
            || ! Schema::hasColumn('employee_retention_stop_requests', 'origin')
            || ! Schema::hasColumn('employee_retention_stop_requests', 'direct_actor_user_id')) {
            throw ValidationException::withMessages([
                'audit' => 'Direct Stop Retention is unavailable until the Retention stop traceability migration has been applied.',
            ]);
        }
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
