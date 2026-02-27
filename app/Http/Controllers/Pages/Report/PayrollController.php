<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\BenefitModel;
use App\Models\DeductionModel;

class PayrollController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        // Columns are driven by master tables
        $benefits = BenefitModel::orderBy('id')->get(['id', 'name']);
        $deductions = DeductionModel::orderBy('id')->get(['id', 'name']);

        $benefitCols = $benefits->map(fn($b) => ['id' => (int)$b->id, 'name' => $b->name])->values()->toArray();
        $deductionCols = $deductions->map(fn($d) => ['id' => (int)$d->id, 'name' => $d->name])->values()->toArray();

        return view('pages.report.payroll', compact('branches', 'departments', 'benefitCols', 'deductionCols'));
    }

    public function list(Request $request)
    {
        $branchId = $request->branch_id;
        $deptId   = $request->department_id;
        $month    = $request->month ?? date('m');
        $year     = $request->year ?? date('Y');

        // Master columns (match index)
        $benefits = BenefitModel::orderBy('id')->get(['id', 'name']);
        $deductions = DeductionModel::orderBy('id')->get(['id', 'name']);
        $benefitIds = $benefits->pluck('id')->map(fn($v) => (int)$v)->toArray();
        $deductionIds = $deductions->pluck('id')->map(fn($v) => (int)$v)->toArray();

        // Detect key columns per-table (IMPORTANT)
        $benKey1 = $this->firstExistingColumn('embenefit', ['beneid', 'benefit_id', 'benefit', 'benid']);
        $benKey2 = $this->firstExistingColumn('embenefitadjust', ['beneid', 'benefit_id', 'benefit', 'benid']);

        $dedKey1 = $this->firstExistingColumn('emdeduc', ['dedid', 'deduction_id', 'deduction', 'deductid']);
        $dedKey2 = $this->firstExistingColumn('emdeducadjust', ['dedid', 'deduction_id', 'deduction', 'deductid']);

        // salary column guess (if not found, salary will be 0)
        $salaryCol = $this->firstExistingColumn('employee', ['salary', 'basicpay', 'rate', 'monthly', 'sgamt', 'amount']);

        // ---- Employees base list
        $empQ = DB::table('employee as e')->where('e.emrem', 1);
        if ($branchId) $empQ->where('e.branch', $branchId);
        if ($deptId)   $empQ->where('e.dept', $deptId);

        $employees = $empQ->select(
                'e.id',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname',
                $salaryCol ? "e.$salaryCol as salary" : DB::raw('0 as salary')
            )
            ->orderBy('e.lname')
            ->get();

        $empIds = $employees->pluck('id')->map(fn($v) => (int)$v)->toArray();

        if (empty($empIds)) {
            return response()->json([
                'status' => true,
                'code'   => 200,
                'data'   => [
                    'rows' => [],
                    'expenses' => []
                ]
            ]);
        }

        // ---- BENEFITS map: [emid][benefit_id] = sum
        $benefitMap = [];

        if ($benKey1) {
            $b1 = DB::table('embenefit')
                ->whereIn('emid', $empIds)
                ->select('emid', DB::raw("$benKey1 as bid"), DB::raw('SUM(COALESCE(amt,0)) as total'))
                ->groupBy('emid', $benKey1)
                ->get();

            foreach ($b1 as $r) {
                $benefitMap[(int)$r->emid][(int)$r->bid] = (float)$r->total;
            }
        }

        // adjustments per month/year (only if table exists + key exists)
        if (Schema::hasTable('embenefitadjust') && $benKey2) {
            $b2 = DB::table('embenefitadjust')
                ->whereIn('emid', $empIds)
                ->when(Schema::hasColumn('embenefitadjust', 'mnth'), fn($q) => $q->where('mnth', $month))
                ->when(Schema::hasColumn('embenefitadjust', 'yr'), fn($q) => $q->where('yr', $year))
                ->select('emid', DB::raw("$benKey2 as bid"), DB::raw('SUM(COALESCE(amt,0)) as total'))
                ->groupBy('emid', $benKey2)
                ->get();

            foreach ($b2 as $r) {
                $benefitMap[(int)$r->emid][(int)$r->bid] =
                    ($benefitMap[(int)$r->emid][(int)$r->bid] ?? 0) + (float)$r->total;
            }
        }

        // ---- DEDUCTIONS map: [emid][deduction_id] = sum
        $deductionMap = [];

        if ($dedKey1) {
            // emdeduc might use eeamt + dextra OR amt
            $hasEe  = Schema::hasColumn('emdeduc', 'eeamt');
            $hasDx  = Schema::hasColumn('emdeduc', 'dextra');
            $hasAmt = Schema::hasColumn('emdeduc', 'amt');

            $sumExpr = $hasEe
                ? ('SUM(COALESCE(eeamt,0)' . ($hasDx ? '+COALESCE(dextra,0)' : '') . ')')
                : ($hasAmt ? 'SUM(COALESCE(amt,0))' : 'SUM(0)');

            $d1 = DB::table('emdeduc')
                ->whereIn('emid', $empIds)
                ->select('emid', DB::raw("$dedKey1 as did"), DB::raw("$sumExpr as total"))
                ->groupBy('emid', $dedKey1)
                ->get();

            foreach ($d1 as $r) {
                $deductionMap[(int)$r->emid][(int)$r->did] = (float)$r->total;
            }
        }

        // adjustments per month/year
        if (Schema::hasTable('emdeducadjust') && $dedKey2) {
            $d2 = DB::table('emdeducadjust')
                ->whereIn('emid', $empIds)
                ->when(Schema::hasColumn('emdeducadjust', 'mnth'), fn($q) => $q->where('mnth', $month))
                ->when(Schema::hasColumn('emdeducadjust', 'yr'), fn($q) => $q->where('yr', $year))
                ->select('emid', DB::raw("$dedKey2 as did"), DB::raw('SUM(COALESCE(amt,0)) as total'))
                ->groupBy('emid', $dedKey2)
                ->get();

            foreach ($d2 as $r) {
                $deductionMap[(int)$r->emid][(int)$r->did] =
                    ($deductionMap[(int)$r->emid][(int)$r->did] ?? 0) + (float)$r->total;
            }
        }

        // ---- Extra deduction sources (late, loan) included in totals only
        $lateMap = [];
        if (Schema::hasTable('emlatededuc')) {
            $late = DB::table('emlatededuc')
                ->whereIn('emid', $empIds)
                ->select('emid', DB::raw('SUM(COALESCE(payeeamt,0)) as total'))
                ->groupBy('emid')
                ->get();
            foreach ($late as $r) $lateMap[(int)$r->emid] = (float)$r->total;
        }

        $loanMap = [];
        if (Schema::hasTable('emloan')) {
            $loan = DB::table('emloan')
                ->whereIn('employee', $empIds)
                ->select('employee as emid', DB::raw('SUM(COALESCE(amortization,0)) as total'))
                ->groupBy('employee')
                ->get();
            foreach ($loan as $r) $loanMap[(int)$r->emid] = (float)$r->total;
        }

        // ---- Build rows
        $rows = [];
        $expenseSalary = 0;
        $expenseBenefits = 0;

        foreach ($employees as $e) {
            $id = (int)$e->id;
            $salary = (float)($e->salary ?? 0);

            // only include known master ids (so table columns match)
            $benObj = [];
            $benSum = 0;
            foreach ($benefitIds as $bid) {
                $amt = (float)($benefitMap[$id][$bid] ?? 0);
                $benObj[$bid] = $amt;
                $benSum += $amt;
            }

            $dedObj = [];
            $dedSum = 0;
            foreach ($deductionIds as $did) {
                $amt = (float)($deductionMap[$id][$did] ?? 0);
                $dedObj[$did] = $amt;
                $dedSum += $amt;
            }

            // add other deductions into totals
            $dedSum += (float)($lateMap[$id] ?? 0);
            $dedSum += (float)($loanMap[$id] ?? 0);

            $total = ($salary + $benSum) - $dedSum;

            $fullname = trim(($e->lname ?? '') . ', ' . ($e->fname ?? '') . ' ' . ($e->mname ?? '')) ?: 'N/A';

            $rows[] = [
                'employee_id'     => $id,
                'acct_no'         => $e->bankacc ?? '',
                'employee_name'   => $fullname,
                'salary'          => $salary,
                'benefits'        => $benObj,
                'deductions'      => $dedObj,
                'total_deduction' => $dedSum,
                'total'           => $total,
            ];

            $expenseSalary += $salary;
            $expenseBenefits += $benSum;
        }

        // Bottom “EXPENSE - …”
        $expenses = [
            ['label' => 'EXPENSE - SALARIES & WAGES', 'amount' => $expenseSalary],
            ['label' => 'EXPENSE - STAFF BENEFIT (OTHERS)', 'amount' => $expenseBenefits],
        ];

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'rows'     => $rows,
                'expenses' => $expenses
            ]
        ]);
    }

    public function download(Request $request)
    {
        // re-use list() output
        $json = $this->list($request)->getData(true);
        $rows = $json['data']['rows'] ?? [];

        $month = $request->month ?? date('m');
        $year  = $request->year ?? date('Y');

        $filename = sprintf('payroll_%s_%s.csv', $year, $month);

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () use ($rows) {
            $handle = fopen('php://output', 'w');

            // Basic CSV
            fputcsv($handle, [
                'Employee ID',
                'Account #',
                'Employee Name',
                'Salary',
                'Total Deduction',
                'Total',
            ]);

            foreach ($rows as $r) {
                fputcsv($handle, [
                    $r['employee_id'] ?? '',
                    $r['acct_no'] ?? '',
                    $r['employee_name'] ?? 'N/A',
                    $r['salary'] ?? 0,
                    $r['total_deduction'] ?? 0,
                    $r['total'] ?? 0,
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function firstExistingColumn(string $table, array $candidates): ?string
    {
        if (!Schema::hasTable($table)) return null;
        foreach ($candidates as $col) {
            if (Schema::hasColumn($table, $col)) return $col;
        }
        return null;
    }
}