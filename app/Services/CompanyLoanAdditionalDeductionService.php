<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyLoanAdditionalDeductionRequest;
use App\Models\CompanyLoanRequest;
use App\Models\EmLoanModel;
use App\Models\EmLoanScheduleModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\Services\System\ActivityLogger;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CompanyLoanAdditionalDeductionService
{
    private const TIMEZONE = 'Asia/Manila';
    private const MAX_SCHEDULE_YEAR = 2100;

    public function __construct(
        private readonly PayrollDeductionScheduleService $payrollCutoffs,
        private readonly CompanyLoanHistoryService $historyService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    /** @return list<array{key:string,label:string,date:string,schedule_id:int}> */
    public function eligiblePeriods(CompanyLoanRequest $companyLoan): array
    {
        $loan = $companyLoan->payrollLoan()->first();
        if (! $this->loanIsEligible($companyLoan, $loan) || $this->remainingBalance($loan) <= 0) {
            return [];
        }

        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        return EmLoanScheduleModel::query()
            ->where('emloan', (int) $loan->id)
            ->orderBy('lyr')->orderBy('lmnth')->orderBy('lperiod')
            ->get()
            ->map(function (EmLoanScheduleModel $schedule) use ($loan, $today): ?array {
                $period = $this->periodInfo((int) $schedule->lyr, (int) $schedule->lmnth, (int) $schedule->lperiod);
                if (! $period || (float) $schedule->amortization <= 0 || CarbonImmutable::parse($period['date'], self::TIMEZONE)->lt($today)) {
                    return null;
                }
                if ($this->payrollCutoffIsReleased((int) $loan->employee, $period) || $this->scheduleAlreadyGenerated($loan, $period)) {
                    return null;
                }

                return ['key' => $period['key'], 'label' => $period['label'], 'date' => $period['date'], 'schedule_id' => (int) $schedule->id];
            })
            ->filter()->unique('key')->values()->all();
    }

    public function periodLabel(?string $key): string
    {
        if (! $key || ! preg_match('/^(\d{4})-(\d{2})-([124567])$/', trim($key), $matches)) {
            return '';
        }
        return $this->periodInfo((int) $matches[1], (int) $matches[2], (int) $matches[3])['label'] ?? '';
    }

    public function remainingBalance(?EmLoanModel $loan): float
    {
        if (! $loan) return 0.0;
        $charge = $this->accountChargeForLoan($loan);
        if ($charge) return round(max(0, (float) $charge->remaining_balance), 2);

        $paidQuery = Schema::hasTable('payrelease')
            ? DB::table('payrelease')->where('emid', (int) $loan->employee)->where('lnid', (int) $loan->id)
                ->where('payid', (int) $loan->deduction)->where('paytype', 5)
            : null;
        if ($paidQuery && Schema::hasColumn('payrelease', 'payrel')) {
            $paidQuery->where('payrel', 1);
        }
        $paid = $paidQuery ? (float) $paidQuery->sum('eeamt') : 0.0;
        return round(max(0, (float) $loan->loanamt - $paid), 2);
    }

    public function summary(CompanyLoanRequest $companyLoan): array
    {
        $loan = $companyLoan->payrollLoan;
        $requests = $companyLoan->relationLoaded('additionalDeductionRequests')
            ? $companyLoan->additionalDeductionRequests
            : $companyLoan->additionalDeductionRequests()->get();
        $latestApproved = $requests->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_APPROVED)
            ->sortByDesc(fn (CompanyLoanAdditionalDeductionRequest $item): string => sprintf('%s-%010d', $item->approved_effective_period ?? '', (int) $item->id))
            ->first();
        $firstSchedule = $loan ? EmLoanScheduleModel::query()->where('emloan', (int) $loan->id)->orderBy('lyr')->orderBy('lmnth')->orderBy('lperiod')->first() : null;
        $remaining = $this->remainingBalance($loan);
        $charge = $loan ? $this->accountChargeForLoan($loan) : null;
        $paidPeriodsQuery = $loan && Schema::hasTable('payrelease')
            ? DB::table('payrelease')
                ->where('emid', (int) $loan->employee)
                ->where('lnid', (int) $loan->id)
                ->where('payid', (int) $loan->deduction)
                ->where('paytype', 5)
                ->where('eeamt', '>', 0)
            : null;
        if ($paidPeriodsQuery && Schema::hasColumn('payrelease', 'payrel')) {
            $paidPeriodsQuery->where('payrel', 1);
        }
        $paidPeriods = $paidPeriodsQuery
            ? $paidPeriodsQuery->distinct()->get(['lyr', 'lmnth', 'payprd'])->count()
            : 0;
        $baseDeduction = round((float) ($charge?->deduction_per_payroll ?? $firstSchedule?->base_amortization ?? $firstSchedule?->amortization ?? 0), 2);
        $additionalDeduction = round((float) ($latestApproved?->approved_amount ?? 0), 2);

        return [
            'paid_amount' => round((float) ($charge?->paid_amount ?? max(0, (float) ($loan?->loanamt ?? 0) - $remaining)), 2),
            'remaining_balance' => $remaining,
            'base_deduction' => $baseDeduction,
            'current_additional_deduction' => $additionalDeduction,
            'effective_deduction' => round($baseDeduction + $additionalDeduction, 2),
            'successful_deduction_count' => (int) ($charge?->successful_deduction_count ?? $paidPeriods),
            'pending_additional_deduction_request' => $requests->contains(fn (CompanyLoanAdditionalDeductionRequest $item): bool => $item->status === CompanyLoanAdditionalDeductionRequest::STATUS_PENDING),
        ];
    }

    public function request(CompanyLoanRequest $companyLoan, int $employeeId, array $data): CompanyLoanAdditionalDeductionRequest
    {
        return DB::transaction(function () use ($companyLoan, $employeeId, $data): CompanyLoanAdditionalDeductionRequest {
            $companyLoan = CompanyLoanRequest::query()->whereKey($companyLoan->id)->lockForUpdate()->firstOrFail();
            $loan = $companyLoan->payrollLoan()->lockForUpdate()->first();
            if ((int) $companyLoan->employee_id !== $employeeId || ! $this->loanIsEligible($companyLoan, $loan) || $this->remainingBalance($loan) <= 0) {
                throw ValidationException::withMessages(['company_loan' => 'This Company Loan is not eligible for an additional deduction request.']);
            }
            if (! $companyLoan->authorized_for_deduction || empty($data['authorization_confirmed'])) {
                throw ValidationException::withMessages(['authorization_confirmed' => 'Payroll deduction authorization is required.']);
            }
            if ($companyLoan->additionalDeductionRequests()->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_PENDING)->exists()) {
                throw ValidationException::withMessages(['company_loan' => 'A pending additional deduction request already exists for this Company Loan.']);
            }

            $period = $this->assertEligiblePeriod($companyLoan, (string) $data['requested_effective_period'], 'requested_effective_period');
            $item = CompanyLoanAdditionalDeductionRequest::query()->create([
                'company_loan_request_id' => (int) $companyLoan->id,
                'emloan_id' => (int) $loan->id,
                'employee_id' => $employeeId,
                'requested_amount' => round((float) $data['requested_amount'], 2),
                'requested_effective_period' => $period['key'],
                'authorization_confirmed' => true,
                'employee_reason' => trim((string) $data['employee_reason']),
                'status' => CompanyLoanAdditionalDeductionRequest::STATUS_PENDING,
            ]);

            $this->historyService->write($companyLoan, 'additional_deduction_submitted',
                sprintf('Employee requested an additional Company Loan deduction of PHP %0.2f beginning %s.', (float) $item->requested_amount, $period['label']),
                null, $item->toArray(), Auth::id());
            $this->activityLogger->write(
                moduleKey: 'company_loan', actionKey: 'additional_deduction_request',
                activity: sprintf('Submitted additional Company Loan deduction request %d for loan request %d; employee_id=%d; amount=%s; starts=%s.', (int) $item->id, (int) $companyLoan->id, $employeeId, number_format((float) $item->requested_amount, 2, '.', ''), $period['key']),
                employeeId: $employeeId,
            );
            return $item;
        }, 3);
    }

    public function hrReview(CompanyLoanAdditionalDeductionRequest $item, bool $approve, ?float $approvedAmount = null, ?string $effectivePeriod = null, ?string $reason = null, ?string $remarks = null): CompanyLoanAdditionalDeductionRequest
    {
        return DB::transaction(function () use ($item, $approve, $approvedAmount, $effectivePeriod, $reason, $remarks): CompanyLoanAdditionalDeductionRequest {
            $item = CompanyLoanAdditionalDeductionRequest::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->status !== CompanyLoanAdditionalDeductionRequest::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'This request has already been reviewed.']);
            }
            if (! $approve && trim((string) $reason) === '') {
                throw ValidationException::withMessages(['rejection_reason' => 'A disapproval reason is required.']);
            }

            $companyLoan = CompanyLoanRequest::query()->whereKey($item->company_loan_request_id)->lockForUpdate()->firstOrFail();
            $loan = EmLoanModel::query()->whereKey($item->emloan_id)->lockForUpdate()->first();
            if (! $this->loanIsEligible($companyLoan, $loan) || $this->remainingBalance($loan) <= 0) {
                throw ValidationException::withMessages(['company_loan' => 'This Company Loan has no remaining balance or is no longer eligible.']);
            }

            $amount = round((float) ($approvedAmount ?? $item->requested_amount), 2);
            $period = null;
            if ($approve) {
                if ($amount <= 0 || $amount > (float) $item->requested_amount) {
                    throw ValidationException::withMessages(['approved_amount' => 'Approved additional deduction must be positive and no greater than requested.']);
                }
                $period = $this->assertEligiblePeriod($companyLoan, (string) ($effectivePeriod ?: $item->requested_effective_period), 'approved_effective_period');
                if ($this->comparePeriods($period['key'], $item->requested_effective_period) < 0) {
                    throw ValidationException::withMessages(['approved_effective_period' => 'The approved effective payroll period cannot precede the requested period.']);
                }
            }

            $item->update([
                'status' => $approve ? CompanyLoanAdditionalDeductionRequest::STATUS_APPROVED : CompanyLoanAdditionalDeductionRequest::STATUS_REJECTED,
                'approved_amount' => $approve ? $amount : null,
                'approved_effective_period' => $approve ? $period['key'] : null,
                'rejection_reason' => $approve ? null : trim((string) $reason),
                'reviewer_remarks' => trim((string) $remarks) ?: null,
                'reviewed_by_user_id' => Auth::id(),
                'reviewed_at' => now(),
            ]);
            if ($approve) {
                $this->recalculateSchedule($companyLoan, $loan);
                $this->syncAccountChargeProjection($companyLoan, $loan);
            }

            $fresh = $item->fresh();
            $this->historyService->write($companyLoan,
                $approve ? 'additional_deduction_approved' : 'additional_deduction_rejected',
                $approve
                    ? sprintf('HR approved an additional Company Loan deduction of PHP %0.2f beginning %s.', $amount, $period['label'])
                    : 'HR disapproved the additional Company Loan deduction request: '.trim((string) $reason),
                null, $fresh->toArray(), Auth::id());
            $this->activityLogger->write(
                moduleKey: 'company_loan', actionKey: $approve ? 'additional_deduction_approve' : 'additional_deduction_reject',
                activity: sprintf('%s additional Company Loan deduction request %d for loan request %d.', $approve ? 'Approved' : 'Rejected', (int) $item->id, (int) $companyLoan->id),
                employeeId: (int) $item->employee_id,
            );
            return $fresh;
        }, 3);
    }

    private function periodInfo(int $year, int $month, int $schedulePeriod): ?array
    {
        if ($year < 2000 || $year > self::MAX_SCHEDULE_YEAR || $month < 1 || $month > 12) return null;
        if (in_array($schedulePeriod, [1, 2], true)) {
            $cutoff = new PayrollCutoff($year, $month, $schedulePeriod);
            return ['key' => sprintf('%04d-%02d-%d', $year, $month, $schedulePeriod), 'label' => str_replace('Cutoff', 'Cut-off', $cutoff->label()), 'date' => $cutoff->canonicalDate(), 'year' => $year, 'month' => $month, 'period' => $schedulePeriod, 'coverage' => 'cutoff', 'release_period' => $schedulePeriod];
        }
        if ($schedulePeriod >= 4 && $schedulePeriod <= 7) {
            $week = $schedulePeriod - 3;
            $period = new WeeklyPayrollPeriod($year, $month, $week);
            $date = $period->canonicalDate();
            if ($date === null) return null;
            return ['key' => sprintf('%04d-%02d-%d', $year, $month, $schedulePeriod), 'label' => $period->label(), 'date' => $date, 'year' => $year, 'month' => $month, 'period' => $schedulePeriod, 'coverage' => 'weekly', 'release_period' => $week];
        }
        return null;
    }

    private function payrollCutoffIsReleased(int $employeeId, array $period): bool
    {
        return $period['coverage'] === 'weekly'
            ? $this->payrollCutoffs->isReleasedForEmployee($employeeId, (int) $period['release_period'], 'weekly', (int) $period['year'], (int) $period['month'])
            : $this->payrollCutoffs->isReleasedForEmployee($employeeId, new PayrollCutoff((int) $period['year'], (int) $period['month'], (int) $period['release_period']));
    }

    private function scheduleAlreadyGenerated(EmLoanModel $loan, array $period): bool
    {
        $charge = $this->accountChargeForLoan($loan);
        if ($charge && Schema::hasTable('payrelease') && Schema::hasColumn('payrelease', 'employee_account_charge_schedule_id')) {
            $schedulePeriod = (int) $period['period'];
            $schedule = $charge->schedules()
                ->where('payroll_year', (int) $period['year'])
                ->where('payroll_month', (int) $period['month'])
                ->where('payroll_period', $schedulePeriod)
                ->first();
            $releasePeriod = $period['coverage'] === 'weekly' ? (int) $period['release_period'] : $schedulePeriod;
            $released = $period['coverage'] === 'weekly'
                ? $this->payrollCutoffs->isReleasedForEmployee((int) $loan->employee, $releasePeriod, 'weekly', (int) $period['year'], (int) $period['month'])
                : $this->payrollCutoffs->isReleasedForEmployee((int) $loan->employee, new PayrollCutoff((int) $period['year'], (int) $period['month'], $releasePeriod));
            return $schedule !== null && ($released || DB::table('payrelease')
                ->where('employee_account_charge_schedule_id', (int) $schedule->id)
                ->exists());
        }

        return Schema::hasTable('payrelease') && DB::table('payrelease')
            ->where('emid', (int) $loan->employee)->where('lnid', (int) $loan->id)
            ->where('payid', (int) $loan->deduction)->where('paytype', 5)
            ->where('lyr', (int) $period['year'])->where('lmnth', (int) $period['month'])
            ->where('payprd', (int) $period['release_period'])->exists();
    }

    private function loanIsEligible(CompanyLoanRequest $companyLoan, ?EmLoanModel $loan): bool
    {
        return $companyLoan->status === 'approved' && $companyLoan->emloan_id !== null && $loan !== null
            && (int) $companyLoan->emloan_id === (int) $loan->id && (int) $companyLoan->employee_id === (int) $loan->employee;
    }

    private function assertEligiblePeriod(CompanyLoanRequest $companyLoan, string $key, string $field): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})-([124567])$/', trim($key))) {
            throw ValidationException::withMessages([$field => 'Select an available payroll cut-off or week.']);
        }
        $period = collect($this->eligiblePeriods($companyLoan))->firstWhere('key', trim($key));
        if (! $period) throw ValidationException::withMessages([$field => 'This payroll period is no longer available. Select a later available period.']);
        return $this->periodInfoFromKey($period['key']) + ['schedule_id' => $period['schedule_id']];
    }

    private function periodInfoFromKey(string $key): array
    {
        preg_match('/^(\d{4})-(\d{2})-([124567])$/', $key, $m);
        return $this->periodInfo((int) $m[1], (int) $m[2], (int) $m[3]) ?? [];
    }

    private function comparePeriods(string $left, string $right): int
    {
        return array_map('intval', explode('-', $left)) <=> array_map('intval', explode('-', $right));
    }

    private function recalculateSchedule(CompanyLoanRequest $companyLoan, EmLoanModel $loan): void
    {
        $approved = $companyLoan->additionalDeductionRequests()->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_APPROVED)->orderBy('approved_effective_period')->orderBy('id')->get();
        $remaining = $this->remainingBalance($loan);
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $schedules = EmLoanScheduleModel::query()->where('emloan', (int) $loan->id)->orderBy('lyr')->orderBy('lmnth')->orderBy('lperiod')->lockForUpdate()->get();

        foreach ($schedules as $schedule) {
            $period = $this->periodInfo((int) $schedule->lyr, (int) $schedule->lmnth, (int) $schedule->lperiod);
            if (! $period || CarbonImmutable::parse($period['date'], self::TIMEZONE)->lt($today)
                || $this->payrollCutoffIsReleased((int) $loan->employee, $period) || $this->scheduleAlreadyGenerated($loan, $period)) continue;

            $base = round((float) ($schedule->base_amortization ?? $schedule->amortization), 2);
            $extra = $this->effectiveAmount($approved, $period['key']);
            $amount = round(min($remaining, $base + $extra), 2);
            $schedule->forceFill(['base_amortization' => $base, 'amortization' => $amount])->save();
            $remaining = round(max(0, $remaining - $amount), 2);
        }
    }

    public function accountChargeForRequest(CompanyLoanRequest $companyLoan): ?EmployeeAccountCharge
    {
        return EmployeeAccountCharge::query()
            ->where('source_type', EmployeeAccountCharge::SOURCE_COMPANY_LOAN)
            ->where('source_id', (int) $companyLoan->id)
            ->first();
    }

    public function projectedAccountChargeRows(CompanyLoanRequest $companyLoan): array
    {
        $charge = $this->accountChargeForRequest($companyLoan);
        if (! $charge) return [];

        $rows = [];
        $schedules = $charge->schedules()
            ->orderBy('installment_sequence')
            ->orderBy('id')
            ->get();

        foreach ($schedules as $schedule) {
            $base = (float) $schedule->scheduled_amount;
            $additional = (float) ($schedule->projected_additional_amount ?? 0);
            $rows[] = [
                'installment_sequence' => $schedule->displayInstallmentSequence(),
                'payroll_cutoff_label' => $schedule->payrollCutoffLabel(),
                'base_amount' => $base,
                'additional_amount' => $additional,
                'projected_total' => (float) (($schedule->projected_total_amount ?? 0) ?: ($base + $additional)),
                'remaining_after' => (float) $schedule->remaining_after,
                'status' => (string) $schedule->status,
            ];

            // Match Cash Advance: include historical schedule statuses, then
            // stop after the final unpaid schedule that projects a zero balance.
            if ($schedule->payroll_run_key === null
                && in_array($schedule->status, [EmployeeAccountChargeSchedule::STATUS_PENDING, EmployeeAccountChargeSchedule::STATUS_PARTIAL], true)
                && $schedule->remaining_after !== null
                && (float) $schedule->remaining_after <= 0) {
                break;
            }
        }

        return $rows;
    }

    public function additionalAmountForSchedule(CompanyLoanRequest $companyLoan, EmployeeAccountChargeSchedule $schedule): float
    {
        return $this->effectiveAdditionalForSchedule($companyLoan, $schedule);
    }

    private function syncAccountChargeProjection(CompanyLoanRequest $companyLoan, EmLoanModel $loan): void
    {
        $charge = $this->accountChargeForRequest($companyLoan);
        if (! $charge) return;

        $approved = $companyLoan->additionalDeductionRequests()
            ->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_APPROVED)
            ->orderBy('approved_effective_period')->orderBy('id')->get();
        $remaining = round((float) $charge->remaining_balance, 2);
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        foreach ($charge->schedules()->orderBy('payroll_year')->orderBy('payroll_month')->orderBy('payroll_period')->lockForUpdate()->get() as $schedule) {
            $date = $schedule->scheduled_deduction_date ?: $schedule->due_date;
            if ($schedule->status === EmployeeAccountChargeSchedule::STATUS_DEDUCTED
                || ($date && CarbonImmutable::parse($date, self::TIMEZONE)->startOfDay()->lt($today))) continue;
            $key = sprintf('%04d-%02d-%d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period);
            $additional = $this->effectiveAmount($approved, $key);
            $base = round(max(0, (float) $schedule->scheduled_amount - (float) $schedule->deducted_amount), 2);
            $total = round(min($remaining, $base + $additional), 2);
            $schedule->update([
                'projected_additional_amount' => round(max(0, $total - $base), 2),
                'projected_total_amount' => $total,
                'remaining_after' => round(max(0, $remaining - $total), 2),
            ]);
            $remaining = round(max(0, $remaining - $total), 2);
        }
    }

    private function effectiveAdditionalForSchedule(CompanyLoanRequest $companyLoan, EmployeeAccountChargeSchedule $schedule): float
    {
        $approved = $companyLoan->additionalDeductionRequests()
            ->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_APPROVED)
            ->whereNotNull('approved_effective_period')
            ->where('approved_effective_period', '<=', sprintf('%04d-%02d-%d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period))
            ->orderByDesc('approved_effective_period')->orderByDesc('id')->first();
        return round((float) ($approved?->approved_amount ?? 0), 2);
    }

    private function accountChargeForLoan(?EmLoanModel $loan): ?EmployeeAccountCharge
    {
        if (! $loan) return null;
        $requestId = DB::table('company_loan_requests')->where('emloan_id', (int) $loan->id)->value('id');
        if (! $requestId) return null;
        return EmployeeAccountCharge::query()
            ->where('source_type', EmployeeAccountCharge::SOURCE_COMPANY_LOAN)
            ->where('source_id', (int) $requestId)
            ->first();
    }

    private function effectiveAmount($approved, string $period): float
    {
        $current = $approved->filter(fn (CompanyLoanAdditionalDeductionRequest $item): bool => filled($item->approved_effective_period) && $this->comparePeriods((string) $item->approved_effective_period, $period) <= 0)
            ->sortByDesc(fn (CompanyLoanAdditionalDeductionRequest $item): string => sprintf('%s-%010d', $item->approved_effective_period, (int) $item->id))->first();
        return round((float) ($current?->approved_amount ?? 0), 2);
    }
}
