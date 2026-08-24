<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DocumentSequence;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use Carbon\Carbon;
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
        private readonly RetentionPayrollSyncService $payrollSyncService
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
        $payload = $this->validatedRequestPayload($data);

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

    private function validatedRequestPayload(array $data): array
    {
        $deductionAmount = round((float) ($data['deduction_amount'] ?? 0), 2);
        $totalAmount = isset($data['total_amount']) && $data['total_amount'] !== ''
            ? round((float) $data['total_amount'], 2)
            : null;
        $purpose = trim((string) ($data['purpose'] ?? ''));
        $modeOfPayment = (string) ($data['mode_of_payment'] ?? EmployeeRetentionRequest::MODE_PAYROLL_DEDUCTION);
        $deductionType = (string) ($data['deduction_type'] ?? EmployeeRetentionRequest::TYPE_FIXED_AMOUNT);
        $startMonth = isset($data['start_month']) && $data['start_month'] !== '' ? (int) $data['start_month'] : null;
        $startYear = isset($data['start_year']) && $data['start_year'] !== '' ? (int) $data['start_year'] : null;
        $startPayPeriod = isset($data['start_pay_period']) && $data['start_pay_period'] !== '' ? (int) $data['start_pay_period'] : null;
        $frequency = (string) ($data['deduction_frequency'] ?? 'semi_monthly');

        if ($deductionAmount <= 0) {
            throw ValidationException::withMessages(['deduction_amount' => 'Retention deduction amount must be greater than zero.']);
        }

        if ($totalAmount !== null && $totalAmount < $deductionAmount) {
            throw ValidationException::withMessages(['total_amount' => 'Total retention amount must be greater than or equal to the deduction amount.']);
        }

        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'Retention purpose is required.']);
        }

        if (!in_array($frequency, ['semi_monthly', 'monthly_month_end', '15', '30'], true)) {
            throw ValidationException::withMessages(['deduction_frequency' => 'Invalid retention deduction frequency.']);
        }

        if ($deductionType !== EmployeeRetentionRequest::TYPE_FIXED_AMOUNT) {
            throw ValidationException::withMessages(['deduction_type' => 'Only fixed amount retention is currently supported.']);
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

        if (
            filled($data['deduction_start_date'] ?? null)
            && filled($data['deduction_end_date'] ?? null)
            && Carbon::parse($data['deduction_end_date'])->lt(Carbon::parse($data['deduction_start_date']))
        ) {
            throw ValidationException::withMessages(['deduction_end_date' => 'Deduction end date must be on or after the start date.']);
        }

        if ($startMonth !== null && ($startMonth < 1 || $startMonth > 12)) {
            throw ValidationException::withMessages(['start_month' => 'Start month must be between 1 and 12.']);
        }

        if ($startYear !== null && ($startYear < 2000 || $startYear > 2100)) {
            throw ValidationException::withMessages(['start_year' => 'Start year must be between 2000 and 2100.']);
        }

        if ($startPayPeriod !== null && !in_array($startPayPeriod, [1, 2], true)) {
            throw ValidationException::withMessages(['start_pay_period' => 'Start payroll period must be 1 or 2.']);
        }

        return [
            'deduction_amount' => $deductionAmount,
            'total_amount' => $totalAmount,
            'deduction_type' => $deductionType,
            'mode_of_payment' => $modeOfPayment,
            'payment_schedule' => filled($data['payment_schedule'] ?? null) ? trim((string) $data['payment_schedule']) : null,
            'start_month' => $startMonth,
            'start_year' => $startYear,
            'start_pay_period' => $startPayPeriod,
            'purpose' => $purpose,
            'request_origin' => $requestOrigin,
            'retention_type' => $retentionType,
            'deduction_start_date' => filled($data['deduction_start_date'] ?? null)
                ? Carbon::parse($data['deduction_start_date'])->toDateString()
                : null,
            'deduction_frequency' => $frequency === '30' ? 'monthly_month_end' : ($frequency === '15' ? 'semi_monthly' : $frequency),
            'deduction_end_date' => filled($data['deduction_end_date'] ?? null)
                ? Carbon::parse($data['deduction_end_date'])->toDateString()
                : null,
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
