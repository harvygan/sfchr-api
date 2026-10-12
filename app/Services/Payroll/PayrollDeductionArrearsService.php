<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\PayrollDeductionArrear;
use App\Models\PayrollDeductionArrearResolution;
use App\Support\MoneyCents;
use App\ValueObjects\Payroll\PayrollDeductionArrearRequest;
use App\ValueObjects\Payroll\PayrollDeductionArrearSource;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PayrollDeductionArrearsService
{
    public function recordDeferred(PayrollDeductionArrearRequest $request): PayrollDeductionArrear
    {
        return DB::transaction(function () use ($request): PayrollDeductionArrear {
            $existing = PayrollDeductionArrear::query()
                ->where('idempotency_key', $request->idempotencyKey())
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            try {
                $payload = [
                    'employee_id' => $request->employeeId,
                    'source_type' => $request->source->sourceType,
                    'employee_retention_schedule_id' => $request->source->retentionScheduleId,
                    'employee_account_charge_id' => $request->source->accountChargeId,
                    'employee_account_charge_schedule_id' => $request->source->accountChargeScheduleId,
                    'original_year' => $request->originalYear,
                    'original_month' => $request->originalMonth,
                    'original_cutoff' => $request->originalCutoff,
                    'amount_deferred' => MoneyCents::toDecimal($request->amountDeferredCents),
                    'amount_resolved' => '0.00',
                    'remaining_amount' => MoneyCents::toDecimal($request->amountDeferredCents),
                    'reason_code' => $request->reasonCode,
                    'status' => PayrollDeductionArrear::STATUS_OPEN,
                    'created_payroll_run_key' => $request->payrollRunKey,
                    'idempotency_key' => $request->idempotencyKey(),
                ];
                if (Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id')) {
                    $payload['government_loan_id'] = $request->source->governmentLoanId;
                    $payload['government_loan_schedule_id'] = $request->source->governmentLoanScheduleId;
                }

                return PayrollDeductionArrear::create($payload);
            } catch (QueryException $exception) {
                $existing = PayrollDeductionArrear::query()
                    ->where('idempotency_key', $request->idempotencyKey())
                    ->first();

                if ($existing) {
                    return $existing;
                }

                throw $exception;
            }
        });
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openForSource(PayrollDeductionArrearSource $source): Collection
    {
        return $this->sourceQuery($source)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    public function openTotalCents(PayrollDeductionArrearSource $source): int
    {
        return $this->openForSource($source)
            ->sum(fn (PayrollDeductionArrear $arrear): int => MoneyCents::fromDecimal((string) $arrear->remaining_amount));
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openForRetentionSetting(int $settingId): Collection
    {
        return PayrollDeductionArrear::query()
            ->with('retentionSchedule.setting.retentionRequest')
            ->where('source_type', PayrollDeductionArrear::SOURCE_RETENTION)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->whereHas('retentionSchedule', fn (Builder $query) => $query->where('employee_retention_setting_id', $settingId))
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openForAccountCharge(int $chargeId, ?string $sourceType = null): Collection
    {
        return PayrollDeductionArrear::query()
            ->with(['accountCharge', 'accountChargeSchedule'])
            ->when($sourceType !== null, fn (Builder $query) => $query->where('source_type', $sourceType), fn (Builder $query) => $query->whereIn('source_type', [PayrollDeductionArrear::SOURCE_CASH_ADVANCE, PayrollDeductionArrear::SOURCE_COMPANY_LOAN]))
            ->where('employee_account_charge_id', $chargeId)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openCashAdvanceForEmployee(int $employeeId): Collection
    {
        return PayrollDeductionArrear::query()
            ->with(['accountCharge', 'accountChargeSchedule'])
            ->where('employee_id', $employeeId)
            ->where('source_type', PayrollDeductionArrear::SOURCE_CASH_ADVANCE)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openCompanyLoansForEmployee(int $employeeId): Collection
    {
        return PayrollDeductionArrear::query()
            ->with(['accountCharge', 'accountChargeSchedule'])
            ->where('employee_id', $employeeId)
            ->where('source_type', PayrollDeductionArrear::SOURCE_COMPANY_LOAN)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openGeneralChargeForEmployee(int $employeeId): Collection
    {
        return PayrollDeductionArrear::query()
            ->with(['accountCharge', 'accountChargeSchedule'])
            ->where('employee_id', $employeeId)
            ->where('source_type', PayrollDeductionArrear::SOURCE_GENERAL_CHARGE)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')->orderBy('original_month')->orderBy('original_cutoff')->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openRetentionForEmployee(int $employeeId): Collection
    {
        return PayrollDeductionArrear::query()
            ->with('retentionSchedule')
            ->where('employee_id', $employeeId)
            ->where('source_type', PayrollDeductionArrear::SOURCE_RETENTION)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openGovernmentLoansForEmployee(int $employeeId): Collection
    {
        if (! Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id')) {
            return collect();
        }
        return PayrollDeductionArrear::query()
            ->with(['governmentLoan.agency', 'governmentLoan.loanType', 'governmentLoanSchedule'])
            ->where('employee_id', $employeeId)
            ->where('source_type', PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrear> */
    public function openForGovernmentLoan(int $loanId): Collection
    {
        if (! Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id')) {
            return collect();
        }
        return PayrollDeductionArrear::query()
            ->with(['governmentLoan', 'governmentLoanSchedule'])
            ->where('source_type', PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN)
            ->where('government_loan_id', $loanId)
            ->where('status', PayrollDeductionArrear::STATUS_OPEN)
            ->orderBy('original_year')
            ->orderBy('original_month')
            ->orderBy('original_cutoff')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, PayrollDeductionArrearResolution> */
    public function resolveFifo(PayrollDeductionArrearSource $source, int $amountCents, string $payrollRunKey): Collection
    {
        if ($amountCents <= 0 || $payrollRunKey === '') {
            throw new \InvalidArgumentException('A positive arrears resolution amount and payroll run key are required.');
        }

        return DB::transaction(function () use ($source, $amountCents, $payrollRunKey): Collection {
            $existing = PayrollDeductionArrearResolution::query()
                ->where('payroll_run_key', $payrollRunKey)
                ->where('status', PayrollDeductionArrearResolution::STATUS_APPLIED)
                ->whereHas('arrear', fn (Builder $query) => $this->applySource($query, $source))
                ->orderBy('id')
                ->get();

            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $arrears = $this->sourceQuery($source)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ->orderBy('original_year')
                ->orderBy('original_month')
                ->orderBy('original_cutoff')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            return $this->resolveFifoArrears($arrears, $amountCents, $payrollRunKey);
        });
    }

    /**
     * Allocate an already-approved protected candidate across explicitly
     * selected arrears. Capacity is decided before this method is called.
     *
     * @param Collection<int, PayrollDeductionArrear> $arrears
     * @return Collection<int, PayrollDeductionArrearResolution>
     */
    public function resolveFifoArrears(Collection $arrears, int $amountCents, string $payrollRunKey): Collection
    {
        if ($amountCents <= 0 || $payrollRunKey === '') {
            throw new \InvalidArgumentException('A positive arrears resolution amount and payroll run key are required.');
        }

        return DB::transaction(function () use ($arrears, $amountCents, $payrollRunKey): Collection {
            $ids = $arrears->pluck('id')->map(fn ($id): int => (int) $id)->filter()->unique()->values();
            if ($ids->isEmpty()) {
                throw new \InvalidArgumentException('At least one open arrear is required for FIFO resolution.');
            }

            $existing = PayrollDeductionArrearResolution::query()
                ->whereIn('payroll_deduction_arrear_id', $ids)
                ->where('payroll_run_key', $payrollRunKey)
                ->where('status', PayrollDeductionArrearResolution::STATUS_APPLIED)
                ->orderBy('id')
                ->get();
            if ($existing->isNotEmpty()) {
                return $existing;
            }

            $lockedArrears = PayrollDeductionArrear::query()
                ->whereIn('id', $ids)
                ->where('status', PayrollDeductionArrear::STATUS_OPEN)
                ->orderBy('original_year')
                ->orderBy('original_month')
                ->orderBy('original_cutoff')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $openCents = $lockedArrears->sum(fn (PayrollDeductionArrear $arrear): int => MoneyCents::fromDecimal((string) $arrear->remaining_amount));
            if ($amountCents > $openCents) {
                throw new \InvalidArgumentException('Arrears resolution cannot exceed the open arrears balance.');
            }

            $remaining = $amountCents;
            $resolutions = collect();
            foreach ($lockedArrears as $arrear) {
                if ($remaining === 0) {
                    break;
                }

                $open = MoneyCents::fromDecimal((string) $arrear->remaining_amount);
                $allocation = min($open, $remaining);
                $resolved = MoneyCents::fromDecimal((string) $arrear->amount_resolved) + $allocation;
                $newRemaining = $open - $allocation;

                $arrear->update([
                    'amount_resolved' => MoneyCents::toDecimal($resolved),
                    'remaining_amount' => MoneyCents::toDecimal($newRemaining),
                    'status' => $newRemaining === 0 ? PayrollDeductionArrear::STATUS_RESOLVED : PayrollDeductionArrear::STATUS_OPEN,
                    'resolved_payroll_run_key' => $newRemaining === 0 ? $payrollRunKey : null,
                ]);

                $resolutions->push(PayrollDeductionArrearResolution::create([
                    'payroll_deduction_arrear_id' => $arrear->id,
                    'payroll_run_key' => $payrollRunKey,
                    'amount' => MoneyCents::toDecimal($allocation),
                    'status' => PayrollDeductionArrearResolution::STATUS_APPLIED,
                ]));
                $remaining -= $allocation;
            }

            return $resolutions;
        });
    }

    /** @return list<array{arrear_id:int,amount_cents:int}> Pure generation-time FIFO plan. */
    public function planFifoAllocations(Collection $arrears, int $amountCents): array
    {
        $remaining = max(0, $amountCents);
        $allocations = [];
        foreach ($arrears as $arrear) {
            if ($remaining <= 0) break;
            $available = MoneyCents::fromDecimal((string) $arrear->remaining_amount);
            $allocation = min($available, $remaining);
            if ($allocation <= 0) continue;
            $allocations[] = ['arrear_id' => (int) $arrear->id, 'amount_cents' => $allocation];
            $remaining -= $allocation;
        }

        if ($remaining > 0) {
            throw new \LogicException('The frozen arrears allocation exceeds the open arrears available at generation.');
        }

        return $allocations;
    }

    /** Finalize one frozen arrears allocation; safe to retry inside release transactions. */
    public function resolveFrozenAllocation(int $arrearId, int $amountCents, string $payrollRunKey): PayrollDeductionArrearResolution
    {
        if ($amountCents <= 0 || $payrollRunKey === '') {
            throw new \InvalidArgumentException('A positive frozen arrears allocation and payroll run key are required.');
        }

        return DB::transaction(function () use ($arrearId, $amountCents, $payrollRunKey): PayrollDeductionArrearResolution {
            $arrear = PayrollDeductionArrear::query()->lockForUpdate()->findOrFail($arrearId);
            $resolution = PayrollDeductionArrearResolution::query()
                ->where('payroll_deduction_arrear_id', $arrearId)
                ->where('payroll_run_key', $payrollRunKey)
                ->lockForUpdate()
                ->first();

            if ($resolution?->status === PayrollDeductionArrearResolution::STATUS_APPLIED) {
                if (MoneyCents::fromDecimal((string) $resolution->amount) !== $amountCents) {
                    throw new \LogicException('The released payroll arrears allocation differs from its existing resolution.');
                }
                return $resolution;
            }

            $open = MoneyCents::fromDecimal((string) $arrear->remaining_amount);
            if ($arrear->status !== PayrollDeductionArrear::STATUS_OPEN || $amountCents > $open) {
                throw new \LogicException('A protected-deduction arrear changed after payroll generation; release was stopped.');
            }

            $resolved = MoneyCents::fromDecimal((string) $arrear->amount_resolved) + $amountCents;
            $remaining = $open - $amountCents;
            $arrear->update([
                'amount_resolved' => MoneyCents::toDecimal($resolved),
                'remaining_amount' => MoneyCents::toDecimal($remaining),
                'status' => $remaining === 0 ? PayrollDeductionArrear::STATUS_RESOLVED : PayrollDeductionArrear::STATUS_OPEN,
                'resolved_payroll_run_key' => $remaining === 0 ? $payrollRunKey : null,
            ]);

            if ($resolution) {
                $resolution->update([
                    'amount' => MoneyCents::toDecimal($amountCents),
                    'status' => PayrollDeductionArrearResolution::STATUS_APPLIED,
                    'reversed_at' => null,
                ]);
                return $resolution->fresh();
            }

            return PayrollDeductionArrearResolution::create([
                'payroll_deduction_arrear_id' => $arrearId,
                'payroll_run_key' => $payrollRunKey,
                'amount' => MoneyCents::toDecimal($amountCents),
                'status' => PayrollDeductionArrearResolution::STATUS_APPLIED,
            ]);
        });
    }

    public function reverseForPayrollRun(string $payrollRunKey): void
    {
        if ($payrollRunKey === '') {
            throw new \InvalidArgumentException('A payroll run key is required.');
        }

        DB::transaction(function () use ($payrollRunKey): void {
            $resolutions = PayrollDeductionArrearResolution::query()
                ->where('payroll_run_key', $payrollRunKey)
                ->where('status', PayrollDeductionArrearResolution::STATUS_APPLIED)
                ->lockForUpdate()
                ->get();

            foreach ($resolutions as $resolution) {
                $arrear = PayrollDeductionArrear::query()->lockForUpdate()->findOrFail($resolution->payroll_deduction_arrear_id);
                $amount = MoneyCents::fromDecimal((string) $resolution->amount);
                $resolved = MoneyCents::fromDecimal((string) $arrear->amount_resolved) - $amount;
                $remaining = MoneyCents::fromDecimal((string) $arrear->remaining_amount) + $amount;

                $arrear->update([
                    'amount_resolved' => MoneyCents::toDecimal($resolved),
                    'remaining_amount' => MoneyCents::toDecimal($remaining),
                    'status' => PayrollDeductionArrear::STATUS_OPEN,
                    'resolved_payroll_run_key' => null,
                ]);

                $resolution->update([
                    'status' => PayrollDeductionArrearResolution::STATUS_REVERSED,
                    'reversed_at' => now(),
                ]);
            }

            PayrollDeductionArrear::query()
                ->where('created_payroll_run_key', $payrollRunKey)
                ->whereDoesntHave('resolutions', fn (Builder $query) => $query->where('status', PayrollDeductionArrearResolution::STATUS_APPLIED))
                ->delete();
        });
    }

    private function sourceQuery(PayrollDeductionArrearSource $source): Builder
    {
        return $this->applySource(PayrollDeductionArrear::query(), $source);
    }

    private function applySource(Builder $query, PayrollDeductionArrearSource $source): Builder
    {
        $query->where('source_type', $source->sourceType);

        if ($source->sourceType === PayrollDeductionArrear::SOURCE_RETENTION) {
            return $query->where('employee_retention_schedule_id', $source->retentionScheduleId);
        }

        if ($source->sourceType === PayrollDeductionArrear::SOURCE_GOVERNMENT_LOAN) {
            return $query
                ->where('government_loan_id', $source->governmentLoanId)
                ->where('government_loan_schedule_id', $source->governmentLoanScheduleId);
        }

        return $query
            ->where('employee_account_charge_id', $source->accountChargeId)
            ->when($source->accountChargeScheduleId, fn (Builder $builder) => $builder->where('employee_account_charge_schedule_id', $source->accountChargeScheduleId));
    }
}
