<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeDeduction;
use App\Models\EmployeeAccountChargeSchedule;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeRetentionSchedule;
use App\Models\EmployeeRetentionSetting;
use App\Models\EmployeeRetentionTransaction;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanSchedule;
use App\Models\GovernmentLoanTransaction;
use App\Models\PayrollDeductionArrear;
use App\Models\PayrollDeductionArrearResolution;
use App\Services\Payroll\EmployeeAccountChargeDeductionService as CashAdvanceDeductions;
use App\Services\Payroll\EmployeeRetentionDeductionService as RetentionDeductions;
use App\ValueObjects\Payroll\PayrollDeductionArrearRequest;
use App\ValueObjects\Payroll\PayrollDeductionArrearSource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/** Finalizes the frozen protected payroll snapshot atomically for one employee. */
final class PayrollProtectedDeductionFinalizationService
{
    public function __construct(
        private readonly PayrollDeductionArrearsService $arrears,
        private readonly GovernmentLoanDeductionService $governmentLoans,
        private readonly CashAdvanceDeductions $cashAdvances,
        private readonly RetentionDeductions $retention,
    ) {
    }

    /** @return array{row_count:int,already_released:bool} */
    public function releaseEmployeeScope(int $employeeId, array $filters): array
    {
        return DB::transaction(function () use ($employeeId, $filters): array {
            $this->lockEmployee($employeeId);
            $rows = $this->scopeQuery($employeeId, $filters)->orderBy('paytype')->orderBy('payid')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                throw new LogicException('No generated payroll rows exist for the selected employee and payroll scope.');
            }

            $releasedCount = $rows->filter(fn (object $row): bool => (int) ($row->payrel ?? 0) === 1)->count();
            if ($releasedCount === $rows->count()) {
                return ['row_count' => $rows->count(), 'already_released' => true];
            }
            if ($releasedCount > 0) {
                throw new LogicException('This employee has a partially released payroll scope. Review it before continuing.');
            }

            $actions = [];
            foreach ($rows as $row) {
                $snapshotActions = $this->snapshotActions($row);
                if ($snapshotActions !== null) {
                    foreach ($snapshotActions as $action) {
                        $actions[] = $this->validateAction($action);
                    }
                    continue;
                }

                $this->verifyLegacyPosting($row);
            }

            $this->finalizeActions($actions);

            $updated = $this->scopeQuery($employeeId, $filters)
                ->where(function (Builder $query): void {
                    $query->whereNull('payrel')->orWhere('payrel', '<>', 1);
                })
                ->update(['payrel' => 1]);

            if ($updated !== $rows->count()) {
                throw new LogicException('The payroll scope changed while it was being released; no partial release was committed.');
            }

            return ['row_count' => $updated, 'already_released' => false];
        }, 3);
    }

    /** Reverse finalized deduction postings with audit records before reopening the payroll rows. */
    public function unreleaseEmployeeScope(int $employeeId, array $filters): int
    {
        return DB::transaction(function () use ($employeeId, $filters): int {
            $this->lockEmployee($employeeId);
            $rows = $this->scopeQuery($employeeId, $filters)->where('payrel', 1)->orderBy('paytype')->orderBy('payid')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                return 0;
            }

            $payrollRunKeys = [];
            $protectedRunKeys = [];
            foreach ($rows as $row) {
                $actions = $this->snapshotActions($row);
                if ($actions !== null && $actions !== []) {
                    foreach ($actions as $action) {
                        $action = $this->validateAction($action);
                        if ((int) ($action['employee_id'] ?? 0) !== $employeeId) {
                            throw new LogicException('A payroll deduction snapshot belongs to a different employee; unrelease was stopped.');
                        }

                        $runKey = trim((string) ($action['payroll_run_key'] ?? $row->payroll_run_key ?? ''));
                        $rowRunKey = trim((string) ($row->payroll_run_key ?? ''));
                        if ($runKey === '' || ($rowRunKey !== '' && $rowRunKey !== $runKey)) {
                            throw new LogicException('A finalized payroll deduction is missing a matching run key; unrelease was stopped for review.');
                        }
                        $payrollRunKeys[$runKey] = true;

                        $expectedProtectedRunKey = PayrollProtectedDeductionOrchestrator::protectedRunKey($runKey, $employeeId);
                        $protectedRunKey = trim((string) ($action['protected_run_key'] ?? $expectedProtectedRunKey));
                        if ($protectedRunKey !== $expectedProtectedRunKey) {
                            throw new LogicException('A payroll deduction snapshot has a mismatched protected run key; unrelease was stopped for review.');
                        }
                        $protectedRunKeys[$protectedRunKey] = true;
                    }

                    continue;
                }

                if ($this->hasLegacyProtectedReference($row)) {
                    $this->verifyLegacyPosting($row);
                    $runKey = trim((string) ($row->payroll_run_key ?? ''));
                    if ($runKey === '') {
                        throw new LogicException('A legacy payroll deduction has no run key for an audited reversal; unrelease was stopped for review.');
                    }
                    $payrollRunKeys[$runKey] = true;
                    $protectedRunKeys[PayrollProtectedDeductionOrchestrator::protectedRunKey($runKey, $employeeId)] = true;
                }
            }

            foreach (array_keys($payrollRunKeys) as $runKey) {
                $this->cashAdvances->reverseForPayrollRun($runKey, $employeeId);
                $this->retention->reverseForPayrollRun($runKey, $employeeId);
                $this->governmentLoans->reverseForPayrollRun(
                    $runKey,
                    $employeeId,
                    'Reversed Government Loan payroll posting during payroll unrelease.'
                );
            }

            foreach (array_keys($protectedRunKeys) as $protectedRunKey) {
                $this->arrears->reverseForPayrollRun($protectedRunKey);
            }

            $updated = $this->scopeQuery($employeeId, $filters)->where('payrel', 1)->update(['payrel' => 0]);
            if ($updated !== $rows->count()) {
                throw new LogicException('The payroll scope changed while it was being unreleased; no partial reversal was committed.');
            }

            return $updated;
        }, 3);
    }

    private function lockEmployee(int $employeeId): void
    {
        if (! DB::table('employee')->where('id', $employeeId)->lockForUpdate()->first(['id'])) {
            throw new LogicException('The payroll employee no longer exists.');
        }
    }

    private function scopeQuery(int $employeeId, array $filters): Builder
    {
        $query = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lmnth', (int) $filters['month'])
            ->where('lyr', (int) $filters['year'])
            ->where('payprd', (int) $filters['cutoff'])
            ->where('onhold', (int) ($filters['on_hold'] ?? 0));

        $coverageType = strtolower((string) ($filters['payroll_coverage_type'] ?? 'cutoff'));
        if (! Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return $query;
        }

        if ($coverageType === 'cutoff') {
            $query->where(function (Builder $scope) use ($filters): void {
                $scope->whereNull('payroll_coverage_type')->orWhere('payroll_coverage_type', 'cutoff');
                if (! empty($filters['base_date_from']) && ! empty($filters['base_date_to'])) {
                    $scope->orWhere(function (Builder $legacy) use ($filters): void {
                        $legacy->where('payroll_coverage_type', 'custom')
                            ->where('payroll_coverage_from', $filters['base_date_from'])
                            ->where('payroll_coverage_to', $filters['base_date_to']);
                    });
                }
            });
            return $query;
        }

        $query->where('payroll_coverage_type', $coverageType);
        if (! empty($filters['base_date_from'])) $query->where('payroll_coverage_from', $filters['base_date_from']);
        if (! empty($filters['base_date_to'])) $query->where('payroll_coverage_to', $filters['base_date_to']);

        return $query;
    }

    /** @return list<array<string, mixed>>|null Null means a legacy row. */
    private function snapshotActions(object $row): ?array
    {
        $raw = $row->protected_deduction_snapshot ?? null;
        if ($raw === null || $raw === '') return null;

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (! is_array($decoded) || (int) ($decoded['version'] ?? 0) !== 1 || ! is_array($decoded['actions'] ?? null)) {
            throw new LogicException('A payroll protected-deduction snapshot is invalid; release was stopped.');
        }

        return array_values($decoded['actions']);
    }

    /** @param array<string, mixed> $action @return array<string, mixed> */
    private function validateAction(array $action): array
    {
        if ((int) ($action['version'] ?? 0) !== 1
            || ! in_array($action['domain'] ?? null, ['retention', 'cash_advance', 'company_loan', 'general_charge', 'government_loan'], true)
            || ! in_array($action['kind'] ?? null, ['current', 'arrear_resolution', 'deferred_current'], true)
            || (int) ($action['amount_cents'] ?? 0) <= 0) {
            throw new LogicException('A payroll protected-deduction snapshot contains an unsupported or invalid action.');
        }

        return $action;
    }

    /** @param list<array<string, mixed>> $actions */
    private function finalizeActions(array $actions): void
    {
        $postingActions = [];
        foreach ($actions as $action) {
            if ($action['kind'] === 'deferred_current') {
                $this->validateDeferredSource($action);
                $this->arrears->recordDeferred(new PayrollDeductionArrearRequest(
                    employeeId: (int) $action['employee_id'],
                    source: new PayrollDeductionArrearSource(
                        sourceType: (string) $action['source_type'],
                        retentionScheduleId: isset($action['retention_schedule_id']) ? (int) $action['retention_schedule_id'] : null,
                        accountChargeId: isset($action['account_charge_id']) ? (int) $action['account_charge_id'] : null,
                        accountChargeScheduleId: isset($action['account_charge_schedule_id']) ? (int) $action['account_charge_schedule_id'] : null,
                        governmentLoanId: isset($action['government_loan_id']) ? (int) $action['government_loan_id'] : null,
                        governmentLoanScheduleId: isset($action['government_loan_schedule_id']) ? (int) $action['government_loan_schedule_id'] : null,
                    ),
                    originalYear: (int) $action['original_year'],
                    originalMonth: (int) $action['original_month'],
                    originalCutoff: (int) $action['original_cutoff'],
                    amountDeferredCents: (int) $action['amount_cents'],
                    reasonCode: (string) $action['reason_code'],
                    payrollRunKey: (string) $action['protected_run_key'],
                    allowWholeMonthPeriod3: (bool) ($action['allow_whole_month_period_three'] ?? false),
                ));
                continue;
            }

            if ($action['kind'] === 'arrear_resolution') {
                $resolution = $this->arrears->resolveFrozenAllocation(
                    (int) $action['arrear_id'],
                    (int) $action['amount_cents'],
                    (string) $action['protected_run_key'],
                );
                $action['resolution_id'] = (int) $resolution->id;
            }
            $postingActions[] = $action;
        }

        $this->finalizeGovernmentLoans($postingActions);
        $this->finalizeCashAdvance($postingActions);
        $this->finalizeGeneralCharges($postingActions);
        $this->finalizeRetention($postingActions);
    }

    /** @param list<array<string, mixed>> $actions */
    private function finalizeRetention(array $actions): void
    {
        $groups = [];
        foreach ($actions as $action) {
            if ($action['domain'] !== 'retention') continue;
            $key = implode('|', [(int) $action['setting_id'], (int) $action['schedule_id'], (string) $action['payroll_run_key']]);
            $groups[$key] ??= ['action' => $action, 'amount_cents' => 0, 'allow_ended_arrear' => false];
            $groups[$key]['amount_cents'] += (int) $action['amount_cents'];
            $groups[$key]['allow_ended_arrear'] = $groups[$key]['allow_ended_arrear'] || $action['kind'] === 'arrear_resolution';
        }

        foreach ($groups as $group) {
            $action = $group['action'];
            $schedule = EmployeeRetentionSchedule::query()
                ->whereKey((int) $action['schedule_id'])->lockForUpdate()->first();
            if (! $schedule || (int) $schedule->employee_retention_setting_id !== (int) $action['setting_id']) {
                throw new LogicException('A Retention schedule changed after payroll generation; release was stopped.');
            }

            $transaction = $this->retention->postPayrollDeduction(
                employeeId: (int) $action['employee_id'],
                month: (int) $action['month'],
                year: (int) $action['year'],
                period: (int) $action['period'],
                amount: $group['amount_cents'] / 100,
                reverseExisting: false,
                coverageType: (string) $action['coverage_type'],
                coverageFrom: $action['coverage_from'] ?? null,
                coverageTo: $action['coverage_to'] ?? null,
                payrollRunKey: (string) $action['payroll_run_key'],
                retentionSettingId: (int) $action['setting_id'],
                retentionScheduleId: (int) $action['schedule_id'],
                allowEndedArrear: $group['allow_ended_arrear'],
            );

            $this->linkRetentionTransaction($action, $transaction);
        }
    }

    /** @param list<array<string, mixed>> $actions */
    private function finalizeCashAdvance(array $actions): void
    {
        $groups = [];
        foreach ($actions as $action) {
            if (! in_array($action['domain'], ['cash_advance', 'company_loan'], true)) continue;
            $key = implode('|', [
                (string) $action['domain'],
                (int) $action['charge_id'], (int) $action['schedule_id'], (string) $action['payroll_run_key'],
                (int) $action['month'], (int) $action['year'], (int) $action['period'],
            ]);
            $groups[$key] ??= ['action' => $action, 'amount_cents' => 0, 'breakdown_cents' => ['base' => 0, 'additional' => 0, 'carryover' => 0]];
            $groups[$key]['amount_cents'] += (int) $action['amount_cents'];
            foreach (['base', 'additional', 'carryover'] as $component) {
                $groups[$key]['breakdown_cents'][$component] += (int) ($action['breakdown_cents'][$component] ?? 0);
            }
        }

        foreach ($groups as $group) {
            $action = $group['action'];
            $charge = EmployeeAccountCharge::query()->whereKey((int) $action['charge_id'])->lockForUpdate()->first();
            $schedule = EmployeeAccountChargeSchedule::query()
                ->whereKey((int) $action['schedule_id'])
                ->where('employee_account_charge_id', (int) $action['charge_id'])
                ->lockForUpdate()->first();
            $amount = $group['amount_cents'] / 100;
            $expectedSourceType = $action['domain'] === 'company_loan'
                ? EmployeeAccountCharge::SOURCE_COMPANY_LOAN
                : EmployeeAccountCharge::SOURCE_CASH_ADVANCE;
            if (! $charge
                || ! $schedule
                || (int) $charge->employee_id !== (int) $action['employee_id']
                || $charge->source_type !== $expectedSourceType
                || ! (bool) $charge->authorized_for_deduction
                || ! in_array($charge->status, [EmployeeAccountCharge::STATUS_APPROVED, EmployeeAccountCharge::STATUS_ACTIVE, EmployeeAccountCharge::STATUS_ONGOING], true)
                || ! in_array($schedule->status, [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL, EmployeeAccountChargeSchedule::STATUS_REVERSED], true)
                || round((float) $charge->remaining_balance, 2) < round($amount, 2)) {
                throw new LogicException('A Cash Advance or Company Loan source became ineligible after payroll generation; release was stopped.');
            }

            $existing = EmployeeAccountChargeDeduction::query()
                ->where('employee_account_charge_id', (int) $action['charge_id'])
                ->where('employee_account_charge_schedule_id', (int) $action['schedule_id'])
                ->where('payroll_run_key', (string) $action['payroll_run_key'])
                ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)
                ->exists();
            if ($existing) {
                throw new LogicException('A Cash Advance or Company Loan posting already exists without a released payroll marker; manual review is required.');
            }

            $this->cashAdvances->postDeduction(
                employeeId: (int) $action['employee_id'],
                month: (int) $action['month'],
                year: (int) $action['year'],
                period: (int) $action['period'],
                deductionId: (int) $action['deduction_id'],
                amount: $amount,
                chargeId: (int) $action['charge_id'],
                scheduleId: (int) $action['schedule_id'],
                payrollRunKey: (string) $action['payroll_run_key'],
                coverageType: (string) $action['coverage_type'],
                coverageFrom: $action['coverage_from'] ?? null,
                coverageTo: $action['coverage_to'] ?? null,
                frozenBreakdown: [
                    'base' => $group['breakdown_cents']['base'] / 100,
                    'additional' => $group['breakdown_cents']['additional'] / 100,
                    'carryover' => $group['breakdown_cents']['carryover'] / 100,
                ],
            );
        }
    }

    /** @param list<array<string, mixed>> $actions */
    private function finalizeGovernmentLoans(array $actions): void
    {
        foreach ($actions as $action) {
            if ($action['domain'] !== 'government_loan') continue;
            $loan = GovernmentLoan::query()->whereKey((int) $action['loan_id'])->lockForUpdate()->first();
            $schedule = GovernmentLoanSchedule::query()
                ->whereKey((int) $action['schedule_id'])
                ->where('government_loan_id', (int) $action['loan_id'])
                ->lockForUpdate()->first();
            if (! $loan || ! $schedule || $loan->status !== GovernmentLoan::STATUS_ACTIVE
                || $schedule->status !== GovernmentLoanSchedule::STATUS_SCHEDULED
                || (int) $loan->employee_id !== (int) $action['employee_id']) {
                throw new LogicException('A Government Loan schedule became ineligible after payroll generation; release was stopped.');
            }

            $transaction = $this->governmentLoans->postDeduction(
                loanId: (int) $action['loan_id'],
                scheduleId: (int) $action['schedule_id'],
                employeeId: (int) $action['employee_id'],
                year: (int) $action['year'],
                month: (int) $action['month'],
                cutoff: (int) $action['period'],
                amountCents: (int) $action['amount_cents'],
                payrollRunKey: (string) $action['payroll_run_key'],
                coverageType: (string) $action['coverage_type'],
                coverageFrom: $action['coverage_from'] ?? null,
                coverageTo: $action['coverage_to'] ?? null,
                arrearResolutionId: $action['resolution_id'] ?? null,
            );

            $this->linkGovernmentLoanTransaction($action, $transaction);
        }
    }

    /** @param list<array<string, mixed>> $actions */
    private function finalizeGeneralCharges(array $actions): void
    {
        $groups = [];
        foreach ($actions as $action) {
            if ($action['domain'] !== 'general_charge') continue;
            $key = implode('|', [(int) $action['charge_id'], (int) $action['schedule_id'], (string) $action['payroll_run_key'], (int) $action['month'], (int) $action['year'], (int) $action['period']]);
            $groups[$key] ??= ['action' => $action, 'amount_cents' => 0];
            $groups[$key]['amount_cents'] += (int) $action['amount_cents'];
        }

        foreach ($groups as $group) {
            $action = $group['action'];
            $request = EmployeeChargeAuthorizationRequest::query()
                ->whereKey((int) ($action['request_id'] ?? 0))->lockForUpdate()->first();
            $charge = EmployeeAccountCharge::query()->whereKey((int) $action['charge_id'])->lockForUpdate()->first();
            $schedule = EmployeeAccountChargeSchedule::query()
                ->whereKey((int) $action['schedule_id'])
                ->where('employee_account_charge_id', (int) $action['charge_id'])
                ->lockForUpdate()->first();
            $amountCents = (int) $group['amount_cents'];
            $expectedSchedulePeriod = ($action['coverage_type'] ?? 'cutoff') === 'weekly'
                ? (int) $action['period'] + 3
                : (int) $action['period'];

            if (! $request || ! $charge || ! $schedule
                || $request->status !== EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED
                || (int) $request->employee_account_charge_id !== (int) $charge->id
                || (int) $request->employee_id !== (int) $action['employee_id']
                || $charge->source_type !== EmployeeAccountCharge::SOURCE_GENERAL_CHARGE
                || (int) $charge->source_id !== (int) $request->id
                || (int) $charge->employee_id !== (int) $request->employee_id
                || ! (bool) $charge->authorized_for_deduction
                || ! in_array($charge->status, [EmployeeAccountCharge::STATUS_APPROVED, EmployeeAccountCharge::STATUS_ACTIVE, EmployeeAccountCharge::STATUS_ONGOING], true)
                || ! in_array($schedule->status, [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL, EmployeeAccountChargeSchedule::STATUS_REVERSED], true)
                || ($action['kind'] === 'current'
                    && ((int) $schedule->payroll_month !== (int) $action['month']
                        || (int) $schedule->payroll_year !== (int) $action['year']
                        || (int) $schedule->payroll_period !== $expectedSchedulePeriod))
                || \App\Support\MoneyCents::fromDecimal((string) $charge->remaining_balance) < $amountCents) {
                throw new LogicException('A General Charge authorization or schedule changed after payroll generation; release was stopped.');
            }

            $existing = EmployeeAccountChargeDeduction::query()
                ->where('employee_account_charge_id', (int) $charge->id)
                ->where('employee_account_charge_schedule_id', (int) $schedule->id)
                ->where('payroll_run_key', (string) $action['payroll_run_key'])
                ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED)->exists();
            if ($existing) {
                throw new LogicException('A General Charge posting already exists without a released payroll marker; manual review is required.');
            }

            $this->cashAdvances->postDeduction(
                employeeId: (int) $action['employee_id'],
                month: (int) $action['month'],
                year: (int) $action['year'],
                period: (int) $action['period'],
                deductionId: (int) $action['deduction_id'],
                amount: $amountCents / 100,
                chargeId: (int) $charge->id,
                scheduleId: (int) $schedule->id,
                payrollRunKey: (string) $action['payroll_run_key'],
                coverageType: (string) $action['coverage_type'],
                coverageFrom: $action['coverage_from'] ?? null,
                coverageTo: $action['coverage_to'] ?? null,
                frozenBreakdown: ['base' => $amountCents / 100, 'additional' => 0, 'carryover' => 0],
            );
        }
    }

    /** @param array<string, mixed> $action */
    private function linkRetentionTransaction(array $action, EmployeeRetentionTransaction $transaction): void
    {
        if (! Schema::hasColumn('payrelease', 'employee_retention_transaction_id')
            || ! Schema::hasColumn('payrelease', 'employee_retention_schedule_id')) {
            return;
        }

        $query = DB::table('payrelease')
            ->where('emid', (int) $action['employee_id'])
            ->where('lmnth', (int) $action['month'])
            ->where('lyr', (int) $action['year'])
            ->where('employee_retention_schedule_id', (int) $action['schedule_id'])
            ->where('retention_source_type', 'payroll_deduction');
        if (Schema::hasColumn('payrelease', 'payroll_run_key')) {
            $query->where('payroll_run_key', (string) $action['payroll_run_key']);
        }

        $query->where(function (Builder $scope): void {
            $scope->whereNull('payrel')->orWhere('payrel', '<>', 1);
        })->update(['employee_retention_transaction_id' => $transaction->id]);
    }

    /** @param array<string, mixed> $action */
    private function linkGovernmentLoanTransaction(array $action, GovernmentLoanTransaction $transaction): void
    {
        if (! Schema::hasColumn('payrelease', 'government_loan_transaction_id')
            || ! Schema::hasColumn('payrelease', 'government_loan_id')
            || ! Schema::hasColumn('payrelease', 'government_loan_schedule_id')) {
            return;
        }

        $query = DB::table('payrelease')
            ->where('emid', (int) $action['employee_id'])
            ->where('lmnth', (int) $action['month'])
            ->where('lyr', (int) $action['year'])
            ->where('government_loan_id', (int) $action['loan_id'])
            ->where('government_loan_schedule_id', (int) $action['schedule_id']);
        if (Schema::hasColumn('payrelease', 'payroll_run_key')) {
            $query->where('payroll_run_key', (string) $action['payroll_run_key']);
        }

        $query->where(function (Builder $scope): void {
            $scope->whereNull('payrel')->orWhere('payrel', '<>', 1);
        })->update(['government_loan_transaction_id' => $transaction->id]);
    }

    /** @param array<string, mixed> $action */
    private function validateDeferredSource(array $action): void
    {
        if ($action['domain'] === 'retention') {
            $schedule = EmployeeRetentionSchedule::query()->with('setting')->whereKey((int) $action['retention_schedule_id'])->lockForUpdate()->first();
            if (! $schedule || ! $schedule->setting
                || (int) $schedule->setting->employee_id !== (int) $action['employee_id']
                || ! $this->retention->isArrearCollectible($schedule->setting, $schedule)) {
                throw new LogicException('A deferred Retention schedule became ineligible after payroll generation; release was stopped.');
            }
            return;
        }

        if ($action['domain'] === 'government_loan') {
            $loan = GovernmentLoan::query()->whereKey((int) $action['government_loan_id'])->lockForUpdate()->first();
            $schedule = GovernmentLoanSchedule::query()->whereKey((int) $action['government_loan_schedule_id'])->lockForUpdate()->first();
            if (! $loan || ! $schedule
                || (int) $loan->employee_id !== (int) $action['employee_id']
                || (int) $schedule->government_loan_id !== (int) $loan->id
                || $loan->status !== GovernmentLoan::STATUS_ACTIVE
                || $schedule->status !== GovernmentLoanSchedule::STATUS_SCHEDULED) {
                throw new LogicException('A deferred Government Loan schedule became ineligible after payroll generation; release was stopped.');
            }
            return;
        }

        $charge = EmployeeAccountCharge::query()->whereKey((int) $action['account_charge_id'])->lockForUpdate()->first();
        $schedule = EmployeeAccountChargeSchedule::query()->whereKey((int) $action['account_charge_schedule_id'])->lockForUpdate()->first();
        if (! $charge || ! $schedule
            || (int) $charge->employee_id !== (int) $action['employee_id']
            || (int) $schedule->employee_account_charge_id !== (int) $charge->id
            || ! in_array($charge->source_type, [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE], true)
            || ($action['domain'] === 'cash_advance' && $charge->source_type !== EmployeeAccountCharge::SOURCE_CASH_ADVANCE)
            || ($action['domain'] === 'company_loan' && $charge->source_type !== EmployeeAccountCharge::SOURCE_COMPANY_LOAN)
            || ($action['domain'] === 'general_charge' && $charge->source_type !== EmployeeAccountCharge::SOURCE_GENERAL_CHARGE)
            || ! (bool) $charge->authorized_for_deduction
            || ! in_array($schedule->status, [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL, EmployeeAccountChargeSchedule::STATUS_REVERSED], true)) {
            throw new LogicException('A deferred account-charge schedule became ineligible after payroll generation; release was stopped.');
        }
        if ($charge->source_type === EmployeeAccountCharge::SOURCE_GENERAL_CHARGE) {
            $request = EmployeeChargeAuthorizationRequest::query()
                ->where('employee_account_charge_id', $charge->id)->lockForUpdate()->first();
            if (! $request || $request->status !== EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED
                || (int) $request->employee_id !== (int) $action['employee_id']) {
                throw new LogicException('A deferred General Charge authorization became ineligible after payroll generation; release was stopped.');
            }
        }
    }

    private function verifyLegacyPosting(object $row): void
    {
        if (! $this->hasLegacyProtectedReference($row)) return;

        $runKey = trim((string) ($row->payroll_run_key ?? ''));
        if ($runKey !== '') {
            $retentionRows = EmployeeRetentionTransaction::query()
                ->where('employee_id', (int) $row->emid)
                ->where('payroll_run_key', $runKey)
                ->where('transaction_type', EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION)
                ->lockForUpdate()
                ->get();
            foreach ($retentionRows as $transaction) {
                if (EmployeeRetentionTransaction::query()
                    ->where('transaction_type', EmployeeRetentionTransaction::TYPE_REVERSAL)
                    ->where('reference_no', 'reversal:'.$transaction->id)
                    ->exists()) {
                    throw new LogicException('A legacy Retention payroll posting was reversed; release was stopped for review.');
                }
            }

            $governmentLoanRows = GovernmentLoanTransaction::query()
                ->where('employee_id', (int) $row->emid)
                ->where('payroll_run_key', $runKey)
                ->where('transaction_type', GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION)
                ->lockForUpdate()
                ->get();
            foreach ($governmentLoanRows as $transaction) {
                if ($transaction->reversals()->exists()) {
                    throw new LogicException('A legacy Government Loan payroll posting was reversed; release was stopped for review.');
                }
            }

            $cashAdvanceRows = EmployeeAccountChargeDeduction::query()
                ->where('employee_id', (int) $row->emid)
                ->where('payroll_run_key', $runKey)
                ->lockForUpdate()
                ->get();
            if ($cashAdvanceRows->contains(fn (EmployeeAccountChargeDeduction $deduction): bool => $deduction->status !== EmployeeAccountChargeDeduction::STATUS_POSTED)) {
                throw new LogicException('A legacy Cash Advance payroll posting is not active; release was stopped for review.');
            }
        }

        if (! empty($row->employee_retention_transaction_id)) {
            $transaction = EmployeeRetentionTransaction::query()->whereKey((int) $row->employee_retention_transaction_id)->first();
            if (! $transaction || $transaction->transaction_type !== EmployeeRetentionTransaction::TYPE_PAYROLL_DEDUCTION
                || EmployeeRetentionTransaction::query()->where('transaction_type', EmployeeRetentionTransaction::TYPE_REVERSAL)->where('reference_no', 'reversal:'.$transaction->id)->exists()) {
                throw new LogicException('A legacy Retention payroll posting could not be verified; release was stopped.');
            }
        } elseif (! empty($row->retention_source_type) || ! empty($row->employee_retention_schedule_id)) {
            throw new LogicException('A legacy Retention payroll row has no verifiable linked posting; release was stopped.');
        }

        if (! empty($row->government_loan_id)) {
            $transaction = ! empty($row->government_loan_transaction_id)
                ? GovernmentLoanTransaction::query()->whereKey((int) $row->government_loan_transaction_id)->first()
                : null;
            if (! $transaction || $transaction->transaction_type !== GovernmentLoanTransaction::TYPE_PAYROLL_DEDUCTION || $transaction->reversals()->exists()) {
                throw new LogicException('A legacy Government Loan payroll posting could not be verified; release was stopped.');
            }
        }

        if (in_array(($row->charge_source_type ?? null), [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE], true)) {
            if (empty($row->employee_account_charge_id) || empty($row->employee_account_charge_schedule_id)) {
                throw new LogicException('A legacy account-charge payroll row has incomplete source references; release was stopped.');
            }
            $charge = EmployeeAccountCharge::query()->whereKey((int) $row->employee_account_charge_id)->first();
            if (! $charge || (int) $charge->employee_id !== (int) $row->emid
                || (string) $charge->source_type !== (string) $row->charge_source_type) {
                throw new LogicException('A legacy account-charge payroll row no longer matches its source; release was stopped.');
            }
            if ($charge->source_type === EmployeeAccountCharge::SOURCE_GENERAL_CHARGE) {
                $request = EmployeeChargeAuthorizationRequest::query()
                    ->where('employee_account_charge_id', (int) $charge->id)->first();
                if (! $request || ! in_array($request->status, [EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED, EmployeeChargeAuthorizationRequest::STATUS_COMPLETED], true)) {
                    throw new LogicException('A legacy General Charge payroll row has no valid employee authorization; release was stopped.');
                }
            }
            $query = EmployeeAccountChargeDeduction::query()
                ->where('employee_id', (int) $row->emid)
                ->where('employee_account_charge_id', (int) $row->employee_account_charge_id)
                ->where('employee_account_charge_schedule_id', (int) $row->employee_account_charge_schedule_id)
                ->where('payroll_month', (int) $row->lmnth)
                ->where('payroll_year', (int) $row->lyr)
                ->where('status', EmployeeAccountChargeDeduction::STATUS_POSTED);
            if (! empty($row->payroll_run_key)) {
                $query->where('payroll_run_key', (string) $row->payroll_run_key);
            }
            if (! $query->exists()) {
                throw new LogicException('A legacy account-charge payroll posting could not be verified; release was stopped.');
            }
        }
    }

    private function hasLegacyProtectedReference(object $row): bool
    {
        if (! empty($row->employee_retention_transaction_id)
            || ! empty($row->retention_source_type)
            || ! empty($row->employee_retention_schedule_id)
            || ! empty($row->government_loan_id)
            || ! empty($row->government_loan_schedule_id)
            || ! empty($row->government_loan_transaction_id)
            || (in_array(($row->charge_source_type ?? null), [EmployeeAccountCharge::SOURCE_CASH_ADVANCE, EmployeeAccountCharge::SOURCE_COMPANY_LOAN, EmployeeAccountCharge::SOURCE_GENERAL_CHARGE], true)
                && (! empty($row->employee_account_charge_id) || ! empty($row->employee_account_charge_schedule_id)))) {
            return true;
        }

        $runKey = trim((string) ($row->payroll_run_key ?? ''));
        if ($runKey === '') {
            return false;
        }

        $employeeId = (int) $row->emid;
        if (Schema::hasTable('employee_retention_transactions')
            && Schema::hasColumn('employee_retention_transactions', 'payroll_run_key')
            && EmployeeRetentionTransaction::query()->where('employee_id', $employeeId)->where('payroll_run_key', $runKey)->exists()) {
            return true;
        }
        if (Schema::hasTable('government_loan_transactions')
            && Schema::hasColumn('government_loan_transactions', 'payroll_run_key')
            && GovernmentLoanTransaction::query()->where('employee_id', $employeeId)->where('payroll_run_key', $runKey)->exists()) {
            return true;
        }
        if (Schema::hasTable('employee_account_charge_deductions')
            && Schema::hasColumn('employee_account_charge_deductions', 'payroll_run_key')
            && EmployeeAccountChargeDeduction::query()->where('employee_id', $employeeId)->where('payroll_run_key', $runKey)->exists()) {
            return true;
        }
        if (Schema::hasTable('payroll_deduction_arrears')
            && PayrollDeductionArrear::query()->where('employee_id', $employeeId)->where('created_payroll_run_key', $runKey)->exists()) {
            return true;
        }

        $protectedRunKey = PayrollProtectedDeductionOrchestrator::protectedRunKey($runKey, $employeeId);
        return Schema::hasTable('payroll_deduction_arrear_resolutions')
            && PayrollDeductionArrearResolution::query()
                ->where('payroll_run_key', $protectedRunKey)
                ->whereHas('arrear', fn ($query) => $query->where('employee_id', $employeeId))
                ->exists();
    }
}
