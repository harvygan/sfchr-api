<?php

namespace App\Services\Payroll;

use App\Models\EmployeeModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PayrollSalaryGenerationService
{
    public function employeeQuery(?int $branchId, ?int $departmentId)
    {
        return EmployeeModel::query()
            ->from('employee as e')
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
            ->where('es.ohs', 0)
            ->when($branchId, fn ($q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn ($q) => $q->where('e.dept', $departmentId))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');
    }

    public function generate(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];

        [$dateFrom, $dateTo] = $this->resolveRange($month, $year, $cutoff);

        $employees = $this->employeeQuery($branchId, $departmentId)->get();

        if ($employees->isEmpty()) {
            return [
                'employee_count' => 0,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ];
        }

        DB::transaction(function () use ($employees, $month, $year, $cutoff, $dateFrom, $dateTo) {
            $employeeIds = $employees->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

            DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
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
                $this->generateEmployee($employee, $month, $year, $cutoff, $dateFrom, $dateTo);
            }
        });

        return [
            'employee_count' => $employees->count(),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];
    }

    public function dataset(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $cutoff = (int) $filters['cutoff'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];

        $employees = $this->employeeQuery($branchId, $departmentId)->get();
        $employeeIds = $employees->pluck('id')->filter()->map(fn ($id) => (int) $id)->values();

        $payAgg = [];
        if ($employeeIds->isNotEmpty()) {
            $payAgg = DB::table('payrelease')
                ->selectRaw(
                    'emid,
                    COALESCE(SUM(CASE WHEN paytype = 1 THEN eeamt ELSE 0 END),0) as basic_salary,
                    COALESCE(SUM(CASE WHEN paytype = 2 THEN eeamt ELSE 0 END),0) as benefit_plus_ot,
                    COALESCE(SUM(CASE WHEN paytype = 4 THEN eeamt ELSE 0 END),0) as obligatory_deduction,
                    COALESCE(SUM(CASE WHEN paytype = 7 THEN eeamt ELSE 0 END),0) as withholding_tax'
                )
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $cutoff)
                ->groupBy('emid')
                ->get()
                ->keyBy('emid');
        }

        $rows = [];
        $grandTotal = 0.0;

        foreach ($employees as $index => $employee) {
            $agg = $payAgg[$employee->id] ?? null;
            $basic = (float) ($agg->basic_salary ?? 0);
            $plus = (float) ($agg->benefit_plus_ot ?? 0);
            $obligatory = (float) ($agg->obligatory_deduction ?? 0);
            $tax = (float) ($agg->withholding_tax ?? 0);
            $total = round(($basic + $plus) - ($obligatory + $tax), 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $index + 1,
                'employee_id' => (int) $employee->id,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'employee_name' => $this->employeeName($employee),
                'bank_account' => (string) ($employee->bankacc ?? ''),
                'basic_salary' => $basic,
                'benefit_plus_ot' => $plus,
                'obligatory_deduction' => $obligatory,
                'withholding_tax' => $tax,
                'total' => $total,
                'total_text' => number_format($total, 2),
            ];
        }

        return [
            'rows' => $rows,
            'grand_total' => round($grandTotal, 2),
            'grand_total_text' => number_format($grandTotal, 2),
        ];
    }

    private function generateEmployee(object $employee, int $month, int $year, int $cutoff, string $dateFrom, string $dateTo): void
    {
        $salaryGrade = DB::table('salarygrade')->where('id', (int) $employee->salid)->first();
        if (!$salaryGrade) {
            return;
        }

        $basicSalary = $this->computeBasicSalary($employee, $salaryGrade, $dateFrom, $dateTo, $cutoff);

        $this->syncSssContribution((int) $employee->id, (int) $employee->dtrid, $month, $year, $cutoff, $basicSalary);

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
                'paytype' => (int) $row->paytype,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->adjustedBenefits((int) $employee->id, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => (int) $row->paytype,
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
                'paytype' => (int) $row->paytype,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => 0,
            ]);
        }

        foreach ($this->loanRows((int) $employee->id, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => 5,
                'payid' => (int) $row->payid,
                'eeamt' => (float) $row->amount,
                'eramt' => 0,
                'lnid' => (int) $row->lnid,
            ]);
        }

        foreach ($this->lateRows((int) $employee->id, (int) $employee->dtrid, $month, $year, $cutoff) as $row) {
            $this->addRow($rows, [
                'paytype' => (int) $row->paytype,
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
                'onhold' => 0,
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
        $dayRate = (float) ($salaryGrade->dayamt ?? 0);
        $employmentStatus = (int) ($employee->emstat ?? 0);

        if ($employmentStatus !== 1) {
            return round($halfSalary, 2);
        }

        $daysWorked = 0.0;

        if (Schema::hasTable('evaltime')) {
            $rows = DB::table('evaltime')
                ->where('emdtrid', (int) $employee->dtrid)
                ->whereBetween('ddate', [$dateFrom, $dateTo])
                ->orderBy('ddate')
                ->get(['nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm']);

            foreach ($rows as $row) {
                $am = (((int) $row->nlateam) >= 0 && ((int) $row->nlateam) < 240)
                    && (((int) $row->nlateoutam) >= 0 && ((int) $row->nlateoutam) < 240);

                $pm = (((int) $row->nlatepm) >= 0 && ((int) $row->nlatepm) <= 240)
                    && (((int) $row->nlateoutpm) >= 0 && ((int) $row->nlateoutpm) <= 240);

                if ($am) {
                    $daysWorked += 0.5;
                }
                if ($pm) {
                    $daysWorked += 0.5;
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

        return DB::table('benesched as bs')
            ->join('benefit as b', 'b.id', '=', 'bs.beneid')
            ->join('embenefit as eb', function ($join) use ($employeeId) {
                $join->on('eb.benefitid', '=', 'b.id')
                    ->where('eb.emid', '=', $employeeId);
            })
            ->where('bs.schedtype', $cutoff)
            ->selectRaw('b.id as payid, CASE WHEN COALESCE(b.tax,0)=1 THEN 2 ELSE 3 END as paytype, ROUND(COALESCE(eb.amt,0) * (COALESCE(bs.benshare,0) / 100), 2) as amount')
            ->get()
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
    }

    private function adjustedBenefits(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('embenefitadjust') || !Schema::hasTable('benefit')) {
            return collect();
        }

        return DB::table('embenefitadjust as eba')
            ->join('benefit as b', 'b.id', '=', 'eba.benefitid')
            ->where('eba.emid', $employeeId)
            ->where('eba.period', $cutoff)
            ->where('eba.mnth', $month)
            ->where('eba.yr', $year)
            ->selectRaw('b.id as payid, CASE WHEN COALESCE(b.tax,0)=1 THEN 2 ELSE 3 END as paytype, COALESCE(eba.amt,0) as amount')
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function scheduledDeductions(int $employeeId, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deducsched') || !Schema::hasTable('deduction')) {
            return collect();
        }

        $query = DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->join('deducsched as ds', function ($join) use ($cutoff) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $cutoff);
            })
            ->where('d.obliga', '1')
            ->where('ed.emid', $employeeId)
            ->where('ed.dperiod', $cutoff)
            ->selectRaw('d.id as payid, ROUND(COALESCE(ed.eeamt,0) + COALESCE(ed.dextra,0), 2) as eeamt, ROUND(COALESCE(ed.eramt,0), 2) as eramt');

        if (Schema::hasTable('taxtableno')) {
            $query->leftJoin('taxtableno as tt', 'tt.deduction', '=', 'd.id')
                ->whereNull('tt.deduction');
        }

        return $query->get()->filter(fn ($row) => (float) $row->eeamt > 0 || (float) $row->eramt > 0)->values();
    }

    private function adjustedDeductions(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeducadjust') || !Schema::hasTable('deduction')) {
            return collect();
        }

        return DB::table('emdeducadjust as eda')
            ->join('deduction as d', 'd.id', '=', 'eda.deducid')
            ->where('eda.emid', $employeeId)
            ->where('eda.period', $cutoff)
            ->where('eda.mnth', $month)
            ->where('eda.yr', $year)
            ->selectRaw('d.id as payid, CASE WHEN COALESCE(d.taxable,0)=1 THEN 4 ELSE 6 END as paytype, COALESCE(eda.amt,0) as amount')
            ->get()
            ->filter(fn ($row) => (float) $row->amount != 0.0)
            ->values();
    }

    private function loanRows(int $employeeId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emloansched') || !Schema::hasTable('emloan')) {
            return collect();
        }

        return DB::table('emloansched as els')
            ->join('emloan as l', 'l.id', '=', 'els.emloan')
            ->where('l.employee', $employeeId)
            ->where('els.lmnth', $month)
            ->where('els.lyr', $year)
            ->where('els.lperiod', $cutoff)
            ->selectRaw('l.deduction as payid, l.id as lnid, COALESCE(els.amortization,0) as amount')
            ->get()
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
    }

    private function lateRows(int $employeeId, int $dtrId, int $month, int $year, int $cutoff): Collection
    {
        if (!Schema::hasTable('emlatededuc') || !Schema::hasTable('deduction')) {
            return collect();
        }

        return DB::table('emlatededuc as eld')
            ->join('deduction as d', 'd.id', '=', 'eld.deducid')
            ->where('eld.emid', $employeeId)
            ->where('eld.emdtrid', $dtrId)
            ->where('eld.paymonpost', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
            ->where('eld.payyrpost', (string) $year)
            ->where('eld.paytypepost', $cutoff)
            ->groupBy('d.id', 'd.taxable')
            ->selectRaw('d.id as payid, CASE WHEN COALESCE(d.taxable,0)=1 THEN 4 ELSE 6 END as paytype, ROUND(SUM(COALESCE(eld.payeeamt,0)), 2) as amount')
            ->get()
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
    }

    private function withholdingTaxRows(int $employeeId, int $cutoff): Collection
    {
        if (!Schema::hasTable('emdeduc') || !Schema::hasTable('deducsched') || !Schema::hasTable('deduction')) {
            return collect();
        }

        return DB::table('emdeduc as ed')
            ->join('deduction as d', 'd.id', '=', 'ed.deducid')
            ->join('deducsched as ds', function ($join) use ($cutoff) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $cutoff);
            })
            ->where('d.deductype', '4')
            ->where('ed.emid', $employeeId)
            ->where('ed.dperiod', $cutoff)
            ->selectRaw('d.id as payid, COALESCE(ed.eeamt,0) as amount')
            ->get()
            ->filter(fn ($row) => (float) $row->amount > 0)
            ->values();
    }

    private function syncSssContribution(int $employeeId, int $dtrId, int $month, int $year, int $cutoff, float $basicSalary): void
    {
        if (
            !Schema::hasTable('deduction') ||
            !Schema::hasTable('deducmember') ||
            !Schema::hasTable('deductablecontri') ||
            !Schema::hasTable('emdeduc')
        ) {
            return;
        }

        $sssDeduction = DB::table('deduction')
            ->where('obliga', '1')
            ->where('deductype', '3')
            ->where('contritype', '1')
            ->where('groupto', '3')
            ->first();

        if (!$sssDeduction) {
            return;
        }

        $isMember = DB::table('deducmember')
            ->where('deducid', (int) $sssDeduction->id)
            ->where('employee', $employeeId)
            ->exists();

        if (!$isMember) {
            return;
        }

        $prevSecondNet = 0.0;
        if (Schema::hasTable('payreleasenet')) {
            $prevSecondNet = (float) (DB::table('payreleasenet')
                ->where('emid', $employeeId)
                ->where('lmnthapp', $month)
                ->where('lyrapp', $year)
                ->where('payprd', 2)
                ->value('netsal') ?? 0);
        }

        $benefitSss = 0.0;
        if (Schema::hasTable('embenefit') && Schema::hasTable('benefit') && Schema::hasTable('benesched')) {
            $benefitSss = (float) (DB::table('benesched as bs')
                ->join('benefit as b', 'b.id', '=', 'bs.beneid')
                ->join('embenefit as eb', function ($join) use ($employeeId) {
                    $join->on('eb.benefitid', '=', 'b.id')
                        ->where('eb.emid', '=', $employeeId);
                })
                ->where('bs.schedtype', $cutoff)
                ->where('b.ssscon', 1)
                ->selectRaw('SUM(COALESCE(eb.amt,0) * (COALESCE(bs.benshare,0) / 100)) as total')
                ->value('total') ?? 0);
        }

        $benefitAdjustSss = 0.0;
        if (Schema::hasTable('embenefitadjust') && Schema::hasTable('benefit')) {
            $benefitAdjustSss = (float) (DB::table('embenefitadjust as eba')
                ->join('benefit as b', 'b.id', '=', 'eba.benefitid')
                ->where('eba.emid', $employeeId)
                ->where('eba.period', $cutoff)
                ->where('eba.mnth', $month)
                ->where('eba.yr', $year)
                ->where('b.ssscon', 1)
                ->sum('eba.amt'));
        }

        $deductionSss = 0.0;
        if (Schema::hasTable('emdeduc') && Schema::hasTable('deduction') && Schema::hasTable('deducsched')) {
            $deductionSss = (float) (DB::table('emdeduc as ed')
                ->join('deduction as d', 'd.id', '=', 'ed.deducid')
                ->join('deducsched as ds', function ($join) use ($cutoff) {
                    $join->on('ds.deducid', '=', 'd.id')
                        ->where('ds.schedtype', '=', $cutoff);
                })
                ->where('ed.emid', $employeeId)
                ->where('ed.dperiod', $cutoff)
                ->where('d.ssscon', 1)
                ->where('d.id', '<>', (int) $sssDeduction->id)
                ->selectRaw('SUM(COALESCE(ed.eeamt,0) + COALESCE(ed.dextra,0)) as total')
                ->value('total') ?? 0);
        }

        $deductionAdjustSss = 0.0;
        if (Schema::hasTable('emdeducadjust') && Schema::hasTable('deduction')) {
            $deductionAdjustSss = (float) (DB::table('emdeducadjust as eda')
                ->join('deduction as d', 'd.id', '=', 'eda.deducid')
                ->where('eda.emid', $employeeId)
                ->where('eda.period', $cutoff)
                ->where('eda.mnth', $month)
                ->where('eda.yr', $year)
                ->where('d.ssscon', 1)
                ->sum('eda.amt'));
        }

        $lateSss = 0.0;
        if (Schema::hasTable('emlatededuc') && Schema::hasTable('deduction')) {
            $lateSss = (float) (DB::table('emlatededuc as eld')
                ->join('deduction as d', 'd.id', '=', 'eld.deducid')
                ->where('eld.emid', $employeeId)
                ->where('eld.emdtrid', $dtrId)
                ->where('eld.paymonpost', str_pad((string) $month, 2, '0', STR_PAD_LEFT))
                ->where('eld.payyrpost', (string) $year)
                ->where('eld.paytypepost', $cutoff)
                ->where('d.ssscon', 1)
                ->sum('eld.payeeamt'));
        }

        $sssSalaryBase = round(($basicSalary + $benefitSss + $benefitAdjustSss + $prevSecondNet) - ($deductionSss + $deductionAdjustSss + $lateSss), 2);
        if ($sssSalaryBase < 0) {
            $sssSalaryBase = 0.0;
        }

        $contribution = DB::table('deductablecontri')
            ->where('deduction', (int) $sssDeduction->id)
            ->where('sgrage1', '<=', $sssSalaryBase)
            ->orderByDesc('sgrage1')
            ->first();

        if (!$contribution) {
            return;
        }

        $existing = DB::table('emdeduc')
            ->where('deducid', (int) $sssDeduction->id)
            ->where('emid', $employeeId)
            ->where('dperiod', $cutoff)
            ->first();

        $payload = [
            'eeamt' => round((float) ($contribution->see ?? 0), 2),
            'eramt' => round((float) ($contribution->ser ?? 0), 2),
        ];

        if ($existing) {
            DB::table('emdeduc')
                ->where('deducid', (int) $sssDeduction->id)
                ->where('emid', $employeeId)
                ->where('dperiod', $cutoff)
                ->update($payload);
        } else {
            DB::table('emdeduc')->insert([
                'deducid' => (int) $sssDeduction->id,
                'emid' => $employeeId,
                'dperiod' => $cutoff,
                'eeamt' => $payload['eeamt'],
                'eramt' => $payload['eramt'],
                'dextra' => 0,
            ]);
        }
    }

    private function addRow(array &$rows, array $row): void
    {
        $key = implode(':', [
            (int) $row['paytype'],
            (int) $row['payid'],
            (int) ($row['lnid'] ?? 0),
        ]);

        if (!isset($rows[$key])) {
            $rows[$key] = [
                'paytype' => (int) $row['paytype'],
                'payid' => (int) $row['payid'],
                'eeamt' => 0.0,
                'eramt' => 0.0,
                'lnid' => (int) ($row['lnid'] ?? 0),
            ];
        }

        $rows[$key]['eeamt'] = round((float) $rows[$key]['eeamt'] + (float) ($row['eeamt'] ?? 0), 2);
        $rows[$key]['eramt'] = round((float) $rows[$key]['eramt'] + (float) ($row['eramt'] ?? 0), 2);
    }

    public function resolveRange(int $month, int $year, int $cutoff): array
    {
        $lastDay = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        if ($cutoff === 1) {
            return [
                sprintf('%04d-%02d-01', $year, $month),
                sprintf('%04d-%02d-15', $year, $month),
            ];
        }

        return [
            sprintf('%04d-%02d-16', $year, $month),
            sprintf('%04d-%02d-%02d', $year, $month, $lastDay),
        ];
    }

    public function employeeName(object $employee): string
    {
        $middle = trim((string) ($employee->mname ?? ''));
        $middleInitial = $middle !== '' ? ' ' . mb_substr($middle, 0, 1) . '.' : '';

        return trim((string) ($employee->lname ?? '') . ', ' . (string) ($employee->fname ?? '') . $middleInitial);
    }
}
