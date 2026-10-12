<?php

namespace App\Services\Payroll;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OtherBenefitsGenerationService
{
    public function typeMeta(string $type): array
    {
        $type = strtolower(trim($type));

        return match ($type) {
            '13th', '13th_month', '13th-month', '13' => [
                'label' => '13th Month Pay',
                'key' => '13th',
                'run_type' => 6,
            ],
            '14th', '14th_month', '14th-month', '14' => [
                'label' => '14th Month Pay',
                'key' => '14th',
                'run_type' => 7,
            ],
            default => [
                'label' => 'Bonus',
                'key' => 'bonus',
                'run_type' => 5,
            ],
        };
    }

    public function generate(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $runType = (int) $filters['run_type'];
        $payrollPeriod = (int) $filters['cutoff'];
        $coverageType = (string) $filters['payroll_coverage_type'];
        $coverageFrom = (string) $filters['base_date_from'];
        $coverageTo = (string) $filters['base_date_to'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) $filters['on_hold'];
        $employeeId = $filters['generate_employee_id'];
        $forRegular = (int) $filters['for_regular'];
        $forProbationary = (int) $filters['for_probationary'];
        $baseOn = (string) $filters['base_on'];
        $withTax = (int) $filters['with_tax'];
        $bonusAmount = (float) $filters['bonus_amount'];

        foreach (['payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to', 'payroll_run_key'] as $requiredColumn) {
            if (! Schema::hasColumn('payrelease', $requiredColumn)) {
                throw new \RuntimeException('Payroll schedule fields are missing. Run the payroll coverage and payroll run-key migrations before generating a special benefit.');
            }
        }

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold, $employeeId)->get();
        if ($employees->isEmpty()) {
            return [
                'employee_count' => 0,
                'eligible_count' => 0,
                'row_count' => 0,
                'skipped_released_count' => 0,
                'skipped_legacy_count' => 0,
            ];
        }

        $eligibleEmployees = $employees->filter(function (object $employee) use ($employeeId, $forRegular, $forProbationary): bool {
            if ($employeeId) {
                return true;
            }

            $employmentStatus = (int) ($employee->emstat ?? 0);

            if ($employmentStatus === 0 && $forRegular === 1) {
                return true;
            }

            if ($employmentStatus === 1 && $forProbationary === 1) {
                return true;
            }

            return false;
        })->values();

        $rowCount = 0;
        $skippedReleasedCount = 0;
        $skippedLegacyCount = 0;
        $typeKey = (string) $this->typeMeta((string) ($filters['type'] ?? 'bonus'))['key'];

        DB::transaction(function () use ($eligibleEmployees, $filters, $month, $year, $runType, $payrollPeriod, $coverageType, $coverageFrom, $coverageTo, $typeKey, $baseOn, $withTax, &$rowCount, &$skippedReleasedCount, &$skippedLegacyCount): void {
            $employeeIds = $eligibleEmployees->pluck('id')->map(fn ($id) => (int) $id)->filter()->values();
            if ($employeeIds->isNotEmpty()) {
                // Serialize reruns for the same employee scope, including the first generation
                // when there are not yet any payrelease rows to lock.
                DB::table('employee')->whereIn('id', $employeeIds)->orderBy('id')->lockForUpdate()->get(['id']);
            }

            foreach ($eligibleEmployees as $employee) {
                $salaryGradeId = (int) ($employee->salid ?? 0);
                if ($salaryGradeId < 1) {
                    continue;
                }

                $employeeOnHold = (int) ($employee->ohs ?? 0);
                $runKey = $this->payrollRunKey($typeKey, $coverageType, $payrollPeriod, $month, $year, $coverageFrom, $coverageTo, $employeeOnHold, (int) $employee->id);

                if (
                    $this->hasReleasedRunRows((int) $employee->id, $month, $year, $payrollPeriod, $coverageType, $coverageFrom, $coverageTo, $employeeOnHold, $runKey)
                    || $this->hasReleasedSpecialBenefitRows((int) $employee->id, $month, $year, $typeKey, $employeeOnHold)
                    || $this->hasReleasedLegacySpecialBenefitRows($employee, $month, $year, $runType, $employeeOnHold)
                ) {
                    $skippedReleasedCount++;
                    continue;
                }

                $this->deleteDraftSpecialBenefitRows((int) $employee->id, $month, $year, $employeeOnHold, $runKey);

                $benefitAmount = $this->benefitAmountForEmployee($employee, $filters, $typeKey);
                if ($benefitAmount <= 0) {
                    continue;
                }

                $this->upsertPayrollSourceRows($employee, $month, $year, $runType, $benefitAmount, $withTax, $baseOn);

                $rowCount += $this->insertReleasedRows($employee, $month, $year, $runType, $payrollPeriod, $coverageType, $coverageFrom, $coverageTo, $runKey, $baseOn, $withTax);
            }
        });

        return [
            'employee_count' => $employees->count(),
            'eligible_count' => $eligibleEmployees->count(),
            'row_count' => $rowCount,
            'skipped_released_count' => $skippedReleasedCount,
            'skipped_legacy_count' => $skippedLegacyCount,
        ];
    }

    public function dataset(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $runType = (int) $filters['run_type'];
        $payrollPeriod = (int) $filters['cutoff'];
        $coverageType = (string) $filters['payroll_coverage_type'];
        $coverageFrom = (string) $filters['base_date_from'];
        $coverageTo = (string) $filters['base_date_to'];
        $typeKey = (string) $this->typeMeta((string) ($filters['type'] ?? 'bonus'))['key'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) $filters['on_hold'];

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold)->get()->values();
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->values();

        $releaseRows = collect();
        if ($employeeIds->isNotEmpty()) {
            $releaseQuery = DB::table('payrelease as pr')
                ->whereIn('pr.emid', $employeeIds)
                ->where('pr.lmnth', $month)
                ->where('pr.lyr', $year)
                ->where('pr.onhold', $onHold);

            if (
                Schema::hasColumn('payrelease', 'payroll_coverage_type')
                && Schema::hasColumn('payrelease', 'payroll_coverage_from')
                && Schema::hasColumn('payrelease', 'payroll_coverage_to')
                && Schema::hasColumn('payrelease', 'payroll_run_key')
            ) {
                $runPrefix = sprintf(
                    'other-benefits:%s:%s:%d:%04d-%02d:%s:%s:hold-%d:employee-',
                    $typeKey,
                    $coverageType,
                    $payrollPeriod,
                    $year,
                    $month,
                    str_replace('-', '', $coverageFrom),
                    str_replace('-', '', $coverageTo),
                    $onHold
                );

                // A legacy row has no schedule marker, so its old special-pay
                // period cannot safely be treated as the currently selected cutoff.
                $releaseQuery
                    ->where('pr.payprd', $payrollPeriod)
                    ->where('pr.payroll_coverage_type', $coverageType)
                    ->where('pr.payroll_coverage_from', $coverageFrom)
                    ->where('pr.payroll_coverage_to', $coverageTo)
                    ->where('pr.payroll_run_key', 'like', $runPrefix . '%');
            } else {
                $releaseQuery->where('pr.payprd', $payrollPeriod);
                if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
                    $releaseQuery->where('pr.payroll_coverage_type', $coverageType);
                }
            }

            $releaseRows = $releaseQuery
                ->orderBy('pr.paytype')
                ->orderBy('pr.payid')
                ->get();
        }

        $benefitNames = DB::table('benefit')->pluck('name', 'id');
        $deductionNames = DB::table('deduction')->pluck('name', 'id');

        $columns = [];
        $seen = [];

        foreach ($releaseRows as $row) {
            $payType = (int) $row->paytype;
            $payId = (int) $row->payid;
            $uniqueKey = $payType . ':' . $payId;
            if (isset($seen[$uniqueKey])) {
                continue;
            }
            $seen[$uniqueKey] = true;

            if ($payType === 1) {
                $columns[] = [
                    'key' => '1:0',
                    'paytype' => 1,
                    'payid' => 0,
                    'label' => $this->typeMeta((string) ($filters['type'] ?? 'bonus'))['label'],
                    'group' => 'positive',
                ];
                continue;
            }

            if ($payType === 2) {
                $columns[] = [
                    'key' => '2:' . $payId,
                    'paytype' => 2,
                    'payid' => $payId,
                    'label' => (string) ($benefitNames[$payId] ?? ('Benefit #' . $payId)),
                    'group' => 'positive',
                ];
                continue;
            }

            if ($payType === 4 || $payType === 7) {
                $columns[] = [
                    'key' => $payType . ':' . $payId,
                    'paytype' => $payType,
                    'payid' => $payId,
                    'label' => (string) ($deductionNames[$payId] ?? ('Deduction #' . $payId)),
                    'group' => 'negative',
                ];
            }
        }

        $amountIndex = [];
        foreach ($releaseRows as $row) {
            $employeeKey = (int) $row->emid;
            $columnKey = ((int) $row->paytype === 1) ? '1:0' : ((int) $row->paytype . ':' . (int) $row->payid);
            $amountIndex[$employeeKey][$columnKey] = round((float) $row->eeamt, 2);
        }

        $rows = [];
        $grandTotal = 0.0;

        foreach ($employees as $index => $employee) {
            $cells = [];
            $total = 0.0;

            foreach ($columns as $column) {
                $columnKey = $column['key'];
                $amount = round((float) ($amountIndex[(int) $employee->id][$columnKey] ?? 0), 2);

                $cells[$columnKey] = [
                    'amount' => $amount,
                    'text' => number_format($amount, 2),
                ];

                if ($column['group'] === 'positive') {
                    $total += $amount;
                } else {
                    $total -= $amount;
                }
            }

            $total = round($total, 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $index + 1,
                'employee_id' => (int) $employee->id,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'employee_name' => $this->employeeName($employee),
                'bank_account' => (string) ($employee->bankacc ?? ''),
                'on_hold' => (int) ($employee->ohs ?? 0),
                'cells' => $cells,
                'total' => $total,
                'total_text' => number_format($total, 2),
            ];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'grand_total' => round($grandTotal, 2),
            'grand_total_text' => number_format($grandTotal, 2),
        ];
    }

    public function previewAmount(array $filters): float
    {
        $employeeId = (int) ($filters['generate_employee_id'] ?? 0);
        if ($employeeId < 1) {
            return 0.0;
        }

        $employee = $this->employeeQuery(null, null, (int) ($filters['on_hold'] ?? 0), $employeeId)->first();
        if (! $employee) {
            return 0.0;
        }

        $typeKey = (string) $this->typeMeta((string) ($filters['type'] ?? 'bonus'))['key'];

        return $this->benefitAmountForEmployee($employee, $filters, $typeKey);
    }

    private function employeeQuery(?int $branchId, ?int $departmentId, int $onHold, ?int $employeeId = null)
    {
        $query = DB::table('employee as e')
            ->join('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->select([
                'e.id',
                'e.dtrid',
                'e.ecode',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname',
                'e.branch',
                'e.dept',
                'e.emrem',
                'es.ohs',
                'es.emstat',
                'es.salid',
                'sg.sgamount',
                'sg.sghalf',
                'sg.dayamt',
            ])
            ->where('e.emrem', 1)
            ->when($employeeId, fn ($q) => $q->where('e.id', $employeeId), function ($q) use ($branchId, $departmentId, $onHold) {
                $q->where('es.ohs', $onHold)
                    ->when($branchId, fn ($qq) => $qq->where('e.branch', $branchId))
                    ->when($departmentId, fn ($qq) => $qq->where('e.dept', $departmentId));
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');

        return $query;
    }

    private function benefitAmountForEmployee(object $employee, array $filters, string $typeKey): float
    {
        if ($typeKey === 'bonus') {
            // A bonus is the amount entered by payroll. Do not silently add
            // another full or half salary to it.
            return round(max(0.0, (float) ($filters['bonus_amount'] ?? 0)), 2);
        }

        if (
            ! empty($filters['generate_employee_id'])
            && array_key_exists('benefit_amount_override', $filters)
            && $filters['benefit_amount_override'] !== null
        ) {
            return round(max(0.0, (float) $filters['benefit_amount_override']), 2);
        }

        if ($typeKey === '13th') {
            $basicSalaryYtd = $this->yearToDateBasicSalary(
                (int) $employee->id,
                (int) $filters['year'],
                (int) $filters['month'],
                (int) $filters['cutoff'],
                (string) $filters['payroll_coverage_type'],
                (string) $filters['base_date_to']
            );
            $paid13thYtd = $this->released13thMonthPay((int) $employee->id, (int) $filters['year'], (int) $filters['month']);

            $earnedEntitlementRemaining = max(0.0, ($basicSalaryYtd / 12) - $paid13thYtd);
            $salaryInstallment = (string) ($filters['base_on'] ?? 'full') === 'half'
                ? (float) ($employee->sghalf ?? 0)
                : (float) ($employee->sgamount ?? 0);

            return round(min(max(0.0, $salaryInstallment), $earnedEntitlementRemaining), 2);
        }

        $salary = (string) ($filters['base_on'] ?? 'full') === 'half'
            ? (float) ($employee->sghalf ?? 0)
            : (float) ($employee->sgamount ?? 0);

        return round(max(0.0, $salary), 2);
    }

    private function yearToDateBasicSalary(int $employeeId, int $year, int $month, int $payrollPeriod, string $coverageType, string $coverageTo): float
    {
        $query = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lyr', $year)
            ->where('lmnth', '<=', $month)
            ->where('paytype', 1)
            ->where(function ($scope) use ($year, $month, $payrollPeriod, $coverageType, $coverageTo): void {
                $scope->where(function ($tagged) use ($coverageTo): void {
                    $tagged->whereNotNull('payroll_run_key')
                        ->where('payroll_run_key', 'not like', 'other-benefits:%')
                        ->whereNotNull('payroll_coverage_to')
                        ->where('payroll_coverage_to', '<=', $coverageTo);
                })->orWhere(function ($legacy) use ($year, $month, $payrollPeriod, $coverageType): void {
                    $legacy->whereNull('payroll_run_key')
                        ->where(function ($schedule) use ($coverageType): void {
                            $schedule->whereNull('payroll_coverage_type')
                                ->orWhere('payroll_coverage_type', $coverageType);
                        })
                        ->where(function ($periods) use ($year, $month, $payrollPeriod): void {
                            $periods->where('lmnth', '<', $month)
                                ->orWhere(function ($currentMonth) use ($month, $payrollPeriod): void {
                                    $currentMonth->where('lmnth', $month)
                                        ->where('payprd', '<=', $payrollPeriod);
                                });
                        })
                        ->where('payprd', '<=', $coverageType === 'weekly' ? 5 : 3);
                });
            });

        return round((float) $query->sum('eeamt'), 2);
    }

    private function released13thMonthPay(int $employeeId, int $year, int $throughMonth): float
    {
        $query = DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lyr', $year)
            ->where('lmnth', '<=', $throughMonth)
            ->where('paytype', 1)
            ->where('payrel', 1)
            ->where(function ($scope): void {
                $scope->where('payroll_run_key', 'like', 'other-benefits:13th:%')
                    ->orWhere(function ($legacy): void {
                        $legacy->whereNull('payroll_run_key')
                            ->where('payprd', 6);
                    });
            });

        return round((float) $query->sum('eeamt'), 2);
    }

    private function upsertPayrollSourceRows(object $employee, int $month, int $year, int $runType, float $benefitAmount, int $withTax, string $baseOn): void
    {
        $salaryGradeId = (int) ($employee->salid ?? 0);
        if ($salaryGradeId < 1) {
            return;
        }

        $payeeAmount = round(max(0.0, $benefitAmount), 2);

        $existingPayroll = DB::table('empayroll')
            ->where('emid', (int) $employee->id)
            ->where('bdid', $salaryGradeId)
            ->where('payyr', (string) $year)
            ->where('paymon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('paytype', $runType)
            ->where('roltype', 1)
            ->first();

        if ($existingPayroll) {
            DB::table('empayroll')
                ->where('emid', (int) $employee->id)
                ->where('bdid', $salaryGradeId)
                ->where('payyr', (string) $year)
                ->where('paymon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                ->where('paytype', $runType)
                ->where('roltype', 1)
                ->update([
                    'payeeamt' => $payeeAmount,
                ]);
        } else {
            DB::table('empayroll')->insert([
                'emid' => (int) $employee->id,
                'bdid' => $salaryGradeId,
                'payyr' => (string) $year,
                'paymon' => str_pad((string) $month, 2, '0', STR_PAD_LEFT),
                'paytype' => $runType,
                'roltype' => 1,
                'payeeamt' => $payeeAmount,
                'payeramt' => 0,
            ]);
        }

        if ($withTax !== 1) {
            return;
        }

        $taxPeriod = $baseOn === 'half' ? 2 : 1;
        // payeeAmount already contains the full generated benefit amount.
        // Adding the entered bonus amount again here double-counted it.
        $legacyTaxableSalary = $payeeAmount;

        $taxDefinition = DB::table('deducsched as ds')
            ->join('deduction as d', 'ds.deducid', '=', 'd.id')
            ->select([
                'd.id',
                'd.name',
                'd.deductype',
                'd.contritype',
                'ds.econtri',
                'ds.emcontri',
            ])
            ->where('d.deductype', '4')
            ->where('ds.schedtype', $taxPeriod)
            ->orderBy('d.id')
            ->first();

        if (!$taxDefinition) {
            return;
        }

        $member = DB::table('deducmember')
            ->where('deducid', (int) $taxDefinition->id)
            ->where('employee', (int) $employee->id)
            ->first();

        if (!$member) {
            return;
        }

        $employeeAmount = 0.0;
        $employerAmount = 0.0;

        $ftax = (int) ($member->ftax ?? 0);
        if ($ftax >= 1) {
            $taxBracket = DB::table('taxtableamt')
                ->where('taxtablename', $ftax)
                ->where('sgamt', '<=', $legacyTaxableSalary)
                ->orderByDesc('sgamt')
                ->first();

            if ($taxBracket) {
                $taxNumber = DB::table('taxtableno')
                    ->where('id', (int) $taxBracket->taxno)
                    ->first();

                if ($taxNumber) {
                    $taxComputation = (($legacyTaxableSalary - (float) $taxBracket->sgamt) * (((float) $taxNumber->rstaus) / 100)) + (float) $taxNumber->rexem;
                    $employeeAmount = round($taxComputation * (((float) $taxDefinition->econtri) / 100), 2);
                }
            }
        }

        $existingDeduc = DB::table('emdeduc')
            ->where('deducid', (int) $taxDefinition->id)
            ->where('emid', (int) $employee->id)
            ->where('dperiod', $runType)
            ->first();

        if ($existingDeduc) {
            DB::table('emdeduc')
                ->where('deducid', (int) $taxDefinition->id)
                ->where('emid', (int) $employee->id)
                ->where('dperiod', $runType)
                ->update([
                    'eeamt' => $employeeAmount,
                    'eramt' => $employerAmount,
                ]);
        } else {
            DB::table('emdeduc')->insert([
                'deducid' => (int) $taxDefinition->id,
                'emid' => (int) $employee->id,
                'dperiod' => $runType,
                'eeamt' => $employeeAmount,
                'eramt' => $employerAmount,
            ]);
        }
    }

    private function payrollRunKey(
        string $typeKey,
        string $coverageType,
        int $payrollPeriod,
        int $month,
        int $year,
        string $coverageFrom,
        string $coverageTo,
        int $onHold,
        int $employeeId
    ): string
    {
        return sprintf(
            'other-benefits:%s:%s:%d:%04d-%02d:%s:%s:hold-%d:employee-%d',
            $typeKey,
            $coverageType,
            $payrollPeriod,
            $year,
            $month,
            str_replace('-', '', $coverageFrom),
            str_replace('-', '', $coverageTo),
            $onHold,
            $employeeId
        );
    }

    private function payReleaseScopeQuery(
        int $employeeId,
        int $month,
        int $year,
        int $payrollPeriod,
        string $coverageType,
        string $coverageFrom,
        string $coverageTo,
        int $onHold,
        string $runKey
    )
    {
        return DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $payrollPeriod)
            ->where('onhold', $onHold)
            ->where('payroll_coverage_type', $coverageType)
            ->where('payroll_coverage_from', $coverageFrom)
            ->where('payroll_coverage_to', $coverageTo)
            ->where('payroll_run_key', $runKey);
    }

    private function hasReleasedRunRows(
        int $employeeId,
        int $month,
        int $year,
        int $payrollPeriod,
        string $coverageType,
        string $coverageFrom,
        string $coverageTo,
        int $onHold,
        string $runKey
    ): bool
    {
        return $this->payReleaseScopeQuery($employeeId, $month, $year, $payrollPeriod, $coverageType, $coverageFrom, $coverageTo, $onHold, $runKey)
            ->where('payrel', 1)
            ->exists();
    }

    private function hasReleasedSpecialBenefitRows(int $employeeId, int $month, int $year, string $typeKey, int $onHold): bool
    {
        $runKeyPrefix = sprintf('other-benefits:%s:%%:hold-%d:employee-%d', $typeKey, $onHold, $employeeId);

        return DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('onhold', $onHold)
            ->where('payrel', 1)
            ->where('payroll_run_key', 'like', $runKeyPrefix)
            ->exists();
    }

    private function hasReleasedLegacySpecialBenefitRows(object $employee, int $month, int $year, int $runType, int $onHold): bool
    {
        return DB::table('payrelease as pr')
            ->where('pr.emid', (int) $employee->id)
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $runType)
            ->where('pr.onhold', $onHold)
            ->where('pr.payrel', 1)
            ->where(function ($coverage): void {
                $coverage->whereNull('pr.payroll_coverage_type')
                    ->orWhereIn('pr.payroll_coverage_type', ['other_benefits', 'cutoff', 'custom']);
            })
            ->whereExists(function ($source) use ($employee, $month, $year, $runType): void {
                $source->selectRaw('1')
                    ->from('empayroll as ep')
                    ->whereColumn('ep.emid', 'pr.emid')
                    ->where('ep.bdid', (int) $employee->salid)
                    ->where('ep.payyr', (string) $year)
                    ->where('ep.paymon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                    ->where('ep.paytype', $runType)
                    ->where('ep.roltype', 1);
            })
            ->exists();
    }

    private function deleteDraftSpecialBenefitRows(int $employeeId, int $month, int $year, int $onHold, string $runKey): void
    {
        DB::table('payrelease')
            ->where('emid', $employeeId)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('onhold', $onHold)
            ->where('payroll_run_key', $runKey)
            ->where('payrel', 0)
            ->delete();
    }

    private function insertReleasedRows(
        object $employee,
        int $month,
        int $year,
        int $runType,
        int $payrollPeriod,
        string $coverageType,
        string $coverageFrom,
        string $coverageTo,
        string $runKey,
        string $baseOn,
        int $withTax
    ): int
    {
        $salaryGradeId = (int) ($employee->salid ?? 0);
        if ($salaryGradeId < 1) {
            return 0;
        }

        $rowCount = 0;

        $payrollRow = DB::table('empayroll')
            ->where('emid', (int) $employee->id)
            ->where('bdid', $salaryGradeId)
            ->where('payyr', (string) $year)
            ->where('paymon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('paytype', $runType)
            ->where('roltype', 1)
            ->first();

        if ($payrollRow) {
            $this->insertPayReleaseRow(
                (int) $employee->id,
                $month,
                $year,
                $payrollPeriod,
                1,
                $salaryGradeId,
                round((float) $payrollRow->payeeamt, 2),
                0.0,
                0,
                (int) ($employee->ohs ?? 0),
                $runKey,
                $coverageType,
                $coverageFrom,
                $coverageTo
            );
            $rowCount++;
        }

        if ($withTax === 1) {
            $taxPeriod = $baseOn === 'half' ? 2 : 1;

            $taxDefinition = DB::table('deducsched as ds')
                ->join('deduction as d', 'ds.deducid', '=', 'd.id')
                ->select('d.id')
                ->where('d.deductype', '4')
                ->where('ds.schedtype', $taxPeriod)
                ->orderBy('d.id')
                ->first();

            if ($taxDefinition) {
                $taxRow = DB::table('emdeduc')
                    ->where('deducid', (int) $taxDefinition->id)
                    ->where('emid', (int) $employee->id)
                    ->where('dperiod', $runType)
                    ->first();

                if ($taxRow) {
                    $this->insertPayReleaseRow(
                        (int) $employee->id,
                        $month,
                        $year,
                        $payrollPeriod,
                        7,
                        (int) $taxDefinition->id,
                        round((float) $taxRow->eeamt, 2),
                        0.0,
                        0,
                        (int) ($employee->ohs ?? 0),
                        $runKey,
                        $coverageType,
                        $coverageFrom,
                        $coverageTo
                    );
                    $rowCount++;
                }
            }
        }

        return $rowCount;
    }

    private function insertPayReleaseRow(
        int $employeeId,
        int $month,
        int $year,
        int $runType,
        int $payType,
        int $payId,
        float $eeAmount,
        float $erAmount,
        int $loanId,
        int $onHold,
        string $runKey,
        string $coverageType,
        string $coverageFrom,
        string $coverageTo
    ): void {
        $payload = [
            'emid' => $employeeId,
            'payid' => $payId,
            'lmnth' => $month,
            'lyr' => $year,
            'payprd' => $runType,
            'paytype' => $payType,
            'eeamt' => $eeAmount,
            'eramt' => $erAmount,
            'payrel' => 0,
            'lnid' => $loanId,
            'empro' => 0,
            'onhold' => $onHold,
            'payroll_coverage_type' => $coverageType,
            'payroll_coverage_from' => $coverageFrom,
            'payroll_coverage_to' => $coverageTo,
            'payroll_run_key' => $runKey,
        ];

        DB::table('payrelease')->insert($payload);
    }

    private function employeeName(object $employee): string
    {
        $middle = trim((string) ($employee->mname ?? ''));
        $middleInitial = $middle !== '' ? ' ' . mb_substr($middle, 0, 1) . '.' : '';

        return trim((string) ($employee->lname ?? '') . ', ' . (string) ($employee->fname ?? '') . $middleInitial);
    }
}
