<?php

namespace App\Services\Payroll;

use App\Models\BenefitScheduleModel;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\EmployeeBenefitModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OtherBenefitsGenerationService
{
    public function employeeQuery(?int $branchId, ?int $departmentId, int $onHold): Builder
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
                'e.emrem',
                'es.ohs',
            ])
            ->where('e.emrem', 1)
            ->where('es.ohs', $onHold)
            ->when($branchId, fn (Builder $q) => $q->where('e.branch', $branchId))
            ->when($departmentId, fn (Builder $q) => $q->where('e.dept', $departmentId))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname');
    }

    public function generate(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) $filters['on_hold'];
        $runType = (int) $filters['run_type'];
        $scheduleType = (int) $filters['schedule_type'];

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold)->get();

        if ($employees->isEmpty()) {
            return [
                'employee_count' => 0,
                'row_count' => 0,
            ];
        }

        $rowCount = 0;

        DB::transaction(function () use ($employees, $month, $year, $runType, $scheduleType, $onHold, &$rowCount): void {
            $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->values();

            DB::table('payrelease')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $runType)
                ->delete();

            foreach ($employees as $employee) {
                $rowCount += $this->generateEmployee((int) $employee->id, $month, $year, $runType, $scheduleType, $onHold);
            }
        });

        return [
            'employee_count' => $employees->count(),
            'row_count' => $rowCount,
        ];
    }

    public function dataset(array $filters): array
    {
        $month = (int) $filters['month'];
        $year = (int) $filters['year'];
        $branchId = $filters['branch_id'];
        $departmentId = $filters['department_id'];
        $onHold = (int) $filters['on_hold'];
        $runType = (int) $filters['run_type'];

        $employees = $this->employeeQuery($branchId, $departmentId, $onHold)->get();
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->values();

        $releaseTotals = collect();
        if ($employeeIds->isNotEmpty()) {
            $releaseTotals = DB::table('payrelease')
                ->selectRaw('emid, COALESCE(SUM(eeamt),0) as total')
                ->whereIn('emid', $employeeIds)
                ->where('lmnth', $month)
                ->where('lyr', $year)
                ->where('payprd', $runType)
                ->groupBy('emid')
                ->get()
                ->keyBy('emid');
        }

        $rows = [];
        $grandTotal = 0.0;

        foreach ($employees as $index => $employee) {
            $total = round((float) ($releaseTotals[$employee->id]->total ?? 0), 2);
            $grandTotal += $total;

            $rows[] = [
                'no' => $index + 1,
                'employee_id' => (int) $employee->id,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'employee_name' => $this->employeeName($employee),
                'bank_account' => (string) ($employee->bankacc ?? ''),
                'on_hold' => (int) ($employee->ohs ?? 0),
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

    public function typeMeta(string $type): array
    {
        $type = strtolower(trim($type));

        return match ($type) {
            '13th', '13th_month', '13th-month', '13' => [
                'label' => '13th Month Pay',
                'run_type' => 6,
                'schedule_type' => 2,
            ],
            '14th', '14th_month', '14th-month', '14' => [
                'label' => '14th Month Pay',
                'run_type' => 7,
                'schedule_type' => 3,
            ],
            default => [
                'label' => 'Bonus',
                'run_type' => 5,
                'schedule_type' => 1,
            ],
        };
    }

    private function generateEmployee(int $employeeId, int $month, int $year, int $runType, int $scheduleType, int $onHold): int
    {
        $rowCount = 0;

        $scheduledBenefitIds = BenefitScheduleModel::query()
            ->where('schedtype', $scheduleType)
            ->pluck('beneid')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($scheduledBenefitIds->isNotEmpty()) {
            $benefits = EmployeeBenefitModel::query()
                ->where('emid', $employeeId)
                ->whereIn('benefitid', $scheduledBenefitIds)
                ->get(['benefitid', 'amt']);

            foreach ($benefits as $benefit) {
                $amount = round((float) $benefit->amt, 2);
                $this->insertPayReleaseRow($employeeId, $month, $year, $runType, 2, (int) $benefit->benefitid, $amount, 0.0, 0, $onHold);
                $rowCount++;
            }
        }

        $adjustments = EmployeeBenefitAdjustModel::query()
            ->where('emid', $employeeId)
            ->where('mnth', $month)
            ->where('yr', $year)
            ->where('period', $scheduleType)
            ->get(['benefitid', 'amt']);

        foreach ($adjustments as $adjustment) {
            $amount = round((float) $adjustment->amt, 2);
            $this->insertPayReleaseRow($employeeId, $month, $year, $runType, 2, (int) $adjustment->benefitid, $amount, 0.0, 0, $onHold);
            $rowCount++;
        }

        if ($rowCount === 0) {
            $this->insertPayReleaseRow($employeeId, $month, $year, $runType, 2, 7, 0.0, 0.0, 0, $onHold);
            $rowCount = 1;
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
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }
}
