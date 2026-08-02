<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use Carbon\Carbon;

class RetentionScheduleCalculator
{
    public const FREQUENCY_SEMI_MONTHLY = 'semi_monthly';
    public const FREQUENCY_MONTHLY_MONTH_END = 'monthly_month_end';

    public function normalize(?string $frequency): string
    {
        return match ((string) $frequency) {
            '30', self::FREQUENCY_MONTHLY_MONTH_END => self::FREQUENCY_MONTHLY_MONTH_END,
            default => self::FREQUENCY_SEMI_MONTHLY,
        };
    }

    public function label(?string $frequency): string
    {
        return $this->normalize($frequency) === self::FREQUENCY_MONTHLY_MONTH_END
            ? 'Monthly — Month-End Payroll Only'
            : 'Every Payroll — 15th and Month-End';
    }

    public function isDue(EmployeeRetentionSetting $setting, int $year, int $month, int $period, ?string $coverageTo = null, ?string $coverageType = 'cutoff'): bool
    {
        if ($coverageType !== null && $coverageType !== 'cutoff') {
            return false;
        }
        if (!in_array($period, [1, 2], true)) {
            return false;
        }
        if ($this->normalize($setting->deduction_frequency) === self::FREQUENCY_MONTHLY_MONTH_END && $period !== 2) {
            return false;
        }
        $cutoffDate = $coverageTo
            ? Carbon::parse($coverageTo)->startOfDay()
            : ($period === 1 ? Carbon::createSafe($year, $month, 15) : Carbon::createSafe($year, $month, 1)->endOfMonth());
        $start = $setting->deduction_start_date ?: optional($setting->retentionRequest)->deduction_start_date;
        if ($start && $cutoffDate->lt(Carbon::parse($start)->startOfDay())) {
            return false;
        }
        if ($setting->ended_at && $cutoffDate->gt($setting->ended_at->copy()->endOfDay())) {
            return false;
        }
        return true;
    }

    public function projected(EmployeeRetentionSetting $setting, ?EmployeeRetentionRequest $request = null, int $limit = 120): array
    {
        $request ??= $setting->retentionRequest;
        $start = $setting->deduction_start_date ?: $request?->deduction_start_date ?: $setting->started_at;
        if (!$start) {
            return [];
        }
        $remaining = round((float) ($request?->total_amount ?? 0), 2);
        if ($remaining <= 0) {
            return [];
        }
        $frequency = $this->normalize($setting->deduction_frequency ?: $request?->deduction_frequency);
        $cursor = Carbon::parse($start)->startOfMonth();
        $rows = [];
        for ($i = 0; $i < $limit && $remaining > 0; $i++) {
            foreach ([15, $cursor->copy()->endOfMonth()->day] as $day) {
                if ($frequency === self::FREQUENCY_MONTHLY_MONTH_END && $day === 15) {
                    continue;
                }
                $date = $cursor->copy()->day($day);
                if ($date->lt(Carbon::parse($start)->startOfDay())) {
                    continue;
                }
                $amount = min(round((float) $setting->deduction_amount, 2), $remaining);
                $remaining = round($remaining - $amount, 2);
                $rows[] = [
                    'installment' => count($rows) + 1,
                    'scheduled_date' => $date->toDateString(),
                    'payroll_cutoff' => $day === 15 ? '15th Payroll' : 'Month-End Payroll',
                    'amount' => $amount,
                    'projected_remaining' => $remaining,
                    'status' => 'projected',
                ];
                if ($remaining <= 0) {
                    break 2;
                }
            }
            $cursor->addMonth()->startOfMonth();
        }
        return $rows;
    }
}
