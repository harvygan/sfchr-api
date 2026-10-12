<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calculates compensation withholding from the configured tax table.
 *
 * taxtableno.rstaus stores the marginal rate and rexem stores the fixed tax
 * amount for the selected range. taxtableamt.sgamt stores each range's lower
 * bound, and taxtableamt.taxno stores the NOH sequence rather than the
 * taxtableno primary key. A null result means no usable table is assigned.
 */
class WithholdingTaxCalculator
{
    public function calculate(
        int $employeeId,
        int $deductionId,
        float $taxableCompensation,
        float $employeeSharePercent = 100.0,
        ?int $employeeTaxTableId = null,
    ): ?float {
        $details = $this->calculateDetailed(
            $employeeId,
            $deductionId,
            $taxableCompensation,
            $employeeSharePercent,
            $employeeTaxTableId,
        );

        return $details['tax'] ?? null;
    }

    /**
     * Return the configured bracket and each value used by the tax formula.
     * The caller supplies the compensation base and the appropriate table
     * assignment; this method does not decide regular versus supplementary pay.
     *
     * @return array<string, int|float|string|null>|null
     */
    public function calculateDetailed(
        int $employeeId,
        int $deductionId,
        float $taxableCompensation,
        float $employeeSharePercent = 100.0,
        ?int $employeeTaxTableId = null,
    ): ?array {
        if (
            $employeeId < 1
            || $deductionId < 1
            || !Schema::hasTable('taxtablename')
            || !Schema::hasTable('taxtableno')
            || !Schema::hasTable('taxtableamt')
        ) {
            return null;
        }

        $tableId = $this->resolveTaxTableId($employeeId, $deductionId, $employeeTaxTableId);
        if (!$tableId) {
            return null;
        }

        $taxableCompensation = max(0.0, round($taxableCompensation, 2));
        $tableTitle = (string) (DB::table('taxtablename')->where('id', $tableId)->value('taxtitle') ?? '');
        $range = DB::table('taxtableamt as amount')
            ->join('taxtableno as rate', function ($join) use ($deductionId) {
                $join->on('rate.noh', '=', 'amount.taxno')
                    ->where('rate.deduction', '=', $deductionId);
            })
            ->where('amount.taxtablename', $tableId)
            ->where('amount.sgamt', '<=', $taxableCompensation)
            ->orderByDesc('amount.sgamt')
            ->orderBy('rate.noh')
            ->first([
                'amount.sgamt',
                'amount.taxno',
                'rate.noh',
                'rate.rstaus',
                'rate.rexem',
            ]);

        if (!$range) {
            return [
                'method' => 'tax_table',
                'tax_table_id' => $tableId,
                'tax_table_title' => $tableTitle,
                'taxable_compensation' => $taxableCompensation,
                'bracket_noh' => null,
                'bracket_min' => null,
                'bracket_max' => null,
                'fixed_tax' => 0.0,
                'rate_percent' => 0.0,
                'excess_amount' => 0.0,
                'tax_on_excess' => 0.0,
                'tax_before_employee_share' => 0.0,
                'employee_share_percent' => max(0.0, $employeeSharePercent),
                'tax' => 0.0,
            ];
        }

        $rate = (float) ($range->rstaus ?? 0) / 100;
        $ratePercent = (float) ($range->rstaus ?? 0);
        $fixedTax = (float) ($range->rexem ?? 0);
        $bracketMin = (float) ($range->sgamt ?? 0);
        $excess = max(0.0, $taxableCompensation - $bracketMin);
        $taxOnExcess = $excess * $rate;
        $taxBeforeEmployeeShare = max(0.0, $fixedTax + $taxOnExcess);
        $sharePercent = max(0.0, $employeeSharePercent);
        $tax = round($taxBeforeEmployeeShare * $sharePercent / 100, 2);

        $nextBracketMin = DB::table('taxtableamt')
            ->where('taxtablename', $tableId)
            ->where('sgamt', '>', $bracketMin)
            ->orderBy('sgamt')
            ->value('sgamt');
        $bracketMax = $nextBracketMin === null
            ? null
            : max($bracketMin, round((float) $nextBracketMin - 0.01, 2));

        return [
            'method' => 'tax_table',
            'tax_table_id' => $tableId,
            'tax_table_title' => $tableTitle,
            'taxable_compensation' => $taxableCompensation,
            'bracket_noh' => (int) ($range->noh ?? $range->taxno ?? 0),
            'bracket_min' => $bracketMin,
            'bracket_max' => $bracketMax,
            'fixed_tax' => round($fixedTax, 2),
            'rate_percent' => $ratePercent,
            'excess_amount' => round($excess, 2),
            'tax_on_excess' => round($taxOnExcess, 4),
            'tax_before_employee_share' => round($taxBeforeEmployeeShare, 4),
            'employee_share_percent' => $sharePercent,
            'tax' => $tax,
        ];
    }

    private function resolveTaxTableId(int $employeeId, int $deductionId, ?int $employeeTaxTableId): ?int
    {
        if (!Schema::hasColumn('taxtablename', 'deduction')) {
            return null;
        }

        if ($this->tableBelongsToDeduction($employeeTaxTableId, $deductionId)) {
            return $employeeTaxTableId;
        }

        if (Schema::hasTable('employee') && Schema::hasColumn('employee', 'taxexemp')) {
            $employeeTableId = DB::table('employee')->where('id', $employeeId)->value('taxexemp');
            if ($this->tableBelongsToDeduction((int) $employeeTableId, $deductionId)) {
                return (int) $employeeTableId;
            }
        }

        if (
            Schema::hasTable('deducmember')
            && Schema::hasColumn('deducmember', 'ftax')
        ) {
            $legacyTableId = DB::table('deducmember')
                ->where('employee', $employeeId)
                ->where('deducid', $deductionId)
                ->value('ftax');
            if ($this->tableBelongsToDeduction((int) $legacyTableId, $deductionId)) {
                return (int) $legacyTableId;
            }
        }

        // Keep single-table setups usable without requiring duplicate employee
        // assignment data. Multiple tables still require an explicit choice.
        $tableIds = DB::table('taxtablename')
            ->where('deduction', $deductionId)
            ->whereNotNull('taxtitle')
            ->whereRaw("TRIM(taxtitle) <> ''")
            ->orderBy('id')
            ->limit(2)
            ->pluck('id');

        return $tableIds->count() === 1 ? (int) $tableIds->first() : null;
    }

    private function tableBelongsToDeduction(?int $tableId, int $deductionId): bool
    {
        if (!$tableId || $tableId < 1) {
            return false;
        }

        return DB::table('taxtablename')
            ->where('id', $tableId)
            ->where('deduction', $deductionId)
            ->exists();
    }
}
