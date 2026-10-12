<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Models\CompanyLoanAdditionalDeductionRequest;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\ValueObjects\PayrollCutoff;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

final class CashAdvanceAdditionalDeductionResolver
{
    public function parseKey(string $value, string $field = 'effective_cutoff'): PayrollCutoff
    {
        if (! preg_match('/^(\d{4})-(\d{2})-([12])$/', trim($value), $matches)) {
            throw ValidationException::withMessages([
                $field => 'Select a valid Cash Advance payroll Cut-off.',
            ]);
        }

        return new PayrollCutoff((int) $matches[1], (int) $matches[2], (int) $matches[3]);
    }

    public function cutoffDate(PayrollCutoff $cutoff): string
    {
        return $cutoff->canonicalDate();
    }

    public function cutoffForDate(mixed $value): PayrollCutoff
    {
        $date = Carbon::parse($value);

        return new PayrollCutoff(
            (int) $date->year,
            (int) $date->month,
            $date->day <= 15 ? 1 : 2
        );
    }

    public function cutoffForSchedule(EmployeeAccountChargeSchedule $schedule): ?PayrollCutoff
    {
        if ($schedule->payroll_year && $schedule->payroll_month && in_array((int) $schedule->payroll_period, [1, 2], true)) {
            return new PayrollCutoff(
                (int) $schedule->payroll_year,
                (int) $schedule->payroll_month,
                (int) $schedule->payroll_period
            );
        }

        $legacyDate = $schedule->scheduled_deduction_date ?: $schedule->due_date;
        if (! $legacyDate) {
            return null;
        }

        return $this->cutoffForDate($legacyDate);
    }

    public function effectiveAmount(EmployeeAccountCharge $charge, PayrollCutoff $cutoff): float
    {
        $effectiveDate = Carbon::parse($this->cutoffDate($cutoff));
        $requests = $charge->relationLoaded('additionalDeductionRequests')
            ? $charge->additionalDeductionRequests
            : $charge->additionalDeductionRequests()->get();

        $approved = $requests
            ->where('status', CashAdvanceAdditionalDeductionRequest::STATUS_APPROVED)
            ->filter(function (CashAdvanceAdditionalDeductionRequest $request) use ($effectiveDate): bool {
                $date = $request->approved_effective_date ?: $request->requested_effective_date;

                return $date !== null && Carbon::parse($date)->lte($effectiveDate);
            })
            ->sortByDesc(function (CashAdvanceAdditionalDeductionRequest $request): string {
                $date = $request->approved_effective_date ?: $request->requested_effective_date;

                return sprintf('%s-%010d', optional($date)->format('Y-m-d') ?? '', (int) $request->id);
            })
            ->first();

        if ($approved) {
            return round((float) ($approved->approved_amount ?? 0), 2);
        }

        if ($charge->additional_deduction_effective_date
            && Carbon::parse($charge->additional_deduction_effective_date)->lte($effectiveDate)) {
            return round((float) $charge->additional_recurring_deduction, 2);
        }

        return 0.0;
    }

    public function effectiveAmountForSchedule(EmployeeAccountCharge $charge, EmployeeAccountChargeSchedule $schedule): float
    {
        if ($charge->source_type !== EmployeeAccountCharge::SOURCE_COMPANY_LOAN) {
            $cutoff = $this->cutoffForSchedule($schedule);
            return $cutoff ? $this->effectiveAmount($charge, $cutoff) : 0.0;
        }

        if (! $charge->source_id || ! $schedule->payroll_year || ! $schedule->payroll_month || ! $schedule->payroll_period) {
            return 0.0;
        }

        $periodKey = sprintf('%04d-%02d-%d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period);
        $loan = CompanyLoanRequest::query()->find((int) $charge->source_id);
        if ($loan) {
            $approved = $loan->additionalDeductionRequests()
                ->where('status', CompanyLoanAdditionalDeductionRequest::STATUS_APPROVED)
                ->whereNotNull('approved_effective_period')
                ->where('approved_effective_period', '<=', $periodKey)
                ->orderByDesc('approved_effective_period')
                ->orderByDesc('id')
                ->first();
            if ($approved) {
                return round((float) ($approved->approved_amount ?? 0), 2);
            }
        }

        if ($charge->additional_deduction_effective_date
            && Carbon::parse($charge->additional_deduction_effective_date)->lte(Carbon::parse($schedule->scheduled_deduction_date ?: $schedule->due_date ?: now()))) {
            return round((float) $charge->additional_recurring_deduction, 2);
        }

        return 0.0;
    }

    public function displayForDate(mixed $value): string
    {
        if (! $value) {
            return '';
        }

        $date = Carbon::parse($value);
        if ($date->day === 15) {
            return str_replace('Cutoff', 'Cut-off', (new PayrollCutoff((int) $date->year, (int) $date->month, 1))->label());
        }
        if ($date->isSameDay($date->copy()->endOfMonth())) {
            return str_replace('Cutoff', 'Cut-off', (new PayrollCutoff((int) $date->year, (int) $date->month, 2))->label());
        }

        return $date->format('Y-m-d') . ' (legacy effective date)';
    }
}
