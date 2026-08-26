<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DocumentSequence;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use Carbon\Carbon;
use App\ValueObjects\PayrollCutoff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetentionRequestService
{
    private const DOCUMENT_TYPE_ATD = 'ATD';

    private const TRANSITIONS = [
        EmployeeRetentionRequest::STATUS_PENDING => [
            EmployeeRetentionRequest::STATUS_APPROVED,
            EmployeeRetentionRequest::STATUS_REJECTED,
            EmployeeRetentionRequest::STATUS_CANCELLED,
        ],
        EmployeeRetentionRequest::STATUS_APPROVED => [
            EmployeeRetentionRequest::STATUS_COMPLETED,
            EmployeeRetentionRequest::STATUS_CANCELLED,
        ],
        EmployeeRetentionRequest::STATUS_REJECTED => [],
        EmployeeRetentionRequest::STATUS_CANCELLED => [],
        EmployeeRetentionRequest::STATUS_COMPLETED => [],
    ];

    public function __construct(
        private readonly RetentionPrintService $printService,
        private readonly RetentionPayrollSyncService $payrollSyncService,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
        private readonly RetentionScheduleCalculator $scheduleCalculator
    ) {
    }

    public function createRequest(
        EmployeeModel $employee,
        array $data,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        $actorUserId ??= Auth::id();
        $payload = $this->validatedRequestPayload($data, (int) $employee->id);

        return DB::transaction(function () use ($employee, $payload, $actorUserId, $ipAddress, $userAgent) {
            $hasPendingRequest = EmployeeRetentionRequest::query()
                ->where('employee_id', (int) $employee->id)
                ->where('status', EmployeeRetentionRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->exists();

            if ($hasPendingRequest) {
                throw ValidationException::withMessages([
                    'employee_id' => 'This employee already has a pending retention request.',
                ]);
            }

            $employee->loadMissing(['department', 'position']);
            $referenceNo = $this->nextReferenceNo((int) now()->year);
            $snapshots = array_merge(
                $this->employeeSnapshots($employee) + $this->printService->snapshotDefaults(),
                $this->signatorySnapshots($payload)
            );

            $request = EmployeeRetentionRequest::create(array_merge($payload, $snapshots, [
                'reference_no' => $referenceNo,
                'employee_id' => (int) $employee->id,
                'requested_by_user_id' => $actorUserId,
                'status' => EmployeeRetentionRequest::STATUS_PENDING,
                'operations_manager_status' => !empty($payload['operations_manager_employee_id']) ? 'pending' : null,
                'employee_acknowledgment_status' => ($payload['request_origin'] ?? null) === EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED ? 'pending' : null,
            ]));

            $this->writeHistory(
                request: $request,
                action: 'created',
                description: sprintf(
                    'Created retention request: reference_no=%s, employee_id=%d, deduction_amount=%s.',
                    $request->reference_no,
                    (int) $request->employee_id,
                    number_format((float) $request->deduction_amount, 2, '.', '')
                ),
                oldValues: null,
                newValues: $request->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $request->fresh(['employee']);
        });
    }

    public function createMandatoryRequest(
        EmployeeModel $employee,
        array $data,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        return DB::transaction(function () use ($employee, $data, $actorUserId, $ipAddress, $userAgent) {
            $request = $this->createRequest($employee, array_merge($data, [
                'request_origin' => EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED,
                'retention_type' => EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY,
                'operations_manager_employee_id' => null,
                'department_approver_employee_id' => null,
                'department_approver_source' => null,
            ]), $actorUserId, $ipAddress, $userAgent);

            $request->update([
                'status' => EmployeeRetentionRequest::STATUS_APPROVED,
                'operations_manager_status' => null,
                'employee_acknowledgment_status' => null,
                'employee_approved_at' => now(),
            ]);

            $this->payrollSyncService->createActiveSettingFromApprovedRequest(
                $request->fresh(), $actorUserId, $ipAddress, $userAgent
            );

            return $request->fresh(['approvedSetting', 'schedules']);
        });
    }

    public function cancelRequest(
        EmployeeRetentionRequest $request,
        string $reason,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $reason, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertTransition((string) $locked->status, EmployeeRetentionRequest::STATUS_CANCELLED);

            $old = $locked->getOriginal();
            $locked->update([
                'status' => EmployeeRetentionRequest::STATUS_CANCELLED,
                'cancelled_by_user_id' => $actorUserId,
                'cancelled_at' => now(),
                'cancelled_reason' => trim($reason),
            ]);

            $this->writeHistory(
                request: $locked->fresh(),
                action: 'cancelled',
                description: sprintf('Cancelled retention request: reference_no=%s, reason=%s.', $locked->reference_no, trim($reason)),
                oldValues: $old,
                newValues: $locked->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            $this->payrollSyncService->cancelPayrollSettingForRequest(
                request: $locked->fresh(),
                actorUserId: $actorUserId,
                reason: trim($reason),
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $locked->fresh(['approvedSetting']);
        });
    }

    public function markCompleted(
        EmployeeRetentionRequest $request,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequest {
        $actorUserId ??= Auth::id();

        return DB::transaction(function () use ($request, $actorUserId, $ipAddress, $userAgent) {
            $locked = EmployeeRetentionRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertTransition((string) $locked->status, EmployeeRetentionRequest::STATUS_COMPLETED);

            $old = $locked->getOriginal();
            $locked->update([
                'status' => EmployeeRetentionRequest::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            $this->writeHistory(
                request: $locked->fresh(),
                action: 'completed',
                description: sprintf('Completed retention request: reference_no=%s.', $locked->reference_no),
                oldValues: $old,
                newValues: $locked->fresh()->toArray(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            $this->payrollSyncService->completePayrollSettingForRequest(
                request: $locked->fresh(),
                actorUserId: $actorUserId,
                ipAddress: $ipAddress,
                userAgent: $userAgent
            );

            return $locked->fresh(['approvedSetting']);
        });
    }

    public function assertTransition(string $from, string $to): void
    {
        $allowed = self::TRANSITIONS[$from] ?? [];

        if (!in_array($to, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => sprintf('Invalid retention status transition: %s -> %s.', $from, $to),
            ]);
        }
    }

    public function writeHistory(
        EmployeeRetentionRequest $request,
        string $action,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): EmployeeRetentionRequestHistory {
        return EmployeeRetentionRequestHistory::create([
            'employee_retention_request_id' => (int) $request->id,
            'employee_id' => (int) $request->employee_id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'actor_user_id' => $actorUserId ?? Auth::id(),
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }

    public function generateReferenceNo(?int $year = null): string
    {
        return DB::transaction(fn () => $this->nextReferenceNo($year ?? (int) now()->year));
    }

    private function nextReferenceNo(int $year): string
    {
        DocumentSequence::query()->insertOrIgnore([
            'document_type' => self::DOCUMENT_TYPE_ATD,
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = DocumentSequence::query()
            ->where('document_type', self::DOCUMENT_TYPE_ATD)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();

        $sequence->last_number = (int) $sequence->last_number + 1;
        $sequence->save();

        return sprintf('%s-%04d-%06d', self::DOCUMENT_TYPE_ATD, $year, (int) $sequence->last_number);
    }

    private function validatedRequestPayload(array $data, int $employeeId): array
    {
        $deductionMethod = (string) ($data['deduction_method'] ?? $data['deduction_type'] ?? EmployeeRetentionRequest::TYPE_FIXED_AMOUNT);
        $deductionAmount = $deductionMethod === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT
            ? round((float) ($data['deduction_amount'] ?? 0), 2)
            : 0.0;
        $deductionPercentage = $deductionMethod === EmployeeRetentionRequest::TYPE_PERCENTAGE
            ? round((float) ($data['deduction_percentage'] ?? 0), 4)
            : null;
        $purpose = trim((string) ($data['purpose'] ?? ''));
        $modeOfPayment = (string) ($data['mode_of_payment'] ?? EmployeeRetentionRequest::MODE_PAYROLL_DEDUCTION);
        $frequency = $this->cutoffSchedule->normalizeFrequency((string) ($data['deduction_frequency'] ?? ''));
        $start = $this->cutoffSchedule->resolveNextAvailableForEmployee($employeeId, $frequency);
        $end = new PayrollCutoff((int) ($data['end_year'] ?? 0), (int) ($data['end_month'] ?? 0), (int) ($data['end_pay_period'] ?? 0));
        $schedule = $this->scheduleCalculator->schedule($start, $end, $frequency, $deductionMethod === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT ? $deductionAmount : null);
        $scheduleCount = count($schedule);
        $totalAmount = $deductionMethod === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT
            ? round($scheduleCount * $deductionAmount, 2)
            : null;

        if ($deductionMethod === EmployeeRetentionRequest::TYPE_FIXED_AMOUNT && $deductionAmount <= 0) {
            throw ValidationException::withMessages(['deduction_amount' => 'Retention deduction amount must be greater than zero.']);
        }

        if ($deductionMethod === EmployeeRetentionRequest::TYPE_PERCENTAGE && ($deductionPercentage <= 0 || $deductionPercentage > 100)) {
            throw ValidationException::withMessages(['deduction_percentage' => 'Retention percentage must be greater than zero and not more than 100%.']);
        }

        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'Retention purpose is required.']);
        }

        if (!in_array($deductionMethod, [EmployeeRetentionRequest::TYPE_FIXED_AMOUNT, EmployeeRetentionRequest::TYPE_PERCENTAGE], true)) {
            throw ValidationException::withMessages(['deduction_method' => 'Invalid retention deduction method.']);
        }

        if ($modeOfPayment !== EmployeeRetentionRequest::MODE_PAYROLL_DEDUCTION) {
            throw ValidationException::withMessages(['mode_of_payment' => 'Only payroll deduction mode is currently supported.']);
        }

        $requestOrigin = (string) ($data['request_origin'] ?? EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED);
        if (!in_array($requestOrigin, [
            EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED,
            EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED,
        ], true)) {
            throw ValidationException::withMessages(['request_origin' => 'Invalid retention request origin.']);
        }

        $retentionType = filled($data['retention_type'] ?? null) ? trim((string) $data['retention_type']) : null;
        if ($requestOrigin === EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED && $retentionType === null) {
            throw ValidationException::withMessages(['retention_type' => 'Retention type is required for HR-filed requests.']);
        }
        if ($retentionType !== null && !in_array($retentionType, [
            EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY,
            EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY,
        ], true)) {
            throw ValidationException::withMessages(['retention_type' => 'Invalid retention type.']);
        }
        if ($requestOrigin === EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED && $retentionType !== EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY) {
            throw ValidationException::withMessages(['retention_type' => 'Employee-filed Retention must be Discretionary.']);
        }

        return [
            'deduction_amount' => $deductionAmount,
            'deduction_percentage' => $deductionPercentage,
            'total_amount' => $totalAmount,
            'deduction_type' => $deductionMethod,
            'deduction_method' => $deductionMethod,
            'mode_of_payment' => $modeOfPayment,
            'payment_schedule' => $this->cutoffSchedule->label($frequency),
            'start_month' => $start->month,
            'start_year' => $start->year,
            'start_pay_period' => $start->cutoff,
            'end_month' => $end->month,
            'end_year' => $end->year,
            'end_pay_period' => $end->cutoff,
            'scheduled_installment_count' => $scheduleCount,
            'purpose' => $purpose,
            'request_origin' => $requestOrigin,
            'retention_type' => $retentionType,
            'deduction_start_date' => null,
            'deduction_frequency' => $frequency,
            'deduction_end_date' => null,
            'operations_manager_employee_id' => filled($data['operations_manager_employee_id'] ?? null)
                ? (int) $data['operations_manager_employee_id']
                : null,
            'department_approver_employee_id' => filled($data['department_approver_employee_id'] ?? null)
                ? (int) $data['department_approver_employee_id']
                : null,
            'department_approver_source' => filled($data['department_approver_source'] ?? null)
                ? trim((string) $data['department_approver_source'])
                : null,
            'noted_by_snapshot' => filled($data['noted_by_snapshot'] ?? null) ? trim((string) $data['noted_by_snapshot']) : null,
            'operations_manager_snapshot' => filled($data['operations_manager_snapshot'] ?? null) ? trim((string) $data['operations_manager_snapshot']) : null,
        ];
    }

    private function signatorySnapshots(array $payload): array
    {
        return array_filter([
            'noted_by_snapshot' => $payload['noted_by_snapshot'] ?? null,
            'operations_manager_snapshot' => $payload['operations_manager_snapshot'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function employeeSnapshots(EmployeeModel $employee): array
    {
        return [
            'employee_name_snapshot' => $employee->full_name,
            'employee_code_snapshot' => $employee->ecode,
            'department_snapshot' => $employee->department?->name,
            'position_snapshot' => $employee->position?->title ?? $employee->designation,
            'date_hired_snapshot' => $this->hiredDate($employee),
        ];
    }

    private function hiredDate(EmployeeModel $employee): ?string
    {
        foreach ([$employee->entrydate, $employee->dateperma, $employee->dateeffect] as $value) {
            if (!$value || $value === '0000-00-00') {
                continue;
            }

            try {
                return Carbon::parse($value)->toDateString();
            } catch (\Throwable) {
            }
        }

        return null;
    }
}
