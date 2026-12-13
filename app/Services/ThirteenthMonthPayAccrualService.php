<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canonical released-payroll accrual calculation for the 13th month report
 * and employee advance availability.
 */
final class ThirteenthMonthPayAccrualService
{
    private const ACADEMIC_DIVISION_CODES = ['DIV-001', 'DIV-009'];

    /** @return list<int> Payroll years with released payroll for this employee. */
    public function releasedYearsForEmployee(int $employeeId): array
    {
        if (! Schema::hasTable('payrelease')
            || ! Schema::hasColumn('payrelease', 'emid')
            || ! Schema::hasColumn('payrelease', 'lyr')
            || ! Schema::hasColumn('payrelease', 'paytype')) {
            return [];
        }

        return DB::table('payrelease')
            ->where('emid', $employeeId)
            ->whereIn('paytype', [1, 4, 6])
            ->when(Schema::hasColumn('payrelease', 'payrel'), fn ($query) => $query->where('payrel', 1))
            ->whereNotNull('lyr')
            ->distinct()
            ->orderByDesc('lyr')
            ->pluck('lyr')
            ->map(fn ($year) => (int) $year)
            ->filter(fn (int $year) => $year >= 2000 && $year <= 2100)
            ->values()
            ->all();
    }

    /** @return array<int, float> month number => remaining accrued amount */
    public function remainingMonthlyAccruals(int $year, int $employeeId): array
    {
        $employee = collect($this->forYear($year, employeeId: $employeeId)['data'])
            ->firstWhere('employee_id', $employeeId);

        if (! $employee) {
            return [];
        }

        $months = [];
        foreach ($employee['breakdown'] as $cutoff) {
            $month = (int) ($cutoff['payroll_month'] ?? 0);
            if ($month < 1 || $month > 12) {
                continue;
            }
            $months[$month] = ($months[$month] ?? 0.0) + max(0.0, (float) ($cutoff['accrued'] ?? 0));
        }

        foreach ($months as &$amount) {
            $amount = round($amount, 2);
        }
        unset($amount);

        return $months;
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, totals: array<string, float|int>}
     */
    public function forYear(
        int $year,
        ?int $branchId = null,
        ?int $departmentId = null,
        ?int $employeeId = null,
    ): array {
        if (! Schema::hasTable('payrelease') || ! Schema::hasTable('employee')) {
            return [
                'data' => [],
                'totals' => ['employees' => 0, 'cutoffs' => 0, 'basic_pay' => 0.0, 'net_basic_pay' => 0.0, 'thirteenth_month' => 0.0],
            ];
        }

        $query = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->where('pr.lyr', $year)
            ->whereIn('pr.paytype', [1, 4, 6])
            ->when($branchId, fn ($builder) => $builder->where('e.branch', $branchId))
            ->when($departmentId, fn ($builder) => $builder->where('e.dept', $departmentId))
            ->when($employeeId, fn ($builder) => $builder->where('e.id', $employeeId));

        if (Schema::hasColumn('payrelease', 'payrel')) {
            $query->where('pr.payrel', 1);
        }

        $select = [
            'pr.emid as employee_id',
            'pr.lmnth as payroll_month',
            'pr.lyr as payroll_year',
            'pr.payprd as period_id',
            'pr.paytype',
            'pr.payid',
            'pr.eeamt as amount',
            'e.ecode as employee_code',
            'e.lname',
            'e.fname',
            'e.mname',
            'b.name as branch_name',
            'd.name as department_name',
            'e.dept as department_id',
        ];

        if (Schema::hasColumn('comoffice', 'code')) {
            $select[] = 'd.code as department_code';
        }
        if (Schema::hasColumn('employee', 'account_group')) {
            $select[] = 'e.account_group';
        }

        foreach ([
            'payroll_run_key',
            'payroll_coverage_type',
            'payroll_coverage_from',
            'payroll_coverage_to',
            'charge_source_type',
            'retention_source_type',
        ] as $column) {
            if (Schema::hasColumn('payrelease', $column)) {
                $select[] = "pr.{$column}";
            }
        }

        $deductionNames = Schema::hasTable('deduction')
            ? DB::table('deduction')->pluck('name', 'id')->all()
            : [];
        $periodNames = Schema::hasTable('payperiordrec')
            ? DB::table('payperiordrec')->pluck('title', 'id')->all()
            : [];

        $runBuckets = [];
        foreach ($query->orderBy('e.lname')->orderBy('e.fname')->orderBy('pr.lmnth')->orderBy('pr.payprd')->get($select) as $row) {
            $employeeIdForRow = (int) $row->employee_id;
            $runKey = $this->runKey($row);
            $bucketKey = $employeeIdForRow.'|'.$runKey;

            if (! isset($runBuckets[$bucketKey])) {
                $runBuckets[$bucketKey] = [
                    'employee_id' => $employeeIdForRow,
                    'employee_code' => (string) ($row->employee_code ?? ''),
                    'name' => $this->employeeName($row),
                    'branch' => (string) ($row->branch_name ?? ''),
                    'department' => (string) ($row->department_name ?? ''),
                    'department_id' => (int) ($row->department_id ?? 0),
                    'department_code' => (string) ($row->department_code ?? ''),
                    'is_academic' => in_array(strtoupper(trim((string) ($row->account_group ?? ''))), self::ACADEMIC_DIVISION_CODES, true),
                    'payroll_month' => (int) $row->payroll_month,
                    'payroll_year' => (int) $row->payroll_year,
                    'period_id' => (int) $row->period_id,
                    'period_name' => (string) ($periodNames[(int) $row->period_id] ?? ''),
                    'coverage_type' => (string) ($row->payroll_coverage_type ?? ''),
                    'coverage_from' => $row->payroll_coverage_from ?? null,
                    'coverage_to' => $row->payroll_coverage_to ?? null,
                    'has_basic' => false,
                    // paytype=1 is the released basic salary calculated from
                    // the salary grade assigned to this historical payroll run.
                    'basic_pay' => 0.0,
                    'late' => 0.0,
                    'undertime' => 0.0,
                ];
            }

            $payType = (int) $row->paytype;
            $amount = round((float) ($row->amount ?? 0), 2);
            if ($payType === 1) {
                $runBuckets[$bucketKey]['has_basic'] = true;
                $runBuckets[$bucketKey]['basic_pay'] += $amount;
                continue;
            }

            $deductionName = (string) ($deductionNames[(int) $row->payid] ?? '');
            $classification = strtolower(trim(implode(' ', [
                $deductionName,
                (string) ($row->charge_source_type ?? ''),
                (string) ($row->retention_source_type ?? ''),
            ])));
            if (preg_match('/\blates?\b/', $classification) === 1) {
                $runBuckets[$bucketKey]['late'] += $amount;
            } elseif (preg_match('/\bunder[\s_-]*time\b/', $classification) === 1) {
                $runBuckets[$bucketKey]['undertime'] += $amount;
            }
        }

        $employeeBuckets = [];
        $cutoffCount = 0;
        $grandBasicPay = 0.0;
        $grandNetBasicPay = 0.0;

        foreach ($runBuckets as $run) {
            if (! $run['has_basic']) {
                continue;
            }

            $basicPay = round((float) $run['basic_pay'], 2);
            $late = round((float) $run['late'], 2);
            $undertime = round((float) $run['undertime'], 2);
            // Unpaid leave / leave without credit is applied when payroll
            // calculates the released grade-based basic salary. Only lateness
            // and undertime are separate eligible deduction rows here.
            $netBasicPay = max(0.0, round($basicPay - $late - $undertime, 2));
            $run['basic_pay'] = $basicPay;
            $run['late'] = $late;
            $run['undertime'] = $undertime;
            $run['net_basic_pay'] = $netBasicPay;
            $run['accrued'] = $netBasicPay / 12;
            $run['period_label'] = $this->periodLabel($run);

            if (! isset($employeeBuckets[$run['employee_id']])) {
                $employeeBuckets[$run['employee_id']] = [
                    'employee_id' => $run['employee_id'],
                    'employee_code' => $run['employee_code'],
                    'name' => $run['name'],
                    'branch' => $run['branch'],
                    'department' => $run['department'],
                    'department_id' => $run['department_id'],
                    'department_code' => $run['department_code'],
                    'is_academic' => $run['is_academic'],
                    'cutoffs' => 0,
                    'basic_pay' => 0.0,
                    'net_basic_pay' => 0.0,
                    'thirteenth_month' => 0.0,
                    'breakdown' => [],
                ];
            }

            $employeeBuckets[$run['employee_id']]['cutoffs']++;
            $employeeBuckets[$run['employee_id']]['basic_pay'] += $basicPay;
            $employeeBuckets[$run['employee_id']]['net_basic_pay'] += $netBasicPay;
            $employeeBuckets[$run['employee_id']]['breakdown'][] = [
                'period' => $run['period_label'],
                'payroll_month' => (int) $run['payroll_month'],
                'period_id' => (int) $run['period_id'],
                'period_name' => (string) $run['period_name'],
                'coverage_type' => (string) $run['coverage_type'],
                'coverage_from' => $run['coverage_from'],
                'coverage_to' => $run['coverage_to'],
                'basic_pay' => $basicPay,
                'late' => $late,
                'undertime' => $undertime,
                'net_basic_pay' => $netBasicPay,
                'accrued' => $run['accrued'],
                'claimed' => 0.0,
            ];

            $cutoffCount++;
            $grandBasicPay += $basicPay;
            $grandNetBasicPay += $netBasicPay;
        }

        $claimedByEmployeeMonth = $this->claimedAmountsByEmployeeMonth($year, $employeeId);
        $rows = array_values($employeeBuckets);
        $grandAccrued = 0.0;
        foreach ($rows as &$employee) {
            foreach (['basic_pay', 'net_basic_pay'] as $amountField) {
                $employee[$amountField] = round((float) $employee[$amountField], 2);
            }

            $claimsForEmployee = $claimedByEmployeeMonth[(int) $employee['employee_id']] ?? [];
            $claimedTotal = $this->reduceClaimedAccruals($employee['breakdown'], $claimsForEmployee);
            $employee['claimed_thirteenth_month'] = $claimedTotal;
            $employee['thirteenth_month'] = max(0.0, round(array_sum(array_column($employee['breakdown'], 'accrued')), 2));
            $grandAccrued += $employee['thirteenth_month'];
        }
        unset($employee);

        usort($rows, fn (array $a, array $b) => strcasecmp((string) $a['name'], (string) $b['name']));

        return [
            'data' => $rows,
            'totals' => [
                'employees' => count($rows),
                'cutoffs' => $cutoffCount,
                'basic_pay' => round($grandBasicPay, 2),
                'net_basic_pay' => round($grandNetBasicPay, 2),
                'thirteenth_month' => round($grandAccrued, 2),
            ],
        ];
    }

    /**
     * @return array<int, array<int, float>> employee id => payroll month => consumed accrual
     */
    private function claimedAmountsByEmployeeMonth(int $year, ?int $employeeId): array
    {
        if (! Schema::hasTable('benefit_advance_requests')
            || ! Schema::hasColumn('benefit_advance_requests', 'claimed_at')
            || ! Schema::hasColumn('benefit_advance_requests', 'payroll_year')) {
            return [];
        }

        return DB::table('benefit_advance_requests')
            ->where('payroll_year', $year)
            ->whereNotNull('claimed_at')
            ->where('status', 'approved')
            ->whereNotNull('approved_advance_amount')
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->select('employee_id', 'advance_month')
            ->selectRaw('SUM(requested_amount) as claimed_amount')
            ->groupBy('employee_id', 'advance_month')
            ->get()
            ->groupBy(fn (object $row) => (int) $row->employee_id)
            ->map(fn ($rows) => $rows->mapWithKeys(fn (object $row) => [(int) $row->advance_month => (float) $row->claimed_amount])->all())
            ->all();
    }

    /**
     * Reduce each claimed month's 13th-month accrual, allocating claims to its cutoff detail.
     * Returns the amount actually applied, capped to the released accrual for the year.
     *
     * @param array<int, array<string, mixed>> $breakdown
     * @param array<int, float> $claimsByMonth
     */
    private function reduceClaimedAccruals(array &$breakdown, array $claimsByMonth): float
    {
        $claimedTotal = 0.0;
        foreach ($claimsByMonth as $month => $requestedClaim) {
            $indices = [];
            $monthAccrued = 0.0;
            foreach ($breakdown as $index => $item) {
                if ((int) ($item['payroll_month'] ?? 0) !== (int) $month) {
                    continue;
                }
                $indices[] = $index;
                $monthAccrued += max(0.0, (float) ($item['accrued'] ?? 0));
            }

            $remainingClaim = min(max(0.0, (float) $requestedClaim), round($monthAccrued, 2));
            $claimedTotal += $remainingClaim;
            foreach ($indices as $index) {
                if ($remainingClaim <= 0) {
                    break;
                }
                $cutoffAccrued = max(0.0, (float) ($breakdown[$index]['accrued'] ?? 0));
                $reduction = min($cutoffAccrued, $remainingClaim);
                $breakdown[$index]['claimed'] = round((float) ($breakdown[$index]['claimed'] ?? 0) + $reduction, 2);
                $breakdown[$index]['accrued'] = max(0.0, $cutoffAccrued - $reduction);
                $remainingClaim -= $reduction;
            }
        }

        return round($claimedTotal, 2);
    }

    private function runKey(object $row): string
    {
        $payrollRunKey = trim((string) ($row->payroll_run_key ?? ''));
        if ($payrollRunKey !== '') {
            return 'run:'.$payrollRunKey;
        }

        return implode(':', [
            (string) ($row->payroll_year ?? ''),
            (string) ($row->payroll_month ?? ''),
            (string) ($row->period_id ?? ''),
            (string) ($row->payroll_coverage_type ?? ''),
            (string) ($row->payroll_coverage_from ?? ''),
            (string) ($row->payroll_coverage_to ?? ''),
        ]);
    }

    private function employeeName(object $row): string
    {
        $lastName = trim((string) ($row->lname ?? ''));
        $firstName = trim((string) ($row->fname ?? ''));
        $middleName = trim((string) ($row->mname ?? ''));
        $name = trim($lastName.', '.$firstName.' '.$middleName);

        return $name !== '' ? $name : (string) ($row->employee_code ?? 'Employee');
    }

    private function periodLabel(array $run): string
    {
        $parts = [];
        if (! empty($run['coverage_from']) && ! empty($run['coverage_to'])) {
            $from = Carbon::parse($run['coverage_from']);
            $to = Carbon::parse($run['coverage_to']);
            $parts[] = $from->format('M j').' - '.$to->format('M j, Y');
        } else {
            $month = max(1, min(12, (int) $run['payroll_month']));
            $parts[] = Carbon::create((int) $run['payroll_year'], $month, 1)->format('F Y');
        }

        if ($run['period_name'] !== '') {
            $parts[] = $run['period_name'];
        }
        if ($run['coverage_type'] !== '') {
            $parts[] = ucwords(str_replace(['_', '-'], ' ', $run['coverage_type']));
        }

        return implode(' | ', $parts);
    }
}
