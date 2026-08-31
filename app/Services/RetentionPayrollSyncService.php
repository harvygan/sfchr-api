<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionSchedule;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

            $frequency = $this->cutoffSchedule->normalizeFrequency((string) $lockedRequest->deduction_frequency);
            $filingStart = $lockedRequest->start_year && $lockedRequest->start_month && $lockedRequest->start_pay_period
                ? new PayrollCutoff((int) $lockedRequest->start_year, (int) $lockedRequest->start_month, (int) $lockedRequest->start_pay_period)
                : null;
            $start = $this->cutoffSchedule->resolveNextAvailableForEmployee(
                (int) $lockedRequest->employee_id,
                $frequency,
                null,
                $filingStart
            );
            $end = new PayrollCutoff((int) $lockedRequest->end_year, (int) $lockedRequest->end_month, (int) $lockedRequest->end_pay_period);
            $method = (string) ($lockedRequest->deduction_method ?: $lockedRequest->deduction_type);
            $scheduleRows = $this->scheduleCalculator->schedule(
                $start,
                $end,
                $frequency,
                $method === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? (float) $lockedRequest->deduction_amount : null
            );
            $total = $method === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT
                ? round(count($scheduleRows) * (float) $lockedRequest->deduction_amount, 2)
                : null;

            $lockedRequest->update([
                'start_year' => $start->year,
                'start_month' => $start->month,
                'start_pay_period' => $start->cutoff,
                'scheduled_installment_count' => count($scheduleRows),
                'total_amount' => $total,
            ]);

            $setting = EmployeeRetentionSetting::create([
                'employee_id' => (int) $lockedRequest->employee_id,
                'retention_request_id' => (int) $lockedRequest->id,
                'deduction_amount' => round((float) $lockedRequest->deduction_amount, 2),
                'deduction_percentage' => $lockedRequest->deduction_percentage,
                'deduction_frequency' => $lockedRequest->deduction_frequency ?: 'semi_monthly',
                'deduction_start_date' => null,
                'deduction_type' => $lockedRequest->deduction_type,
                'deduction_method' => $method,
                'start_year' => $start->year,
                'start_month' => $start->month,
                'start_pay_period' => $start->cutoff,
                'end_year' => $end->year,
                'end_month' => $end->month,
                'end_pay_period' => $end->cutoff,
                'status' => EmployeeRetentionSetting::STATUS_ACTIVE,
                'started_at' => now(),
                'ended_at' => null,
                'created_by' => $actorUserId,
                'updated_by' => $actorUserId,
            ]);

            foreach ($scheduleRows as $row) {
                EmployeeRetentionSchedule::create([
                    'employee_retention_setting_id' => (int) $setting->id,
                    'employee_retention_request_id' => (int) $lockedRequest->id,
                    'installment_sequence' => (int) $row['installment'],
                    'payroll_year' => (int) $row['year'],
                    'payroll_month' => (int) $row['month'],
                    'payroll_period' => (int) $row['cutoff'],
                    'deduction_method' => $method,
                    'scheduled_amount' => $row['amount'],
                    'deducted_amount' => 0,
                    'status' => EmployeeRetentionSchedule::STATUS_PENDING,
                ]);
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
}
