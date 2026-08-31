<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RetentionPercentagePreviewService
{
    public function preview(int $employeeId, float $percentage, int $scheduleCount): array
    {
        $referenceGross = $this->latestReleasedGross($employeeId);
        $source = 'latest_released_payroll';

        if ($referenceGross === null) {
            $referenceGross = $this->salaryHalfPay($employeeId);
            $source = 'salary_half_pay_estimate';
        }

        $estimatedDeduction = round($referenceGross * ($percentage / 100), 2);

        return [
            'percentage' => round($percentage, 4),
            'reference_gross' => $referenceGross,
            'estimated_deduction' => $estimatedDeduction,
            'source' => $source,
            'schedule_count' => $scheduleCount,
            'estimated_total' => round($estimatedDeduction * $scheduleCount, 2),
            'advisory' => true,
        ];
    }

    private function latestReleasedGross(int $employeeId): ?float
    {
        if (!Schema::hasTable('payrelease')) {
            return null;
        }

        $cycles = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('payrel', 1)
            ->whereIn('payprd', [1, 2]);
        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            $cycles->where(fn ($query) => $query->whereNull('payroll_coverage_type')->orWhere('payroll_coverage_type', 'cutoff'));
        }
        $cycle = $cycles->select(['lyr', 'lmnth', 'payprd'])
            ->orderByDesc('lyr')->orderByDesc('lmnth')->orderByDesc('payprd')->first();
        if (!$cycle) {
            return null;
        }

        $gross = DB::table('payrelease')->where('emid', $employeeId)
            ->where('lyr', $cycle->lyr)->where('lmnth', $cycle->lmnth)->where('payprd', $cycle->payprd)
            ->where('payrel', 1)->whereIn('paytype', [1, 2, 3]);
        if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            $gross->where(fn ($query) => $query->whereNull('payroll_coverage_type')->orWhere('payroll_coverage_type', 'cutoff'));
        }

        return round((float) $gross->sum('eeamt'), 2);
    }

    private function salaryHalfPay(int $employeeId): float
    {
        $row = DB::table('employee as e')
            ->leftJoin('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->where('e.id', $employeeId)
            ->orderByDesc('es.id')
            ->first(['sg.sghalf', 'sg.sgamount']);

        if (!$row) {
            return 0.0;
        }

        $half = (float) ($row->sghalf ?? 0);

        return round($half > 0 ? $half : ((float) ($row->sgamount ?? 0) / 2), 2);
    }
}
