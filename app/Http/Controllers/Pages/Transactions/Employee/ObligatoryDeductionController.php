<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ObligatoryDeductionController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:view obligatory deduction')->only([
            'index',
            'branches',
            'departments',
            'list',
            'additionalList',
        ]);

        $this->middleware('permission:update obligatory deduction')->only([
            'update',
            'additionalSave',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed obligatory deduction page.'
        );

        return view('pages.transaction.employee.obligatory_deduction');
    }

    public function branches()
    {
        $rows = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function departments(Request $request)
    {
        $rows = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request)
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'period'        => ['required', 'in:1,2,3,15,30'],
        ]);

        $period = $this->normalizePeriod((string) $validated['period']);

        $columns = DB::table('deduction as d')
            ->join('deducsched as ds', function ($join) use ($period) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $period);
            })
            ->where('d.deductype', '<>', '4')
            ->orderBy('d.id')
            ->get([
                'd.id',
                'd.code',
                'd.name',
            ])
            ->map(function ($row) {
                return [
                    'id'   => (int) $row->id,
                    'code' => $row->code ?? ('DED-' . $row->id),
                    'name' => $row->name ?? '',
                ];
            })
            ->values();

        $employees = EmployeeModel::query()
            ->select([
                'employee.id',
                'employee.lname',
                'employee.fname',
                'employee.mname',
                'employee.branch',
                'employee.dept',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('employee.branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('employee.dept', $validated['department_id']);
            })
            ->orderBy('employee.lname')
            ->orderBy('employee.fname')
            ->orderBy('employee.mname')
            ->get();

        $employeeIds = $employees->pluck('id')->values();

        $salaryMap = DB::table('emsalary as es')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->select('es.emid', DB::raw('COALESCE(sg.sgamount, 0) as bs'))
            ->whereIn('es.emid', $employeeIds)
            ->get()
            ->keyBy('emid');

        $deductionRows = DB::table('emdeduc')
            ->select('id', 'emid', 'deducid', 'dperiod', 'eeamt', 'dextra', 'eramt')
            ->whereIn('emid', $employeeIds)
            ->where('dperiod', $period)
            ->get();

        $valueMap = [];
        foreach ($deductionRows as $row) {
            $valueMap[$row->emid][$row->deducid] = [
                'id'     => (int) $row->id,
                'eeamt'  => (float) ($row->eeamt ?? 0),
                'dextra' => (float) ($row->dextra ?? 0),
                'eramt'  => (float) ($row->eramt ?? 0),
                'total'  => (float) ($row->eeamt ?? 0) + (float) ($row->dextra ?? 0),
            ];
        }

        $rows = [];
        foreach ($employees as $index => $employee) {
            $row = [
                'no'            => $index + 1,
                'employee_id'   => (int) $employee->id,
                'employee_name' => $this->employeeName($employee),
                'bs'            => (float) ($salaryMap[$employee->id]->bs ?? 0),
                'values'        => [],
            ];

            foreach ($columns as $column) {
                $row['values'][$column['id']] = (float) ($valueMap[$employee->id][$column['id']]['total'] ?? 0);
            }

            $rows[] = $row;
        }

        return response()->json([
            'columns' => $columns,
            'data'    => $rows,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'period'        => ['required', 'in:1,2,3,15,30'],
        ]);

        $period = $this->normalizePeriod((string) $validated['period']);

        DB::beginTransaction();

        try {
            $employees = EmployeeModel::query()
                ->select([
                    'employee.id',
                    'employee.branch',
                    'employee.dept',
                ])
                ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                    $query->where('employee.branch', $validated['branch_id']);
                })
                ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                    $query->where('employee.dept', $validated['department_id']);
                })
                ->orderBy('employee.id')
                ->get();

            $deductions = DB::table('deduction as d')
                ->join('deducsched as ds', function ($join) use ($period) {
                    $join->on('ds.deducid', '=', 'd.id')
                        ->where('ds.schedtype', '=', $period);
                })
                ->where('d.deductype', '<>', '4')
                ->orderBy('d.id')
                ->get([
                    'd.id',
                    'd.code',
                    'd.name',
                    'd.contritype',
                    'd.groupto',
                    'ds.econtri',
                    'ds.emcontri',
                ]);

            $employeeIds = $employees->pluck('id')->values();

            $salaryRows = DB::table('emsalary as es')
                ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
                ->select(
                    'es.emid',
                    DB::raw('COALESCE(sg.sgamount, 0) as sgamount'),
                    DB::raw('COALESCE(sg.sghalf, 0) as sghalf')
                )
                ->whereIn('es.emid', $employeeIds)
                ->get()
                ->keyBy('emid');

            $benefitRows = DB::table('embenefit')
                ->select('emid', DB::raw('COALESCE(SUM(amt),0) as total_benefit'))
                ->whereIn('emid', $employeeIds)
                ->groupBy('emid')
                ->get()
                ->keyBy('emid');

            $saved = 0;

            foreach ($employees as $employee) {
                $salary = $salaryRows[$employee->id] ?? null;

                $monthlySalary = (float) ($salary->sgamount ?? 0);
                $halfSalary = (float) ($salary->sghalf ?? 0);
                $benefits = (float) ($benefitRows[$employee->id]->total_benefit ?? 0);

                foreach ($deductions as $deduction) {
                    $deductionId = (int) $deduction->id;
                    $contriType = (int) ($deduction->contritype ?? 0);
                    $groupTo = (int) ($deduction->groupto ?? 0);

                    $salaryBase = 0;

                    if ($contriType === 1) {
                        $salaryBase = $monthlySalary + $benefits;
                        if ($groupTo === 2) {
                            $salaryBase = $monthlySalary;
                        }
                    } elseif ($contriType === 2) {
                        $salaryBase = ($monthlySalary + $benefits) / 2;
                        if ($groupTo === 2) {
                            $salaryBase = $halfSalary > 0 ? $halfSalary : ($monthlySalary / 2);
                        }
                    } else {
                        $salaryBase = $monthlySalary;
                    }

                    $contri = DB::table('deductablecontri')
                        ->where('deduction', $deductionId)
                        ->where('sgrage1', '<=', $salaryBase)
                        ->orderByDesc('sgrage1')
                        ->first();

                    $employeeContribution = 0;
                    $employerContribution = 0;

                    if ($contri) {
                        $see = (float) ($contri->see ?? 0);
                        $ser = (float) ($contri->ser ?? 0);

                        if ($groupTo === 2) {
                            if ($see >= 1 && $see <= 99) {
                                $employeeContribution = ($see / 100) * $salaryBase;
                                $employerContribution = ($ser / 100) * $salaryBase;
                            } else {
                                $employeeContribution = $see;
                                $employerContribution = $ser;
                            }
                        } else {
                            $employeeContribution = $see;
                            $employerContribution = $ser;
                        }

                        $employeeContribution *= ((float) ($deduction->econtri ?? 0) / 100);
                        $employerContribution *= ((float) ($deduction->emcontri ?? 0) / 100);
                    }

                    $existing = DB::table('emdeduc')
                        ->where('deducid', $deductionId)
                        ->where('emid', $employee->id)
                        ->where('dperiod', $period)
                        ->first();

                    if ($existing) {
                        DB::table('emdeduc')
                            ->where('id', $existing->id)
                            ->update([
                                'eeamt' => $employeeContribution,
                                'eramt' => $employerContribution,
                            ]);
                    } else {
                        DB::table('emdeduc')->insert([
                            'deducid' => $deductionId,
                            'emid'    => $employee->id,
                            'dperiod' => $period,
                            'eeamt'   => $employeeContribution,
                            'eramt'   => $employerContribution,
                        ]);
                    }

                    $saved++;
                }
            }

            DB::commit();

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated obligatory deductions: %s, employees=%d, deductions=%d, saved_rows=%d.',
                    $this->formatFilterAudit(
                        !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                        !empty($validated['department_id']) ? (int) $validated['department_id'] : null,
                        $period
                    ),
                    $employees->count(),
                    $deductions->count(),
                    $saved
                )
            );

            return response()->json([
                'success'     => true,
                'message'     => 'Obligatory deductions updated successfully.',
                'saved_count' => $saved,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Obligatory deduction update failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update obligatory deductions. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function additionalList(Request $request)
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'period'        => ['required', 'in:1,2,3,15,30'],
        ]);

        $period = $this->normalizePeriod((string) $validated['period']);

        $columns = DB::table('deduction as d')
            ->join('deducsched as ds', function ($join) use ($period) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $period);
            })
            ->where('d.deductype', '<>', '4')
            ->orderBy('d.id')
            ->get([
                'd.id',
                'd.code',
                'd.name',
            ])
            ->map(function ($row) {
                return [
                    'id'   => (int) $row->id,
                    'code' => $row->code ?? ('DED-' . $row->id),
                    'name' => $row->name ?? '',
                ];
            })
            ->values();

        $employees = EmployeeModel::query()
            ->select([
                'employee.id',
                'employee.lname',
                'employee.fname',
                'employee.mname',
                'employee.branch',
                'employee.dept',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('employee.branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('employee.dept', $validated['department_id']);
            })
            ->orderBy('employee.lname')
            ->orderBy('employee.fname')
            ->orderBy('employee.mname')
            ->get();

        $employeeIds = $employees->pluck('id')->values();

        $extraRows = DB::table('emdeduc')
            ->select('id', 'emid', 'deducid', 'dperiod', 'dextra')
            ->whereIn('emid', $employeeIds)
            ->where('dperiod', $period)
            ->get();

        $valueMap = [];
        foreach ($extraRows as $row) {
            $valueMap[$row->emid][$row->deducid] = [
                'id'     => (int) $row->id,
                'dextra' => (float) ($row->dextra ?? 0),
            ];
        }

        $rows = [];
        foreach ($employees as $index => $employee) {
            $row = [
                'no'            => $index + 1,
                'employee_id'   => (int) $employee->id,
                'employee_name' => $this->employeeName($employee),
                'values'        => [],
            ];

            foreach ($columns as $column) {
                $row['values'][$column['id']] = (float) ($valueMap[$employee->id][$column['id']]['dextra'] ?? 0);
            }

            $rows[] = $row;
        }

        return response()->json([
            'columns' => $columns,
            'data'    => $rows,
        ]);
    }

    public function additionalSave(Request $request)
    {
        $validated = $request->validate([
            'period'              => ['required', 'in:1,2,3,15,30'],
            'items'               => ['required', 'array'],
            'items.*.employee_id' => ['required', 'integer'],
            'items.*.values'      => ['required', 'array'],
        ]);

        $period = $this->normalizePeriod((string) $validated['period']);

        DB::beginTransaction();

        try {
            $saved = 0;

            foreach ($validated['items'] as $item) {
                $employeeId = (int) $item['employee_id'];

                foreach ($item['values'] as $deductionId => $amount) {
                    $deductionId = (int) $deductionId;
                    $amount = (float) $amount;

                    $existing = DB::table('emdeduc')
                        ->where('deducid', $deductionId)
                        ->where('emid', $employeeId)
                        ->where('dperiod', $period)
                        ->first();

                    if ($existing) {
                        DB::table('emdeduc')
                            ->where('id', $existing->id)
                            ->update([
                                'dextra' => $amount,
                            ]);
                    } else {
                        DB::table('emdeduc')->insert([
                            'deducid' => $deductionId,
                            'emid'    => $employeeId,
                            'dperiod' => $period,
                            'eeamt'   => 0,
                            'eramt'   => 0,
                            'dextra'  => $amount,
                        ]);
                    }

                    $saved++;
                }
            }

            DB::commit();

            $employeeCount = collect($validated['items'])
                ->pluck('employee_id')
                ->unique()
                ->count();

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Saved additional obligatory deductions: period=%s, employees=%d, saved_rows=%d.',
                    $this->periodLabel($period),
                    $employeeCount,
                    $saved
                )
            );

            return response()->json([
                'success'     => true,
                'message'     => 'Additional obligatory deductions saved successfully.',
                'saved_count' => $saved,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Additional obligatory deduction save failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to save additional obligatory deductions. ' . $e->getMessage(),
            ], 500);
        }
    }

    private function normalizePeriod(string $period): string
    {
        return match ($period) {
            '15' => '1',
            '30' => '2',
            default => $period,
        };
    }

    private function employeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: 'employee_obligatory_deduction',
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
        }
    }

    private function formatFilterAudit(?int $branchId, ?int $departmentId, string $period): string
    {
        return sprintf(
            'period=%s, branch=%s, department=%s',
            $this->periodLabel($period),
            $this->branchAuditLabel($branchId),
            $this->departmentAuditLabel($departmentId)
        );
    }

    private function branchAuditLabel(?int $branchId): string
    {
        if (empty($branchId)) {
            return 'All Branch';
        }

        return sprintf(
            'id=%d, name=%s',
            $branchId,
            ComBranch::query()->where('id', $branchId)->value('name') ?? 'Unknown'
        );
    }

    private function departmentAuditLabel(?int $departmentId): string
    {
        if (empty($departmentId)) {
            return 'All Department';
        }

        return sprintf(
            'id=%d, name=%s',
            $departmentId,
            DepartmentModel::query()->where('id', $departmentId)->value('name') ?? 'Unknown'
        );
    }

    private function periodLabel(string $period): string
    {
        return match ($period) {
            '1' => '1st Cutoff',
            '2' => '2nd Cutoff',
            '3' => 'Period 3',
            default => 'Unknown',
        };
    }
}
