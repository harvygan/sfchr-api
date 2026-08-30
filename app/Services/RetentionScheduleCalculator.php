<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\ValueObjects\PayrollCutoff;

final class RetentionScheduleCalculator
{
    public const FREQUENCY_SEMI_MONTHLY = PayrollDeductionScheduleService::FREQUENCY_SEMI_MONTHLY;
    public const FREQUENCY_MONTHLY_FIRST_CUTOFF = PayrollDeductionScheduleService::FREQUENCY_MONTHLY_FIRST_CUTOFF;
    public const FREQUENCY_MONTHLY_MONTH_END = PayrollDeductionScheduleService::FREQUENCY_MONTHLY_MONTH_END;

    public function __construct(private readonly PayrollDeductionScheduleService $cutoffs)
    {
    }

    public function normalize(?string $frequency): string
    {
        return $this->cutoffs->normalizeFrequency($frequency);
    }

    public function label(?string $frequency): string
    {
        return $this->cutoffs->label((string) $frequency);
    }

    public function isDue(EmployeeRetentionSetting $setting, int $year, int $month, int $period, ?string $coverageTo = null, ?string $coverageType = 'cutoff'): bool
    {
        return $setting->schedules()
            ->where('payroll_year', $year)
            ->where('payroll_month', $month)
            ->where('payroll_period', $period)
            ->whereIn('status', ['pending', 'reversed'])
            ->exists();
    }

    public function schedule(PayrollCutoff $start, PayrollCutoff $end, string $frequency, ?float $fixedAmount = null): array
    {
        return collect($this->cutoffs->enumerate($start, $end, $frequency))
            ->values()
            ->map(fn (PayrollCutoff $cutoff, int $index) => array_merge($cutoff->toArray(), [
                'installment' => $index + 1,
                'amount' => $fixedAmount === null ? null : round($fixedAmount, 2),
                'status' => 'projected',
            ]))
            ->all();
    }

    public function projected(EmployeeRetentionSetting $setting, ?EmployeeRetentionRequest $request = null, int $limit = 120): array
    {
        $remaining = ($setting->deduction_method ?: $setting->deduction_type) === EmployeeRetentionRequest::TYPE_PERCENTAGE
            ? null
            : round((float) ($request?->total_amount ?? 0), 2);

        $rows = $setting->relationLoaded('schedules')
            ? $setting->schedules->sortBy('installment_sequence')->take($limit)
            : $setting->schedules()->orderBy('installment_sequence')->limit($limit)->get();

        return $rows
            ->map(function ($row) use ($setting, &$remaining): array {
                $cutoff = new PayrollCutoff((int) $row->payroll_year, (int) $row->payroll_month, (int) $row->payroll_period);
                if ($remaining !== null) {
                    $remaining = (float) max(0, round($remaining - (float) $row->scheduled_amount, 2));
                }

                return [
                'schedule_id' => $row->id === null ? null : (int) $row->id,
                'installment' => (int) $row->installment_sequence,
                'year' => (int) $row->payroll_year,
                'month' => (int) $row->payroll_month,
                'cutoff' => (int) $row->payroll_period,
                'scheduled_date' => $cutoff->label(),
                'payroll_cutoff' => $cutoff->cutoff === 1 ? '15th Cutoff' : '30th Cutoff',
                'amount' => $row->scheduled_amount === null ? null : (float) $row->scheduled_amount,
                'deduction_method' => $setting->deduction_method ?: $setting->deduction_type,
                'deduction_percentage' => $setting->deduction_percentage === null ? null : (float) $setting->deduction_percentage,
                'projected_remaining' => $remaining,
                'status' => (string) $row->status,
                ];
            })->all();
    }
}
