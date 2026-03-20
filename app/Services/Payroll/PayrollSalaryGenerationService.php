<?php

namespace App\Services\Payroll;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PayrollSalaryGenerationService
{
    public function employeeQuery(?int $branchId, ?int $departmentId, int $onHold = 0)
    {
        $query = DB::table('employee as e')
            ->join('emsalary as es', 'es.emid', '=', 'e.id')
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
                'es.salid',
                'es.emstat',
                'es.ohs',
            ])
            ->where('e.emrem', 1)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');

        if (Schema::hasColumn('emsalary', 'ohs')) {
            if ((int) $onHold === 1) {
                $query->where('es.ohs', 1);
            } else {
                $query->where(function ($q) {
                    $q->whereNull('es.ohs')
                        ->orWhere('es.ohs', 0)
                        ->orWhere('es.ohs', '0')
                        ->orWhere('es.ohs', '');
                });
            }
        }

        return $query;
    }

    public function generate(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) ($filters['on_hold'] ?? 0);

        [$dateFrom, $dateTo] = $this->resolveRange(
            $month,
            $year,
            $cutoff,
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null
        );

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold)->get();

        if ($employees->isEmpty()) {
            return [
                'employee_count' => 0,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ];
        }

        DB::transaction(function () use ($employees, $month, $year, $cutoff, $onHold, $dateFrom, $dateTo) {
            $employeeIds = $employees->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

            DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold)
                ->delete();

            if (Schema::hasTable('paycontribreak')) {
                DB::table('paycontribreak')
                    ->whereIn('emid', $employeeIds)
                    ->where('lmnth', $month)
                    ->where('lyr', $year)
                    ->where('payprd', $cutoff)
                    ->delete();
            }

            foreach ($employees as $employee) {
                $this->generateEmployee($employee, $month, $year, $cutoff, $onHold, $dateFrom, $dateTo);
            }
        });

        return [
            'employee_count' => $employees->count(),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    public function deleteGenerated(array $filters): int
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $onHold = (int) ($filters['on_hold'] ?? 0);

        $employeeIds = $this->employeeQuery($filters['branch_id'], $filters['department_id'], $onHold)
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($employeeIds->isEmpty()) {
            return 0;
        }

        $count = 0;

        DB::transaction(function () use (&$count, $employeeIds, $month, $year, $cutoff, $onHold) {
            $count = DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->where('onhold', $onHold)
                ->delete();

            if (Schema::hasTable('paycontribreak')) {
                DB::table('paycontribreak')
                    ->whereIn('emid', $employeeIds)
                    ->where('lmnth', $month)
                    ->where('lyr', $year)
                    ->where('payprd', $cutoff)
                    ->delete();
            }
        });

        return $count;
    }

    public function dataset(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $onHold = (int) ($filters['on_hold'] ?? 0);
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];

        $employeesBase = $this->employeeQuery($branchId, $departmentId, $onHold)->get();

        $releaseRows = DB::table('payrelease as pr')
            ->leftJoin('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.lmnth', $month)
            ->where('pr.lyr', $year)
            ->where('pr.payprd', $cutoff)
            ->where('pr.onhold', $onHold)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->get([
                'pr.emid',
                'pr.payid',
                'pr.paytype',
                'pr.eeamt',
                'e.ecode',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname',
            ]);

        $employeeMap = [];

        foreach ($employeesBase as $employee) {
            $employeeMap[(int) $employee->id] = (object) [
                'id' => (int) $employee->id,
                'ecode' => (string) ($employee->ecode ?? ''),
                'bankacc' => (string) ($employee->bankacc ?? ''),
                'lname' => (string) ($employee->lname ?? ''),
                'fname' => (string) ($employee->fname ?? ''),
                'mname' => (string) ($employee->mname ?? ''),
            ];
        }

        foreach ($releaseRows as $row) {
            $employeeId = (int) $row->emid;

            if (!isset($employeeMap[$employeeId])) {
                $employeeMap[$employeeId] = (object) [
                    'id' => $employeeId,
                    'ecode' => (string) ($row->ecode ?? ''),
                    'bankacc' => (string) ($row->bankacc ?? ''),
                    'lname' => (string) ($row->lname ?? ''),
                    'fname' => (string) ($row->fname ?? ''),
                    'mname' => (string) ($row->mname ?? ''),
                ];
            }
        }

        if (empty($employeeMap)) {
            return [
                'columns' => [],
                'rows' => [],
                'grand_total' => 0,
                'grand_total_text' => '0.00',
            ];
        }

        $columns = $this->buildColumns($releaseRows);
        $releaseMap = [];

        foreach ($releaseRows as $row) {
            $employeeId = (int) $row->emid;
            $key = $this->columnKey((int) $row->paytype, (int) $row->payid);

            if (!isset($releaseMap[$employeeId])) {
                $releaseMap[$employeeId] = [];
            }

            $releaseMap[$employeeId][$key] = round(
                (float) ($releaseMap[$employeeId][$key] ?? 0) + (float) ($row->eeamt ?? 0),
                2
            );
        }

        $rows = [];
        $grandTotal = 0.0;
        $index = 1;

        foreach ($employeeMap as $employeeId => $employee) {
            $amounts = [];
            $positive = 0.0;
            $negative = 0.0;

            foreach ($columns as $column) {
                $value = (float) ($releaseMap[(int) $employeeId][$column['key']] ?? 0);
                $amounts[$column['key']] = round($value, 2);

                if ($column['sign'] === 1) {
                    $positive += $value;
                } else {
                    $negative += $value;
                }
            }

            $total = round($positive - $negative, 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $index++,
                'employee_id' => (int) $employeeId,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'employee_name' => $this->employeeName($employee),
                'bank_account' => (string) ($employee->bankacc ?? ''),
                'amounts' => $amounts,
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

    private function buildColumns(Collection $releaseRows): array
    {
        $benefitNames = [];
        if (Schema::hasTable('benefit')) {
            $benefitLabelCol = $this->firstExistingColumn('benefit', ['name', 'code', 'description', 'title']);
            if ($benefitLabelCol) {
                $benefitNames = DB::table('benefit')
                    ->pluck($benefitLabelCol, 'id')
                    ->map(fn ($x) => (string) $x)
                    ->toArray();
            }
        }

        $deductionNames = [];
        if (Schema::hasTable('deduction')) {
            $deductionLabelCol = $this->firstExistingColumn('deduction', ['name', 'code', 'description', 'title']);
            if ($deductionLabelCol) {
                $deductionNames = DB::table('deduction')
                    ->pluck($deductionLabelCol, 'id')
                    ->map(fn ($x) => (string) $x)
                    ->toArray();
            }
        }

        $columns = [];
        $seen = [];

        foreach ($releaseRows as $row) {
            $payType = (int) $row->paytype;
            $payId = (int) $row->payid;
            $key = $this->columnKey($payType, $payId);

            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            if ($payType === 1) {
                $columns[] = [
                    'key' => $key,
                    'label' => 'Salary',
                    'paytype' => $payType,
                    'payid' => $payId,
                    'sign' => 1,
                ];
                continue;
            }

            if (in_array($payType, [2, 3], true)) {
                $columns[] = [
                    'key' => $key,
                    'label' => $benefitNames[$payId] ?? ('Benefit #' . $payId),
                    'paytype' => $payType,
                    'payid' => $payId,
                    'sign' => 1,
                ];
                continue;
            }

            if (in_array($payType, [4, 5, 6, 7], true)) {
                $columns[] = [
                    'key' => $key,
                    'label' => $deductionNames[$payId] ?? (
                        $payType === 7 ? 'Withholding Tax' : ('Deduction #' . $payId)
                    ),
                    'paytype' => $payType,
                    'payid' => $payId,
                    'sign' => -1,
                ];
            }
        }

        usort($columns, function (array $a, array $b) {
            if ($a['paytype'] === $b['paytype']) {
                return $a['payid'] <=> $b['payid'];
            }

            return $a['paytype'] <=> $b['paytype'];
        });

        return $columns;
    }

    private function generateEmployee(object $employee, int $month, int $year, int $cutoff, int $onHold, string $dateFrom, string $dateTo): void
    {
        $salaryGrade = DB::table('salarygrade')->where('id', (int) $employee->salid)->first();
        if (!$salaryGrade) {
            return;
        }

        $basicSalary = $this->computeBasicSalary($employee, $salaryGrade, $dateFrom, $dateTo, $cutoff);
        $this->syncSssContribution((int) $employee->id, $month, $year, $cutoff, $basicSalary);

        $rows = [];

        $this->addRow($rows, [
            'paytype' => 1,
            'payid' => (int) $salaryGrade->id,
            'eeamt' => $basicSalary,
            'eramt' => 0,
            'lnid' => 0,
        ]);

        foreach ($this->overtimeRows((int) $employee->dtrid, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 2,
                'payid' => (int) $row->benid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->scheduledBenefits((int) $employee->id, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 2,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->adjustedBenefits((int) $employee->id, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 2,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->scheduledDeductions((int) $employee->id, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 4,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->eeamt,
                'eramt' => (float) $row->eramt,
                'lnid' => 0,
            ]);
        }

        foreach ($this->adjustedDeductions((int) $employee->id, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 4,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->loanRows((int) $employee->id, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 4,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => (int) $row->lnid,
            ]);
        }

        foreach ($this->lateRows((int) $employee->id, (int) $employee->dtrid, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 4,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->withholdingTaxRows((int) $employee->id, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 7,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($rows as $row) {
            $eeAmount = round((float) $row['eeamt'], 2);
            $erAmount = round((float) $row['eramt'], 2);

            DB::table('payrelease')->insert([
                'emid' => (int) $employee->id,
                'payid' => (int) $row['payid'],
                'lmnth' => $month,
                'lyr' => $year,
                'payprd' => $cutoff,
                'paytype' => (int) $row['paytype'],
                'eeamt' => $eeAmount,
                'eramt' => $erAmount,
                'payrel' => 0,
                'lnid' => (int) ($row['lnid'] ?? 0),
                'empro' => (int) ($employee->emstat ?? 0),
                'onhold' => $onHold,
            ]);

            if (Schema::hasTable('paycontribreak')) {
                DB::table('paycontribreak')->insert([
                    'payid' => (int) $row['payid'],
                    'paytype' => (int) $row['paytype'],
                    'amount' => $eeAmount,
                    'lmnth' => $month,
                    'lyr' => $year,
                    'emid' => (int) $employee->id,
                    'payprd' => $cutoff,
                ]);
            }
        }
    }

    private function computeBasicSalary(object $employee, object $salaryGrade, string $dateFrom, string $dateTo, int $cutoff): float
    {
        $halfSalary = (float) ($salaryGrade->sghalf ?? 0);
        $monthSalary = (float) ($salaryGrade->sgamount ?? 0);
        $dayRate = (float) ($salaryGrade->dayamt ?? 0);
        $employmentStatus = (int) ($employee->emstat ?? 0);

        if ($cutoff === 3) {
            return round($monthSalary, 2);
        }

        if ($employmentStatus !== 1) {
            return round($halfSalary, 2);
        }

        $daysWorked = 0.0;

        if (Schema::hasTable('evaltime')) {
            $employeeColumn = Schema::hasColumn('evaltime', 'emdtrid')
                ? 'emdtrid'
                : (Schema::hasColumn('evaltime', 'emid') ? 'emid' : null);

            $dateColumn = Schema::hasColumn('evaltime', 'ddate')
                ? 'ddate'
                : (Schema::hasColumn('evaltime', 'dtrdate') ? 'dtrdate' : (Schema::hasColumn('evaltime', 'datefile') ? 'datefile' : null));

            if ($employeeColumn && $dateColumn) {
                $rows = DB::table('evaltime')
                    ->where($employeeColumn, (int) $employee->dtrid)
                    ->whereBetween($dateColumn, [$dateFrom, $dateTo])
                    ->orderBy($dateColumn)
                    ->get(['nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm']);

                foreach ($rows as $row) {
                    $am = (((int) ($row->nlateam ?? 0)) >= 0 && ((int) ($row->nlateam ?? 0)) < 240)
                        && (((int) ($row->nlateoutam ?? 0)) >= 0 && ((int) ($row->nlateoutam ?? 0)) < 240);

                    $pm = (((int) ($row->nlatepm ?? 0)) >= 0 && ((int) ($row->nlatepm ?? 0)) <= 240)
                        && (((int) ($row->nlateoutpm ?? 0)) >= 0 && ((int) ($row->nlateoutpm ?? 0)) <= 240);

                    if ($am) {
                        $daysWorked += 0.5;
                    }
                    if ($pm) {
                        $daysWorked += 0.5;
                    }
                }
            }
        }

        return round($daysWorked * $dayRate, 2);
    }

    private function overtimeRows(int $dtrId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emotadd')) {
            return collect();
        }

        return DB::table('emotadd')
            ->selectRaw('benid, SUM(COALESCE(payeeamt,0)) as amount')
            ->where('emdtrid', $dtrId)
            ->where('paymon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('payyr', (string) $year)
            ->where('paytype', $cutoff)
            ->groupBy('benid')
            ->get();
    }

    private function scheduledBenefits(int $employeeId, int $cutoff): Collection
    {
        if (!Schema::hasTable('benesched') || !Schema::hasTable('benefit') || !Schema::hasTable('embenefit')) {
            return collect();
        }

        $embenefitAmtCol = $this->firstExistingColumn('embenefit', ['amt', 'amount', 'eeamt']);
        if (!$embenefitAmtCol) {
            return collect();
        }

        return DB::table('benesched as bs')
            ->join('benefit as b', 'b.id', '=', 'bs.beneid')
            ->join('embenefit as eb', function ($join) use ($employeeId) {
                $join->on('eb.benefitid', '=', 'b.id')
                    ->where('eb.emid', '=', $employeeId);
            })
            ->where('bs.schedtype', $cutoff)
            ->selectRaw("b.id as payid, ROUND(COALESCE(eb.{$embenefitAmtCol},0) * (COALESCE(bs.benshare,0) / 100), 2) as amount")
            ->get()
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
    }

    private function adjustedBenefits(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('embenefitadjust') || !Schema::hasTable('benefit')) {
            return collect();
        }

        $amountCol = $this->firstExistingColumn('embenefitadjust', ['amt', 'amount', 'eeamt']);
        if (!$amountCol) {
            return collect();
        }

        return DB::table('embenefitadjust as eba')
            ->join('benefit as b', 'b.id', '=', 'eba.benefitid')
            ->where('eba.emid', $employeeId)
            ->where('eba.period', $cutoff)
            ->where('eba.mnth', $month)
            ->where('eba.yr', $year)
            ->selectRaw("b.id as payid, COALESCE(eba.{$amountCol},0) as amount")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function scheduledDeductions(int $employeeId, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deducsched') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $eeColumn = $this->firstExistingColumn('emdeduc', ['amt', 'eeamt', 'amount']);
        $erColumn = $this->firstExistingColumn('emdeduc', ['ermt', 'eramt', 'er_amount']);
        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'paytype']);

        if (!$eeColumn || !$periodColumn) {
            return collect();
        }

        $query = DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->join('deducsched as ds', function ($join) use ($cutoff) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $cutoff);
            })
            ->where('ed.emid', $employeeId)
            ->where("ed.{$periodColumn}", $cutoff);

        if (Schema::hasColumn('deduction', 'obliga')) {
            $query->where('d.obliga', '1');
        }

        $erSelect = $erColumn
            ? "COALESCE(ed.{$erColumn},0) as eramt"
            : "0 as eramt";

        return $query
            ->selectRaw("d.id as payid, COALESCE(ed.{$eeColumn},0) as eeamt, {$erSelect}")
            ->get()
            ->filter(fn ($row) => (float) $row->eeamt != 0.0 || (float) $row->eramt != 0.0)
            ->values();
    }

    private function adjustedDeductions(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeducadjust') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $amountCol = $this->firstExistingColumn('emdeducadjust', ['amt', 'amount', 'eeamt']);
        if (!$amountCol) {
            return collect();
        }

        return DB::table('emdeducadjust as eda')
            ->join('deduction as d', 'd.id', '=', 'eda.deducid')
            ->where('eda.emid', $employeeId)
            ->where('eda.period', $cutoff)
            ->where('eda.mnth', $month)
            ->where('eda.yr', $year)
            ->selectRaw("d.id as payid, COALESCE(eda.{$amountCol},0) as amount")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function loanRows(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('employeeloan') || !Schema::hasTable('loan')) {
            return collect();
        }

        $amountCol = $this->firstExistingColumn('employeeloan', ['amt', 'amount', 'eeamt']);
        if (!$amountCol) {
            return collect();
        }

        return DB::table('employeeloan as el')
            ->join('loan as l', 'l.id', '=', 'el.loanid')
            ->where('el.emid', $employeeId)
            ->where('el.mnth', $month)
            ->where('el.yr', $year)
            ->where('el.period', $cutoff)
            ->selectRaw("l.deducid as payid, COALESCE(el.{$amountCol},0) as amount, COALESCE(el.id,0) as lnid")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function lateRows(int $employeeId, int $dtrId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emlatededuc')) {
            return collect();
        }

        $amountCol = $this->firstExistingColumn('emlatededuc', ['payeeamt', 'amt', 'amount']);
        if (!$amountCol) {
            return collect();
        }

        return DB::table('emlatededuc')
            ->where('emid', $employeeId)
            ->where('emdtrid', $dtrId)
            ->where('paymon', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('payyr', (string) $year)
            ->where('paytype', $cutoff)
            ->selectRaw("COALESCE(deducid,0) as payid, COALESCE({$amountCol},0) as amount")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function withholdingTaxRows(int $employeeId, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $eeColumn = $this->firstExistingColumn('emdeduc', ['amt', 'eeamt', 'amount']);
        $periodColumn = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'paytype']);

        if (!$eeColumn || !$periodColumn) {
            return collect();
        }

        $query = DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->where('ed.emid', $employeeId)
            ->where("ed.{$periodColumn}", $cutoff);

        if (Schema::hasColumn('deduction', 'obliga')) {
            $query->where('d.obliga', '2');
        }

        return $query
            ->selectRaw("d.id as payid, COALESCE(ed.{$eeColumn},0) as amount")
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function syncSssContribution(int $employeeId, int $month, int $year, int $cutoff, float $basicSalary): void
    {
        if (!Schema::hasTable('deduction') || !Schema::hasTable('ssscontribution') || !Schema::hasTable('emdeduc')) {
            return;
        }

        $sssId = DB::table('deduction')->where('code', 'SSS Premium')->value('id');
        if (!$sssId) {
            return;
        }

        $fromCol = $this->firstExistingColumn('ssscontribution', ['sumcompfrom', 'compfrom']);
        $toCol = $this->firstExistingColumn('ssscontribution', ['sumcompto', 'compto']);
        $eeCol = $this->firstExistingColumn('ssscontribution', ['eeamt', 'amount']);
        $erCol = $this->firstExistingColumn('ssscontribution', ['eramt', 'ermt']);

        if (!$fromCol || !$toCol) {
            return;
        }

        $contribution = DB::table('ssscontribution')
            ->where($fromCol, '<=', $basicSalary)
            ->where($toCol, '>=', $basicSalary)
            ->first();

        if (!$contribution) {
            return;
        }

        $employeeShare = (float) ($eeCol ? ($contribution->$eeCol ?? 0) : 0);
        $employerShare = (float) ($erCol ? ($contribution->$erCol ?? 0) : 0);

        $deducAmtCol = $this->firstExistingColumn('emdeduc', ['amt', 'eeamt', 'amount']);
        $deducErCol = $this->firstExistingColumn('emdeduc', ['ermt', 'eramt']);
        $deducPeriodCol = $this->firstExistingColumn('emdeduc', ['dperiod', 'period', 'paytype']);

        if (!$deducAmtCol) {
            return;
        }

        $existing = DB::table('emdeduc')
            ->where('emid', $employeeId)
            ->where('deducid', $sssId)
            ->first();

        $payload = [
            $deducAmtCol => $employeeShare,
        ];

        if ($deducErCol) {
            $payload[$deducErCol] = $employerShare;
        }

        if ($deducPeriodCol) {
            $payload[$deducPeriodCol] = $cutoff;
        }

        if ($existing) {
            DB::table('emdeduc')
                ->where('id', $existing->id)
                ->update($payload);
        } else {
            DB::table('emdeduc')->insert(array_merge([
                'emid' => $employeeId,
                'deducid' => $sssId,
            ], $payload));
        }
    }

    public function resolveRange(int $month, int $year, int $cutoff, ?string $baseDateFrom = null, ?string $baseDateTo = null): array
    {
        if ($baseDateFrom && $baseDateTo) {
            return [$baseDateFrom, $baseDateTo];
        }

        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        return match ($cutoff) {
            1 => [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-15', $year, $month),
            ],
            2 => [
                sprintf('%04d-%02d-16', $year, $month),
                sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
            ],
            default => [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth),
            ],
        };
    }

    private function addRow(array &$rows, array $row): void
    {
        if (round((float) $row['eeamt'], 2) == 0.0 && round((float) $row['eramt'], 2) == 0.0) {
            return;
        }

        $rows[] = $row;
    }

    private function employeeName(object $employee): string
    {
        $middle = trim((string) ($employee->mname ?? ''));
        $middleInitial = $middle !== '' ? ' ' . strtoupper(substr($middle, 0, 1)) . '.' : '';

        return trim((string) ($employee->lname ?? '') . ', ' . (string) ($employee->fname ?? '') . $middleInitial);
    }

    private function columnKey(int $payType, int $payId): string
    {
        return $payType . '_' . $payId;
    }

    private function firstExistingColumn(string $table, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (Schema::hasColumn($table, $column)) {
                return $column;
            }
        }

        return null;
    }
}