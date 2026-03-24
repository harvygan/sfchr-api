<?php

namespace App\Services\Payroll;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OtherBenefitsGenerationService
{
    public function typeMeta(string $type): array
    {
        $type = strtolower(trim($type));

        return match ($type) {
            '13th', '13th_month', '13th-month', '13' => [
                'label' => '13th Month Pay',
                'run_type' => 6,
            ],
            '14th', '14th_month', '14th-month', '14' => [
                'label' => '14th Month Pay',
                'run_type' => 7,
            ],
            default => [
                'label' => 'Bonus',
                'run_type' => 5,
            ],
        };
    }

    public function generate(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $runType = (int) $filters['run_type'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) $filters['on_hold'];
        $employeeId = $filters['generate_employee_id'];
        $forRegular = (int) $filters['for_regular'];
        $forProbationary = (int) $filters['for_probationary'];
        $baseOn = (string) $filters['base_on'];
        $withTax = (int) $filters['with_tax'];
        $bonusAmount = (float) $filters['bonus_amount'];

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold, $employeeId)->get();
        if ($employees->isEmpty()) {
            return [
                'employee_count' => 0,
                'eligible_count' => 0,
                'row_count' => 0,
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

        DB::transaction(function () use ($employees, $eligibleEmployees, $month, $year, $runType, $baseOn, $withTax, $bonusAmount, &$rowCount): void {
            foreach ($eligibleEmployees as $employee) {
                $this->upsertPayrollSourceRows($employee, $month, $year, $runType, $baseOn, $withTax, $bonusAmount);
            }

            $this->deletePayReleaseScope($employees, $month, $year, $runType);

            foreach ($eligibleEmployees as $employee) {
                $rowCount += $this->insertReleasedRows($employee, $month, $year, $runType, $baseOn, $withTax);
            }
        });

        return [
            'employee_count' => $employees->count(),
            'eligible_count' => $eligibleEmployees->count(),
            'row_count' => $rowCount,
        ];
    }

    public function dataset(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $runType = (int) $filters['run_type'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) $filters['on_hold'];

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold)->get()->values();
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->values();

        $releaseRows = collect();
        if ($employeeIds->isNotEmpty()) {
            $releaseRows = DB::table('payrelease as pr')
                ->whereIn('pr.emid', $employeeIds)
                ->where('pr.lmnth', $month)
                ->where('pr.lyr', $year)
                ->where('pr.payprd', $runType)
                ->where('pr.onhold', $onHold)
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
                    'label' => 'Benefits',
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

    private function upsertPayrollSourceRows(object $employee, int $month, int $year, int $runType, string $baseOn, int $withTax, float $bonusAmount): void
    {
        $salaryGradeId = (int) ($employee->salid ?? 0);
        if ($salaryGradeId < 1) {
            return;
        }

        $baseSalary = $baseOn === 'half'
            ? (float) ($employee->sghalf ?? 0)
            : (float) ($employee->sgamount ?? 0);

        $payeeAmount = round($baseSalary + $bonusAmount, 2);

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
        $legacyTaxableSalary = round($payeeAmount + $bonusAmount, 2);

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

    private function deletePayReleaseScope(Collection $employees, int $month, int $year, int $runType): void
    {
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->filter()->values();
        if ($employeeIds->isEmpty()) {
            return;
        }

        DB::table('payrelease')
            ->whereIn('emid', $employeeIds)
            ->where('lmnth', $month)
            ->where('lyr', $year)
            ->where('payprd', $runType)
            ->delete();
    }

    private function insertReleasedRows(object $employee, int $month, int $year, int $runType, string $baseOn, int $withTax): int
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
                $runType,
                1,
                $salaryGradeId,
                round((float) $payrollRow->payeeamt, 2),
                0.0,
                0,
                (int) ($employee->ohs ?? 0)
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
                        $runType,
                        7,
                        (int) $taxDefinition->id,
                        round((float) $taxRow->eeamt, 2),
                        0.0,
                        0,
                        (int) ($employee->ohs ?? 0)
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
        int $onHold
    ): void {
        DB::table('payrelease')->insert([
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
        ]);
    }

    private function employeeName(object $employee): string
    {
        $middle = trim((string) ($employee->mname ?? ''));
        $middleInitial = $middle !== '' ? ' ' . mb_substr($middle, 0, 1) . '.' : '';

        return trim((string) ($employee->lname ?? '') . ', ' . (string) ($employee->fname ?? '') . $middleInitial);
    }
}
