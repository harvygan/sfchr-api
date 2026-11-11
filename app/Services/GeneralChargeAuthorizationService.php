<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DocumentSequence;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeHistory;
use App\Models\EmployeeAccountChargeSchedule;
use App\Models\EmployeeChargeAuthorizationHistory;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeChargeCategory;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Support\MoneyCents;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

final class GeneralChargeAuthorizationService
{
    private const DOCUMENT_TYPE = 'ATD_CHG';
    private const MAX_INSTALLMENTS = 1200;

    public function __construct(
        private readonly DepartmentApproverResolver $approverResolver,
        private readonly PayrollDeductionScheduleService $cutoffSchedule,
        private readonly ManualPayrollStartPeriodResolver $manualStartPeriodResolver,
        private readonly GeneralChargeAttachmentService $attachments,
    ) {}

    public function activeCategories(): Collection
    {
        return EmployeeChargeCategory::query()->where('is_active', true)->orderBy('sort_order')->orderBy('label')->get();
    }

    public function file(array $data, int $actorUserId): EmployeeChargeAuthorizationRequest
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $actorUserId, &$storedPaths): EmployeeChargeAuthorizationRequest {
                $employee = EmployeeModel::query()->whereKey((int) $data['employee_id'])->lockForUpdate()->firstOrFail();
                $terms = $this->normalizeTerms($data, (int) $data['employee_id']);
                $resolution = $this->approverResolver->resolveOrFail($employee, 'general_charge');
                $approver = $resolution->approver;
                $periods = $this->periods($terms, MoneyCents::fromDecimal($terms['total_amount']), (int) $terms['number_of_installments']);
                $first = $periods[0];

                $request = EmployeeChargeAuthorizationRequest::query()->create([
                    'reference_no' => $this->nextReference((int) now()->year),
                    'employee_id' => (int) $employee->id,
                    'category' => $terms['category'],
                    'description' => $terms['description'],
                    'filing_remarks' => trim((string) ($data['filing_remarks'] ?? '')) ?: null,
                    'incident_date' => $terms['incident_date'],
                    'total_amount' => $terms['total_amount'],
                    // Retained V1 storage fields remain populated for old readers;
                    // V2 semantics are governed by number_of_installments.
                    'deduction_method' => EmployeeChargeAuthorizationRequest::METHOD_FIXED_INSTALLMENT,
                    'installment_amount' => MoneyCents::toDecimal($first['amount_cents']),
                    'number_of_installments' => (int) $terms['number_of_installments'],
                    'frequency' => $terms['frequency'],
                    'payroll_coverage_type' => $terms['payroll_coverage_type'],
                    'start_year' => $terms['start_year'],
                    'start_month' => $terms['start_month'],
                    'start_cutoff' => $terms['start_cutoff'],
                    'start_week' => $terms['start_week'],
                    'status' => EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT,
                    'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL,
                    'department_approver_employee_id' => (int) $approver->id,
                    'department_approver_assignment_id' => $resolution->assignment?->id,
                    'department_approver_source' => $resolution->approverType,
                    'department_approver_snapshot' => [
                        'employee_id' => (int) $approver->id,
                        'employee_code' => $approver->ecode,
                        'name' => $approver->full_name,
                        'department_id' => (int) ($employee->dept ?? 0),
                        'branch_id' => (int) ($employee->branch ?? 0),
                        'resolved_at' => now()->toIso8601String(),
                        'resolution' => $resolution->toArray(),
                    ],
                    'department_approval_status' => 'pending',
                    'filed_by_user_id' => $actorUserId,
                    'filed_at' => now(),
                    'frozen_terms' => $terms,
                ]);

                $document = $data['supporting_document'] ?? null;
                if ($document instanceof UploadedFile) {
                    $attachment = $this->attachments->store($request, $document, $actorUserId);
                    $storedPaths[] = $attachment->storage_path;
                }

                $this->history($request, 'filed', null, $request->status, null, $request->workflow_stage, 'Account Charge filed for Department Approver review.', $actorUserId, metadata: ['department_approver_employee_id' => (int) $approver->id]);

                return $request->fresh(['employee', 'filedBy', 'departmentApprover', 'supportingDocument']);
            }, 3);
        } catch (Throwable $exception) {
            foreach (array_unique($storedPaths) as $path) {
                $this->attachments->deletePath($path);
            }
            throw $exception;
        }
    }

    /** @return list<array<string, mixed>> */
    public function preview(array $data): array
    {
        $terms = $this->normalizeTerms($data, (int) ($data['employee_id'] ?? 0), false);
        return $this->previewPeriodsFromTerms($terms);
    }

    public function previewPeriodsFromTerms(array $terms): array
    {
        if (isset($terms['number_of_installments'])) {
            $periods = $this->periods($terms, MoneyCents::fromDecimal((string) $terms['total_amount']), (int) $terms['number_of_installments']);
        } else {
            // Preserve already-filed V1 requests and their frozen terms.
            $periods = $this->legacyPeriods($terms);
        }

        return array_map(static fn (array $period): array => [
            ...$period,
            'amount' => MoneyCents::toDecimal((int) $period['amount_cents']),
        ], $periods);
    }

    public function approveDepartment(int $requestId, int $approverEmployeeId, int $actorUserId, ?string $remarks, ?string $ip, ?string $userAgent): EmployeeChargeAuthorizationRequest
    {
        return DB::transaction(function () use ($requestId, $approverEmployeeId, $actorUserId, $remarks, $ip, $userAgent): EmployeeChargeAuthorizationRequest {
            $request = EmployeeChargeAuthorizationRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();
            $this->assertDepartmentActionable($request, $approverEmployeeId);
            $oldStatus = (string) $request->status;
            $oldStage = (string) $request->workflow_stage;
            $request->update([
                'status' => EmployeeChargeAuthorizationRequest::STATUS_PENDING,
                'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION,
                'department_approval_status' => 'approved',
                'department_approved_by_employee_id' => $approverEmployeeId,
                'department_action_user_id' => $actorUserId,
                'department_decided_at' => now(),
                'department_approval_remarks' => trim((string) $remarks) ?: null,
                'department_action_ip' => $ip,
                'department_action_user_agent' => $userAgent,
            ]);
            $this->history($request, 'department_approved', $oldStatus, $request->status, $oldStage, $request->workflow_stage, $remarks, $actorUserId, $ip, $userAgent, ['approver_employee_id' => $approverEmployeeId]);
            return $request->fresh(['employee', 'departmentApprover']);
        }, 3);
    }

    public function rejectDepartment(int $requestId, int $approverEmployeeId, int $actorUserId, string $reason, ?string $ip, ?string $userAgent): EmployeeChargeAuthorizationRequest
    {
        $reason = trim($reason);
        if ($reason === '') throw ValidationException::withMessages(['rejection_reason' => 'A disapproval reason is required.']);

        return DB::transaction(function () use ($requestId, $approverEmployeeId, $actorUserId, $reason, $ip, $userAgent): EmployeeChargeAuthorizationRequest {
            $request = EmployeeChargeAuthorizationRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();
            $this->assertDepartmentActionable($request, $approverEmployeeId);
            $oldStatus = (string) $request->status;
            $oldStage = (string) $request->workflow_stage;
            $request->update([
                'status' => EmployeeChargeAuthorizationRequest::STATUS_REJECTED,
                'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_COMPLETED,
                'department_approval_status' => 'rejected',
                'department_approved_by_employee_id' => $approverEmployeeId,
                'department_action_user_id' => $actorUserId,
                'department_decided_at' => now(),
                'department_approval_remarks' => $reason,
                'department_action_ip' => $ip,
                'department_action_user_agent' => $userAgent,
            ]);
            $this->history($request, 'department_rejected', $oldStatus, $request->status, $oldStage, $request->workflow_stage, $reason, $actorUserId, $ip, $userAgent, ['approver_employee_id' => $approverEmployeeId]);
            return $request->fresh(['employee', 'departmentApprover']);
        }, 3);
    }

    public function authorize(int $requestId, int $employeeId, int $actorUserId, ?string $ip, ?string $userAgent, ?string $employeeRemarks = null): EmployeeChargeAuthorizationRequest
    {
        return DB::transaction(function () use ($requestId, $employeeId, $actorUserId, $ip, $userAgent, $employeeRemarks): EmployeeChargeAuthorizationRequest {
            $request = EmployeeChargeAuthorizationRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ((int) $request->employee_id !== $employeeId) abort(404);
            if ($request->status === EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED && $request->employee_account_charge_id) {
                return $request->fresh(['accountCharge.schedules']);
            }
            if (! $request->isEmployeeActionable()) {
                throw ValidationException::withMessages(['request' => 'This request is no longer available for authorization.']);
            }

            $terms = $request->frozen_terms ?: $this->termsFromRequest($request);
            $periods = $this->previewPeriodsFromTerms($terms);
            $deduction = DB::table('deduction')->where('code', 'GENERAL_EMPLOYEE_CHARGE')->orderBy('id')->first();
            if (! $deduction) throw new \LogicException('The General Employee Charge payroll deduction configuration is missing. Apply the General Charge workflow migration first.');

            $last = end($periods);
            $first = $periods[0];
            $amountCents = MoneyCents::fromDecimal((string) $request->total_amount);
            $frequency = (string) ($terms['frequency'] ?? $request->frequency);
            $isWeekly = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY;
            $chargeFrequency = $isWeekly ? EmployeeAccountCharge::FREQUENCY_WEEKLY : EmployeeAccountCharge::FREQUENCY_SEMI_MONTHLY;
            $charge = EmployeeAccountCharge::query()->create([
                'employee_id' => $employeeId,
                'source_type' => EmployeeAccountCharge::SOURCE_GENERAL_CHARGE,
                'source_id' => (int) $request->id,
                'deduction_id' => (int) $deduction->id,
                'original_amount' => MoneyCents::toDecimal($amountCents),
                'approved_amount' => MoneyCents::toDecimal($amountCents),
                'paid_amount' => '0.00',
                'remaining_balance' => MoneyCents::toDecimal($amountCents),
                'deduction_per_payroll' => MoneyCents::toDecimal((int) $first['amount_cents']),
                'amortization_basis' => 'fixed_installment',
                'number_of_payments' => count($periods),
                'successful_deduction_count' => 0,
                'skipped_payroll_count' => 0,
                'additional_recurring_deduction' => '0.00',
                'carryover_amount' => '0.00',
                'deduction_interval_days' => $isWeekly ? 7 : 15,
                'deduction_frequency' => $chargeFrequency,
                'schedule_mode' => 'canonical_cutoff',
                'start_month' => (int) $first['month'],
                'start_year' => (int) $first['year'],
                'start_pay_period' => (int) $first['payroll_period'],
                'end_month' => (int) $last['month'],
                'end_year' => (int) $last['year'],
                'end_pay_period' => (int) $last['payroll_period'],
                'status' => EmployeeAccountCharge::STATUS_ACTIVE,
                'authorized_for_deduction' => true,
                'authorized_at' => now(),
                'authorized_by_user_id' => $actorUserId,
                'remarks' => $request->description,
                'created_by' => $request->filed_by_user_id,
                'updated_by' => $actorUserId,
            ]);

            $remaining = $amountCents;
            foreach ($periods as $index => $period) {
                $remaining = max(0, $remaining - (int) $period['amount_cents']);
                EmployeeAccountChargeSchedule::query()->create([
                    'employee_account_charge_id' => (int) $charge->id,
                    'installment_sequence' => $index + 1,
                    'payroll_month' => (int) $period['month'],
                    'payroll_year' => (int) $period['year'],
                    'payroll_period' => (int) $period['payroll_period'],
                    'payroll_coverage_type' => $isWeekly ? 'weekly' : 'cutoff',
                    'scheduled_amount' => MoneyCents::toDecimal((int) $period['amount_cents']),
                    'normal_amount' => MoneyCents::toDecimal((int) $period['amount_cents']),
                    'deducted_amount' => '0.00',
                    'remaining_after' => MoneyCents::toDecimal($remaining),
                    'status' => EmployeeAccountChargeSchedule::STATUS_PENDING,
                    'due_date' => $period['canonical_date'],
                ]);
            }

            $oldStatus = (string) $request->status;
            $oldStage = (string) $request->workflow_stage;
            $request->update([
                'status' => EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
                'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_PAYROLL_OBLIGATION,
                'employee_decision' => EmployeeChargeAuthorizationRequest::DECISION_AUTHORIZE,
                'employee_decided_at' => now(),
                'employee_decision_user_id' => $actorUserId,
                'employee_remarks' => $employeeRemarks,
                'employee_decision_ip' => $ip,
                'employee_decision_user_agent' => $userAgent,
                'authorization_statement_version' => EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT_VERSION,
                'authorization_statement' => EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT,
                'employee_account_charge_id' => (int) $charge->id,
            ]);
            $charge->update(['authorized_at' => $request->employee_decided_at]);
            EmployeeAccountChargeHistory::query()->create([
                'employee_account_charge_id' => (int) $charge->id,
                'employee_id' => $employeeId,
                'action' => 'general_charge_activated',
                'description' => 'Account Charge activated after Department Approval and employee Authorization to Deduct.',
                'old_values' => null,
                'new_values' => ['request_id' => (int) $request->id, 'reference_no' => $request->reference_no, 'status' => $charge->status],
                'actor_user_id' => $actorUserId,
                'created_at' => now(),
            ]);
            $this->history($request, 'employee_authorized', $oldStatus, $request->status, $oldStage, $request->workflow_stage, 'Employee authorized the frozen terms and the financial charge was activated.', $actorUserId, $ip, $userAgent, ['employee_account_charge_id' => (int) $charge->id, 'terms' => $terms]);

            return $request->fresh(['employee', 'filedBy', 'accountCharge.schedules', 'histories.actorUser']);
        }, 3);
    }

    public function decline(int $requestId, int $employeeId, int $actorUserId, string $reason, ?string $ip, ?string $userAgent): EmployeeChargeAuthorizationRequest
    {
        return DB::transaction(function () use ($requestId, $employeeId, $actorUserId, $reason, $ip, $userAgent): EmployeeChargeAuthorizationRequest {
            $request = EmployeeChargeAuthorizationRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ((int) $request->employee_id !== $employeeId) abort(404);
            if (! $request->isEmployeeActionable()) throw ValidationException::withMessages(['request' => 'This request is no longer available for a decision.']);
            $oldStatus = (string) $request->status;
            $oldStage = (string) $request->workflow_stage;
            $request->update([
                'status' => EmployeeChargeAuthorizationRequest::STATUS_DECLINED,
                'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_COMPLETED,
                'employee_decision' => EmployeeChargeAuthorizationRequest::DECISION_DECLINE,
                'employee_decided_at' => now(),
                'employee_decision_user_id' => $actorUserId,
                'employee_remarks' => trim($reason),
                'employee_decision_ip' => $ip,
                'employee_decision_user_agent' => $userAgent,
            ]);
            $this->history($request, 'employee_declined', $oldStatus, $request->status, $oldStage, $request->workflow_stage, $reason, $actorUserId, $ip, $userAgent);
            return $request->fresh(['histories.actorUser']);
        }, 3);
    }

    public function cancel(int $requestId, int $actorUserId, string $reason, ?string $ip, ?string $userAgent): EmployeeChargeAuthorizationRequest
    {
        return DB::transaction(function () use ($requestId, $actorUserId, $reason, $ip, $userAgent): EmployeeChargeAuthorizationRequest {
            $request = EmployeeChargeAuthorizationRequest::query()->whereKey($requestId)->lockForUpdate()->firstOrFail();
            $cancellable = in_array($request->workflow_stage, [EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL, EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION], true)
                && in_array($request->status, [EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT, EmployeeChargeAuthorizationRequest::STATUS_PENDING], true)
                && $request->employee_account_charge_id === null;
            if (! $cancellable) throw ValidationException::withMessages(['request' => 'Only a pending Account Charge request can be cancelled.']);
            $oldStatus = (string) $request->status;
            $oldStage = (string) $request->workflow_stage;
            $request->update([
                'status' => EmployeeChargeAuthorizationRequest::STATUS_CANCELLED,
                'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_COMPLETED,
                'cancelled_by_user_id' => $actorUserId,
                'cancelled_at' => now(),
                'cancelled_reason' => trim($reason),
            ]);
            $this->history($request, 'cancelled', $oldStatus, $request->status, $oldStage, $request->workflow_stage, $reason, $actorUserId, $ip, $userAgent);
            return $request->fresh(['histories.actorUser']);
        }, 3);
    }

    public function completeForPaidCharge(EmployeeAccountCharge $charge): void
    {
        if ($charge->source_type !== EmployeeAccountCharge::SOURCE_GENERAL_CHARGE || MoneyCents::fromDecimal((string) $charge->remaining_balance) > 0) return;
        $request = EmployeeChargeAuthorizationRequest::query()->where('employee_account_charge_id', $charge->id)->lockForUpdate()->first();
        if (! $request || $request->status !== EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED) return;
        $oldStatus = (string) $request->status;
        $oldStage = (string) $request->workflow_stage;
        $request->update(['status' => EmployeeChargeAuthorizationRequest::STATUS_COMPLETED, 'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_COMPLETED, 'completed_at' => now()]);
        $this->history($request, 'charge_completed', $oldStatus, $request->status, $oldStage, $request->workflow_stage, 'Account Charge was fully paid through released payroll deductions.', Auth::id());
    }

    public function reopenAfterPayrollReversal(EmployeeAccountCharge $charge, ?int $actorUserId = null): void
    {
        if ($charge->source_type !== EmployeeAccountCharge::SOURCE_GENERAL_CHARGE
            || MoneyCents::fromDecimal((string) $charge->remaining_balance) <= 0) {
            return;
        }

        $request = EmployeeChargeAuthorizationRequest::query()
            ->where('employee_account_charge_id', $charge->id)
            ->lockForUpdate()
            ->first();
        if (! $request || $request->status !== EmployeeChargeAuthorizationRequest::STATUS_COMPLETED) {
            return;
        }

        $oldStatus = (string) $request->status;
        $oldStage = (string) $request->workflow_stage;
        $request->update([
            'status' => EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
            'workflow_stage' => EmployeeChargeAuthorizationRequest::STAGE_PAYROLL_OBLIGATION,
            'completed_at' => null,
        ]);

        $this->history(
            $request,
            'payroll_reversal_reopened',
            $oldStatus,
            $request->status,
            $oldStage,
            $request->workflow_stage,
            'Reopened because a released payroll deduction was reversed during payroll unrelease.',
            $actorUserId ?? Auth::id(),
            metadata: ['employee_account_charge_id' => (int) $charge->id]
        );
    }

    /** @return array<string, mixed> */
    private function normalizeTerms(array $data, ?int $employeeId = null, bool $requireFilingMetadata = true): array
    {
        $category = EmployeeChargeCategory::query()->where('code', (string) ($data['category'] ?? ''))->where('is_active', true)->first();
        if ($requireFilingMetadata && ! $category) throw ValidationException::withMessages(['category' => 'Select an active Account Charge category.']);
        $description = trim((string) ($data['description'] ?? ''));
        if ($requireFilingMetadata && $description === '') throw ValidationException::withMessages(['description' => 'Enter the reason for the charge.']);

        try {
            $amountCents = MoneyCents::fromDecimal((string) ($data['total_amount'] ?? ''));
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['total_amount' => 'Enter a positive amount with no more than two decimal places.']);
        }
        $installments = filter_var($data['number_of_installments'] ?? null, FILTER_VALIDATE_INT);
        if ($amountCents <= 0 || $installments === false || $installments < 1 || $installments > self::MAX_INSTALLMENTS || $installments > $amountCents) {
            throw ValidationException::withMessages(['number_of_installments' => 'The number of installments must be a positive integer and cannot exceed the total number of available cents.']);
        }
        $rawFrequency = (string) ($data['frequency'] ?? '');
        $frequency = $this->normalizeCoverageFrequency($rawFrequency);
        if (! in_array($frequency, [EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR, EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY], true)) {
            throw ValidationException::withMessages(['frequency' => 'Select Regular Cut-off or Weekly Cut-off.']);
        }
        $hasNewScheduleFields = array_key_exists('auto_start_period', $data)
            || array_key_exists('start_pay_period', $data)
            || array_key_exists('regular_periods', $data)
            || array_key_exists('weekly_periods', $data);
        $isAutomatic = $this->usesAutomaticStart($data);
        if (array_key_exists('payroll_coverage_type', $data)) {
            $expectedCoverage = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff';
            if ((string) $data['payroll_coverage_type'] !== $expectedCoverage) {
                throw ValidationException::withMessages(['payroll_coverage_type' => 'The selected payroll coverage does not match the deduction frequency.']);
            }
        }
        $legacyRegularPeriods = match ($rawFrequency) {
            EmployeeChargeAuthorizationRequest::FREQUENCY_MONTHLY_FIRST_CUTOFF => [1],
            EmployeeChargeAuthorizationRequest::FREQUENCY_MONTHLY_MONTH_END => [2],
            default => null,
        };
        $regularPeriods = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR
            ? (array_key_exists('regular_periods', $data)
                ? $this->normalizeRegularPeriods($data['regular_periods'] ?? null, true)
                : ($hasNewScheduleFields
                    ? $this->normalizeRegularPeriods(null, true)
                    : ($legacyRegularPeriods ?? [1, 2])))
            : [];
        $weeklyPeriods = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
            ? $this->normalizeWeeklyPeriods($data['weekly_periods'] ?? null, $hasNewScheduleFields || array_key_exists('weekly_periods', $data))
            : [];
        $deductionFrequency = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
            ? PayrollDeductionScheduleService::FREQUENCY_WEEKLY
            : $this->regularFrequency($regularPeriods);

        $start = $this->resolveStartPeriod(
            data: $data,
            employeeId: $employeeId,
            frequency: $frequency,
            deductionFrequency: $deductionFrequency,
            regularPeriods: $regularPeriods,
            weeklyPeriods: $weeklyPeriods,
            enforceNewRules: $hasNewScheduleFields,
        );
        $year = $start->year;
        $month = $start->month;
        $cutoff = $start instanceof PayrollCutoff ? $start->cutoff : null;
        $week = $start instanceof WeeklyPayrollPeriod ? $start->period : null;
        $terms = [
            'version' => 2,
            'category' => $category?->code ?? (string) ($data['category'] ?? ''),
            'category_label' => $category?->label ?? '',
            'description' => $description,
            'incident_date' => trim((string) ($data['incident_date'] ?? '')) ?: null,
            'total_amount' => MoneyCents::toDecimal($amountCents),
            'number_of_installments' => (int) $installments,
            'frequency' => $frequency,
            'payroll_coverage_type' => $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? 'weekly' : 'cutoff',
            'deduction_frequency' => $deductionFrequency,
            'regular_periods' => $regularPeriods,
            'weekly_periods' => $weeklyPeriods,
            'auto_start_period' => $isAutomatic,
            'start_period_mode' => $isAutomatic ? 'automatic' : 'manual',
            'start_year' => $year,
            'start_month' => $month,
            'start_cutoff' => $cutoff,
            'start_week' => $week,
            'start_pay_period' => $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? $week : $cutoff,
        ];
        $periods = $this->periods($terms, $amountCents, (int) $installments);
        $terms['installment_amount'] = MoneyCents::toDecimal((int) $periods[0]['amount_cents']);
        $terms['schedule'] = array_map(static fn (array $row): array => [
            'year' => $row['year'], 'month' => $row['month'], 'cutoff' => $row['cutoff'], 'week' => $row['week'],
            'payroll_period' => $row['payroll_period'], 'label' => $row['label'], 'amount' => MoneyCents::toDecimal((int) $row['amount_cents']),
        ], $periods);
        return $terms;
    }

    private function normalizeCoverageFrequency(string $frequency): string
    {
        return match ($frequency) {
            EmployeeChargeAuthorizationRequest::FREQUENCY_SEMI_MONTHLY,
            EmployeeChargeAuthorizationRequest::FREQUENCY_MONTHLY_FIRST_CUTOFF,
            EmployeeChargeAuthorizationRequest::FREQUENCY_MONTHLY_MONTH_END => EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            default => $frequency,
        };
    }

    /** @return list<int> */
    private function normalizeRegularPeriods(?array $periods, bool $required): array
    {
        if ($periods === null && ! $required) {
            return [1, 2];
        }

        $normalized = array_values(array_unique(array_map('intval', $periods ?? [])));
        sort($normalized);
        $normalized = array_values(array_filter($normalized, static fn (int $period): bool => in_array($period, [1, 2], true)));
        if ($required && $normalized === []) {
            throw ValidationException::withMessages(['regular_periods' => 'Select 15th Cut-off, 30th Cut-off, or both Cut-offs.']);
        }

        return $normalized ?: [1, 2];
    }

    /** @return list<int> */
    private function normalizeWeeklyPeriods(?array $periods, bool $required): array
    {
        // V2 exposes weeks 1–4 like Retention. Legacy V1 frozen terms without
        // an explicit selection continue to recognize the fifth canonical week.
        if ($periods === null && ! $required) {
            return [1, 2, 3, 4, 5];
        }

        $normalized = array_values(array_unique(array_map('intval', $periods ?? [])));
        sort($normalized);
        $normalized = array_values(array_filter($normalized, static fn (int $period): bool => $period >= 1 && $period <= 4));
        if ($required && $normalized === []) {
            throw ValidationException::withMessages(['weekly_periods' => 'Select at least one weekly deduction week.']);
        }

        return $normalized ?: [1, 2, 3, 4, 5];
    }

    private function regularFrequency(array $periods): string
    {
        return match ($periods) {
            [1] => PayrollDeductionScheduleService::FREQUENCY_MONTHLY_FIRST_CUTOFF,
            [2] => PayrollDeductionScheduleService::FREQUENCY_MONTHLY_MONTH_END,
            [1, 2] => PayrollDeductionScheduleService::FREQUENCY_SEMI_MONTHLY,
            default => throw ValidationException::withMessages(['regular_periods' => 'Select a valid regular deduction frequency.']),
        };
    }

    private function usesAutomaticStart(array $data): bool
    {
        return array_key_exists('auto_start_period', $data)
            && filter_var($data['auto_start_period'], FILTER_VALIDATE_BOOLEAN) === true;
    }

    private function resolveStartPeriod(
        array $data,
        ?int $employeeId,
        string $frequency,
        string $deductionFrequency,
        array $regularPeriods,
        array $weeklyPeriods,
        bool $enforceNewRules,
    ): PayrollCutoff|WeeklyPayrollPeriod {
        if ($this->usesAutomaticStart($data)) {
            if (! $employeeId) {
                throw ValidationException::withMessages(['employee_id' => 'Select an employee before using automatic Start Period.']);
            }

            return $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
                ? $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee($employeeId, null, null, $weeklyPeriods)
                : $this->cutoffSchedule->resolveNextAvailableForEmployee($employeeId, $deductionFrequency);
        }

        $monthValue = $data['start_month'] ?? $data['start_period'] ?? null;
        $periodValue = $data['start_pay_period']
            ?? ($frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? ($data['start_week'] ?? null) : ($data['start_cutoff'] ?? null));
        $start = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
            ? $this->manualStartPeriodResolver->resolve('weekly', $monthValue, $periodValue)
            : $this->manualStartPeriodResolver->resolve('cutoff', $monthValue, $periodValue);

        if ($frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY) {
            $this->manualStartPeriodResolver->assertSelected($frequency, $start, array_map(static fn (int $period): int => $period + 3, $weeklyPeriods));
        } else {
            $this->manualStartPeriodResolver->assertSelected('cutoff', $start, $regularPeriods);
        }

        if ($enforceNewRules && $employeeId) {
            $earliest = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
                ? $this->cutoffSchedule->resolveNextAvailableWeeklyForEmployee($employeeId, null, null, $weeklyPeriods)
                : $this->cutoffSchedule->resolveNextAvailableForEmployee($employeeId, $deductionFrequency);
            if ($start->compare($earliest) < 0) {
                throw ValidationException::withMessages(['start_month' => 'The selected Start Period is earlier than the earliest eligible payroll period for this employee.']);
            }

            $released = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY
                ? $this->cutoffSchedule->isReleasedForEmployee($employeeId, $start->period + 3, 'weekly', $start->year, $start->month)
                : $this->cutoffSchedule->isReleasedForEmployee($employeeId, $start);
            if ($released) {
                throw ValidationException::withMessages(['start_pay_period' => 'The selected Start Period has already been released for this employee.']);
            }
        }

        return $start;
    }

    /** @return list<array<string, mixed>> */
    private function periods(array $terms, int $totalCents, int $count): array
    {
        if ($count < 1 || $count > self::MAX_INSTALLMENTS || $count > $totalCents) throw ValidationException::withMessages(['number_of_installments' => 'Invalid installment count.']);
        $frequency = (string) $terms['frequency'];
        $year = (int) $terms['start_year'];
        $month = (int) $terms['start_month'];
        $base = intdiv($totalCents, $count);
        $remainder = $totalCents % $count;
        $rows = [];
        if ($frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY) {
            $cursor = new WeeklyPayrollPeriod($year, $month, (int) $terms['start_week']);
            while (count($rows) < $count) {
                $eligibleWeeks = array_map('intval', (array) ($terms['weekly_periods'] ?? [1, 2, 3, 4, 5]));
                if ($cursor->hasCanonicalOccurrence() && in_array($cursor->period, $eligibleWeeks, true)) {
                    $index = count($rows);
                    $amount = $base + ($index === $count - 1 ? $remainder : 0);
                    $rows[] = [
                        'year' => $cursor->year, 'month' => $cursor->month, 'cutoff' => null, 'week' => $cursor->period,
                        'payroll_period' => $cursor->period + 3, 'payroll_coverage_type' => 'weekly',
                        'canonical_date' => $cursor->canonicalDate(), 'label' => $cursor->label(), 'amount_cents' => $amount,
                    ];
                }
                $cursor = $cursor->next();
            }
            return $rows;
        }

        $cursor = new PayrollCutoff($year, $month, (int) $terms['start_cutoff']);
        $eligibleCutoffs = array_map('intval', (array) ($terms['regular_periods'] ?? [1, 2]));
        while (count($rows) < $count) {
            if (! in_array($cursor->cutoff, $eligibleCutoffs, true)) {
                $cursor = $cursor->next();
                continue;
            }
            $index = count($rows);
            $amount = $base + ($index === $count - 1 ? $remainder : 0);
            $rows[] = [
                'year' => $cursor->year, 'month' => $cursor->month, 'cutoff' => $cursor->cutoff, 'week' => null,
                'payroll_period' => $cursor->cutoff, 'payroll_coverage_type' => 'cutoff',
                'canonical_date' => $cursor->canonicalDate(), 'label' => str_replace('Cutoff', 'Cut-off', $cursor->label()), 'amount_cents' => $amount,
            ];
            $cursor = $cursor->next();
        }
        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function legacyPeriods(array $terms): array
    {
        $frequency = (string) ($terms['frequency'] ?? EmployeeChargeAuthorizationRequest::FREQUENCY_SEMI_MONTHLY);
        $amount = MoneyCents::fromDecimal((string) ($terms['total_amount'] ?? '0'));
        $installment = ($terms['deduction_method'] ?? null) === EmployeeChargeAuthorizationRequest::METHOD_ONE_TIME
            ? $amount : MoneyCents::fromDecimal((string) ($terms['installment_amount'] ?? '0'));
        if ($amount <= 0 || $installment <= 0) return [];
        $cursor = new PayrollCutoff((int) $terms['start_year'], (int) $terms['start_month'], (int) $terms['start_cutoff']);
        $rows = [];
        for ($remaining = $amount; $remaining > 0 && count($rows) < self::MAX_INSTALLMENTS;) {
            $eligible = match ($frequency) {
                EmployeeChargeAuthorizationRequest::FREQUENCY_MONTHLY_FIRST_CUTOFF => $cursor->cutoff === 1,
                EmployeeChargeAuthorizationRequest::FREQUENCY_MONTHLY_MONTH_END => $cursor->cutoff === 2,
                default => true,
            };
            if ($eligible) {
                $due = min($remaining, $installment);
                $rows[] = ['year' => $cursor->year, 'month' => $cursor->month, 'cutoff' => $cursor->cutoff, 'week' => null,
                    'payroll_period' => $cursor->cutoff, 'payroll_coverage_type' => 'cutoff', 'canonical_date' => $cursor->canonicalDate(),
                    'label' => str_replace('Cutoff', 'Cut-off', $cursor->label()), 'amount_cents' => $due];
                $remaining -= $due;
                if (($terms['deduction_method'] ?? null) === EmployeeChargeAuthorizationRequest::METHOD_ONE_TIME) break;
            }
            $cursor = $cursor->next();
        }
        if ($remaining > 0) throw ValidationException::withMessages(['schedule' => 'The legacy frozen schedule could not be reconciled.']);
        return $rows;
    }

    private function termsFromRequest(EmployeeChargeAuthorizationRequest $request): array
    {
        if (is_array($request->frozen_terms) && $request->frozen_terms !== []) return $request->frozen_terms;
        return [
            'category' => $request->category, 'category_label' => $request->categoryLabel(), 'description' => $request->description,
            'incident_date' => optional($request->incident_date)->toDateString(), 'total_amount' => (string) $request->total_amount,
            'deduction_method' => $request->deduction_method, 'installment_amount' => $request->installment_amount,
            'frequency' => $request->frequency, 'start_year' => (int) $request->start_year,
            'start_month' => (int) $request->start_month, 'start_cutoff' => (int) $request->start_cutoff,
        ];
    }

    private function assertDepartmentActionable(EmployeeChargeAuthorizationRequest $request, int $approverEmployeeId): void
    {
        $isAssignedApprover = (int) $request->department_approver_employee_id === $approverEmployeeId;
        $approver = EmployeeModel::query()->find($approverEmployeeId);
        $isConfiguredApprover = $request->department_approver_source !== null
            && $approver
            && $this->approverResolver->isConfiguredApproverForEmployee(
                $approver,
                (int) $request->employee_id,
                'general_charge'
            );
        if (! $isAssignedApprover && ! $isConfiguredApprover) abort(404);
        if (! $request->isDepartmentActionable()) throw ValidationException::withMessages(['request' => 'This Account Charge is no longer awaiting Department Approval.']);
    }

    private function nextReference(int $year): string
    {
        DocumentSequence::query()->insertOrIgnore(['document_type' => self::DOCUMENT_TYPE, 'year' => $year, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $sequence = DocumentSequence::query()->where('document_type', self::DOCUMENT_TYPE)->where('year', $year)->lockForUpdate()->firstOrFail();
        $sequence->last_number = (int) $sequence->last_number + 1;
        $sequence->save();
        return sprintf('ATD-CHG-%04d-%06d', $year, (int) $sequence->last_number);
    }

    private function history(EmployeeChargeAuthorizationRequest $request, string $event, ?string $oldStatus, ?string $newStatus, ?string $oldStage, ?string $newStage, ?string $remarks, ?int $actorUserId, ?string $ip = null, ?string $userAgent = null, ?array $metadata = null): void
    {
        EmployeeChargeAuthorizationHistory::query()->create([
            'request_id' => (int) $request->id, 'employee_id' => (int) $request->employee_id,
            'event' => $event, 'old_status' => $oldStatus, 'new_status' => $newStatus,
            'old_stage' => $oldStage, 'new_stage' => $newStage, 'remarks' => $remarks,
            'metadata' => $metadata, 'actor_user_id' => $actorUserId, 'ip_address' => $ip,
            'user_agent' => $userAgent, 'created_at' => now(),
        ]);
    }
}
