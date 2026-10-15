<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DeductionModel;
use App\Models\DepartmentModel;
use App\Models\EmployeeDeductionModel;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'exemptionSave',
        ]);

        $this->middleware('permission:view per employee deduction|view obligatory deduction')->only([
            'indexPersonal',
            'personalOptions',
            'personalList',
        ]);

        $this->middleware('permission:update per employee deduction|update obligatory deduction')->only([
            'personalSave',
            'personalDeactivate',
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

    public function indexPersonal()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed per-employee deduction page.'
        );

        return view('pages.transaction.employee.per_employee_deduction');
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
            'schedule_type' => ['nullable', 'in:regular,weekly'],
            'period'        => ['required', 'string'],
        ]);

        $schedule = $this->obligatoryScheduleContext(
            (string) ($validated['period'] ?? ''),
            (string) ($validated['schedule_type'] ?? 'regular')
        );
        $period = $schedule['storage_period'];

        $columns = DB::table('deduction as d')
            ->join('deducsched as ds', function ($join) use ($period) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $period);
            })
            ->where('d.obliga', '1')
            ->orderBy('d.id')
            ->get([
                'd.id',
                'd.code',
                'd.name',
            ])
            ->map(function ($row) {
                return [
                    'id'             => (int) $row->id,
                    'code'           => $row->code ?? ('DED-' . $row->id),
                    'name'           => $row->name ?? '',
                    'exemption_key'  => $this->deductionExemptionKey($row),
                ];
            })
            ->values();

        if ($columns->isEmpty()) {
            return response()->json([
                'columns' => [],
                'data' => [],
            ]);
        }

        $employeeSelect = [
            'employee.id',
            'employee.lname',
            'employee.fname',
            'employee.mname',
            'employee.branch',
            'employee.dept',
        ];

        if (Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
            $employeeSelect[] = 'employee.obligatory_deduction_exempt';
        }
        foreach (array_values($this->contributionExemptionFields()) as $field) {
            if (Schema::hasColumn('employee', $field)) {
                $employeeSelect[] = 'employee.' . $field;
            }
        }

        $employees = EmployeeModel::query()
            ->select($employeeSelect)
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
            $exemptions = $this->employeeExemptions($employee);
            $row = [
                'no'            => $index + 1,
                'employee_id'   => (int) $employee->id,
                'employee_name' => $this->employeeName($employee),
                'exempt'        => $exemptions['legacy'],
                'sss_exempt'    => $exemptions['sss'],
                'philhealth_exempt' => $exemptions['philhealth'],
                'pagibig_exempt' => $exemptions['pagibig'],
                'bs'            => (float) ($salaryMap[$employee->id]->bs ?? 0),
                'values'        => [],
            ];

            foreach ($columns as $column) {
                $deductionValues = $valueMap[$employee->id][$column['id']] ?? [];
                $automaticAmount = (float) ($deductionValues['eeamt'] ?? 0);
                $additionalAmount = (float) ($deductionValues['dextra'] ?? 0);
                $row['values'][$column['id']] = $this->deductionIsExempt($column, $exemptions)
                    ? $additionalAmount
                    : $automaticAmount + $additionalAmount;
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
            'schedule_type' => ['nullable', 'in:regular,weekly'],
            'period'        => ['required', 'string'],
        ]);

        $schedule = $this->obligatoryScheduleContext(
            (string) ($validated['period'] ?? ''),
            (string) ($validated['schedule_type'] ?? 'regular')
        );
        $period = $schedule['storage_period'];

        DB::beginTransaction();

        try {
            $employeeSelect = [
                'employee.id',
                'employee.branch',
                'employee.dept',
            ];

            if (Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
                $employeeSelect[] = 'employee.obligatory_deduction_exempt';
            }
            foreach (array_values($this->contributionExemptionFields()) as $field) {
                if (Schema::hasColumn('employee', $field)) {
                    $employeeSelect[] = 'employee.' . $field;
                }
            }

            $employees = EmployeeModel::query()
                ->select($employeeSelect)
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
                ->where('d.obliga', '1')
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
                $exemptions = $this->employeeExemptions($employee);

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

                    $contri = $this->contributionBracket($deductionId, $salaryBase);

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

                    if ($this->deductionIsExempt($deduction, $exemptions)) {
                        $employeeContribution = 0;
                        $employerContribution = 0;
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
                        $period,
                        $schedule['schedule_type']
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

    public function exemptionSave(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'contribution' => ['nullable', Rule::in(array_keys($this->contributionExemptionFields()))],
            'exempt' => ['required', 'boolean'],
        ]);

        $employee = EmployeeModel::query()->findOrFail((int) $validated['employee_id']);
        $newValue = (int) $validated['exempt'];
        $contribution = $validated['contribution'] ?? null;

        if ($contribution === null) {
            if (! Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
                return response()->json([
                    'success' => false,
                    'message' => 'The obligatory deduction exemption field is not available yet.',
                ], 422);
            }

            $payload = ['obligatory_deduction_exempt' => $newValue];
            foreach (array_values($this->contributionExemptionFields()) as $field) {
                if (Schema::hasColumn('employee', $field)) {
                    $payload[$field] = $newValue;
                }
            }
            $employee->update($payload);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated all obligatory deduction exemptions: employee=%s; status=%s.',
                    $this->employeeName($employee),
                    $newValue === 1 ? 'Exempt' : 'Included'
                ),
                employeeId: (int) $employee->id
            );

            return response()->json([
                'success' => true,
                'message' => $newValue === 1
                    ? 'Employee marked exempt from all automatic obligatory deductions.'
                    : 'Employee included in all automatic obligatory deductions.',
                'exempt' => $newValue === 1,
            ]);
        }

        $field = $this->contributionExemptionFields()[$contribution];
        if (! Schema::hasColumn('employee', $field)) {
            return response()->json([
                'success' => false,
                'message' => 'The contribution exemption fields are not available yet. Run the latest migration first.',
            ], 422);
        }

        $oldValue = (int) ($employee->{$field} ?? 0);

        $payload = [$field => $newValue];
        // A specific choice switches the employee from the legacy global
        // exemption to the independent contribution settings.
        if (Schema::hasColumn('employee', 'obligatory_deduction_exempt')) {
            $payload['obligatory_deduction_exempt'] = 0;
        }
        $employee->update($payload);

        $labels = [
            'sss' => 'SSS',
            'philhealth' => 'PhilHealth',
            'pagibig' => 'Pag-IBIG/HDMF',
        ];
        $label = $labels[$contribution] ?? ucfirst($contribution);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated %s deduction exemption: employee=%s; status=%s -> %s.',
                $label,
                $this->employeeName($employee),
                $oldValue === 1 ? 'Exempt' : 'Included',
                $newValue === 1 ? 'Exempt' : 'Included'
            ),
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => $newValue === 1
                ? $label . ' contribution exemption enabled.'
                : $label . ' contribution exemption disabled.',
            'exempt' => $newValue === 1,
            'contribution' => $contribution,
        ]);
    }

    public function additionalList(Request $request)
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'schedule_type' => ['nullable', 'in:regular,weekly'],
            'period'        => ['required', 'string'],
        ]);

        $schedule = $this->obligatoryScheduleContext(
            (string) ($validated['period'] ?? ''),
            (string) ($validated['schedule_type'] ?? 'regular')
        );
        $period = $schedule['storage_period'];

        $columns = DB::table('deduction as d')
            ->join('deducsched as ds', function ($join) use ($period) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $period);
            })
            ->where('d.obliga', '1')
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

        if ($columns->isEmpty()) {
            return response()->json([
                'columns' => [],
                'data' => [],
            ]);
        }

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
            'schedule_type'       => ['nullable', 'in:regular,weekly'],
            'period'              => ['required', 'string'],
            'items'               => ['required', 'array'],
            'items.*.employee_id' => ['required', 'integer'],
            'items.*.values'      => ['required', 'array'],
            'items.*.values.*'    => ['required', 'numeric', 'min:0'],
        ]);

        $schedule = $this->obligatoryScheduleContext(
            (string) ($validated['period'] ?? ''),
            (string) ($validated['schedule_type'] ?? 'regular')
        );
        $period = $schedule['storage_period'];

        $allowedDeductionIds = DB::table('deduction as d')
            ->join('deducsched as ds', function ($join) use ($period) {
                $join->on('ds.deducid', '=', 'd.id')
                    ->where('ds.schedtype', '=', $period);
            })
            ->where('d.obliga', '1')
            ->pluck('d.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($validated['items'] as $item) {
            foreach (array_keys($item['values']) as $deductionId) {
                if (!in_array((int) $deductionId, $allowedDeductionIds, true)) {
                    throw ValidationException::withMessages([
                        'items' => 'Additional amounts can only be saved for scheduled obligatory deductions.',
                    ]);
                }
            }
        }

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
                    $this->periodLabel((string) $period),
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

    public function personalOptions()
    {
        $employees = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->selectRaw("\n                e.id,\n                e.ecode as code,\n                e.branch as branch_id,\n                e.dept as department_id,\n                TRIM(CONCAT(COALESCE(e.lname,''), ', ', COALESCE(e.fname,''), IFNULL(CONCAT(' ', e.mname), ''))) as employee_name,\n                p.title as designation,\n                d.name as department,\n                b.name as branch\n            ")
            ->where('e.emrem', 1)
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->limit(2000)
            ->get()
            ->map(fn ($employee) => [
                'id' => (int) $employee->id,
                'text' => trim(($employee->employee_name ?? '') . (!empty($employee->code) ? ' (' . $employee->code . ')' : '')),
                'code' => (string) ($employee->code ?? ''),
                'employee_name' => (string) ($employee->employee_name ?? ''),
                'branch_id' => $employee->branch_id,
                'department_id' => $employee->department_id,
                'designation' => (string) ($employee->designation ?? ''),
                'department' => (string) ($employee->department ?? ''),
                'branch' => (string) ($employee->branch ?? ''),
            ])
            ->values();

        $deductions = DeductionModel::query()
            ->select('id', 'code', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn ($deduction) => [
                'id' => (int) $deduction->id,
                'text' => trim(($deduction->name ?? '') . (!empty($deduction->code) ? ' (' . $deduction->code . ')' : '')),
            ])
            ->values();

        return response()->json([
            'employees' => $employees,
            'deductions' => $deductions,
        ]);
    }

    public function personalList(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer'],
            'deduction_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'completed', 'all'])],
            'deduction_mode' => ['nullable', Rule::in(['one_time', 'every_cutoff', 'monthly', 'custom', 'all'])],
            'schedule_type' => ['nullable', Rule::in(['regular', 'weekly', 'all'])],
            'period' => ['nullable', 'string'],
        ]);

        $scheduleType = $validated['schedule_type'] ?? 'all';
        $storedPeriod = !empty($validated['period'])
            ? $this->personalStoredPeriod((string) $validated['period'], $scheduleType === 'weekly' ? 'weekly' : 'regular')
            : null;

        $rows = EmployeeDeductionModel::query()
            ->with(['employee:id,ecode,lname,fname,mname', 'deduction:id,code,name'])
            ->where('source_type', 'per_employee')
            ->when(!empty($validated['employee_id']), fn ($query) => $query->where('emid', (int) $validated['employee_id']))
            ->when(!empty($validated['deduction_id']), fn ($query) => $query->where('deducid', (int) $validated['deduction_id']))
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', fn ($query) => $query->where('status', $validated['status']))
            ->when(!empty($validated['deduction_mode']) && $validated['deduction_mode'] !== 'all', fn ($query) => $query->where('deduction_mode', $validated['deduction_mode']))
            ->when($scheduleType === 'regular', fn ($query) => $query->whereBetween('dperiod', [1, 3]))
            ->when($scheduleType === 'weekly', fn ($query) => $query->whereBetween('dperiod', [4, 8]))
            ->when($storedPeriod !== null, fn ($query) => $query->where('dperiod', $storedPeriod))
            ->orderByDesc('id')
            ->get()
            ->map(function (EmployeeDeductionModel $row) {
                $storedPeriod = (int) ($row->dperiod ?? 3);
                $scheduleType = $this->personalScheduleType($storedPeriod);

                return [
                    'id' => (int) $row->id,
                    'employee_id' => (int) $row->emid,
                    'employee_code' => (string) ($row->employee?->ecode ?? ''),
                    'employee_name' => $row->employee ? $this->employeeName($row->employee) : '',
                    'deduction_id' => (int) $row->deducid,
                    'deduction_name' => $row->deduction?->name ?? '',
                    'deduction_code' => $row->deduction?->code ?? '',
                    'amount' => (float) ($row->eeamt ?? 0),
                    'deduction_mode' => $row->deduction_mode ?? 'every_cutoff',
                    'deduction_mode_label' => $this->deductionModeLabel($row->deduction_mode ?? 'every_cutoff'),
                    'schedule_type' => $scheduleType,
                    'schedule_type_label' => $this->personalScheduleTypeLabel($scheduleType),
                    'period' => (string) $this->personalDisplayPeriod($storedPeriod),
                    'post_period' => (string) $this->personalDisplayPeriod($storedPeriod),
                    'period_label' => $this->personalPeriodLabel($storedPeriod),
                    'stored_period' => (string) $storedPeriod,
                    'start_date' => optional($row->start_date)->format('Y-m-d'),
                    'end_date' => optional($row->end_date)->format('Y-m-d'),
                    'number_of_payments' => $row->number_of_payments,
                    'remaining_payments' => $row->remaining_payments,
                    'remaining_balance' => (float) ($row->remaining_balance ?? 0),
                    'status' => $row->status ?? 'active',
                    'remarks' => $row->remarks ?? '',
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function personalSave(Request $request)
    {
        $validated = $request->validate([
            'id' => ['nullable', 'integer', 'exists:emdeduc,id'],
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'deduction_mode' => ['required', Rule::in(['one_time', 'every_cutoff', 'monthly', 'custom'])],
            'schedule_type' => ['nullable', Rule::in(['regular', 'weekly'])],
            'period' => ['required', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'number_of_payments' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'completed'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $scheduleType = $validated['schedule_type'] ?? 'regular';
        $period = $this->personalStoredPeriod((string) $validated['period'], $scheduleType);
        $amount = round((float) $validated['amount'], 2);
        $numberOfPayments = !empty($validated['number_of_payments'])
            ? (int) $validated['number_of_payments']
            : null;
        $remainingPayments = $numberOfPayments;
        $remainingBalance = $numberOfPayments ? round($amount * $numberOfPayments, 2) : null;

        $payload = [
            'emid' => (int) $validated['employee_id'],
            'deducid' => (int) $validated['deduction_id'],
            'dperiod' => $period,
            'eeamt' => $amount,
            'eramt' => 0,
            'dextra' => 0,
            'deduction_mode' => $validated['deduction_mode'],
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'number_of_payments' => $numberOfPayments,
            'status' => $validated['status'] ?? 'active',
            'remarks' => $validated['remarks'] ?? null,
            'source_type' => 'per_employee',
        ];

        DB::transaction(function () use ($validated, $payload, $remainingPayments, $remainingBalance) {
            if (!empty($validated['id'])) {
                $existing = EmployeeDeductionModel::query()
                    ->where('source_type', 'per_employee')
                    ->findOrFail((int) $validated['id']);

                $paidCount = DB::table('employee_deduction_payments')
                    ->where('employee_deduction_id', (int) $existing->id)
                    ->count();

                $payload['remaining_payments'] = $payload['number_of_payments']
                    ? max(0, (int) $payload['number_of_payments'] - $paidCount)
                    : null;
                $payload['remaining_balance'] = $payload['number_of_payments']
                    ? max(0, round(((float) $payload['eeamt']) * (int) $payload['remaining_payments'], 2))
                    : null;

                $existing->update($payload);
                return;
            }

            EmployeeDeductionModel::query()->create(array_merge($payload, [
                'remaining_payments' => $remainingPayments,
                'remaining_balance' => $remainingBalance,
            ]));
        });

        $this->logActivity(
            actionKey: !empty($validated['id']) ? 'update' : 'create',
            activity: sprintf(
                '%s per-employee deduction: employee_id=%d, deduction_id=%d, amount=%s, mode=%s.',
                !empty($validated['id']) ? 'Updated' : 'Created',
                (int) $validated['employee_id'],
                (int) $validated['deduction_id'],
                number_format($amount, 2, '.', ''),
                $validated['deduction_mode'] . ', schedule=' . $this->personalScheduleTypeLabel($scheduleType) . ', period=' . $this->personalPeriodLabel($period)
            ),
            employeeId: (int) $validated['employee_id']
        );

        return response()->json([
            'success' => true,
            'message' => 'Per-employee deduction saved successfully.',
        ]);
    }

    public function personalDeactivate(EmployeeDeductionModel $deduction)
    {
        abort_unless(($deduction->source_type ?? '') === 'per_employee', 404);

        $deduction->update(['status' => 'inactive']);

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf('Deactivated per-employee deduction: id=%d, employee_id=%d.', (int) $deduction->id, (int) $deduction->emid),
            employeeId: (int) $deduction->emid
        );

        return response()->json([
            'success' => true,
            'message' => 'Per-employee deduction deactivated successfully.',
        ]);
    }

    /**
     * Regular schedules use storage periods 1-3. Weekly schedules use 4-8,
     * matching the deduction schedule page without colliding with regular
     * cutoff periods.
     *
     * @return array{schedule_type:string, period:int, storage_period:int}
     */
    private function obligatoryScheduleContext(string $period, string $scheduleType = 'regular'): array
    {
        $scheduleType = strtolower(trim($scheduleType));
        $period = trim($period);

        if ($scheduleType === 'weekly') {
            $displayPeriod = (int) $period;

            if ((string) $displayPeriod !== $period || $displayPeriod < 1 || $displayPeriod > 5) {
                throw ValidationException::withMessages([
                    'period' => 'Weekly deductions must use a post period from 1st Week through 5th Week.',
                ]);
            }

            return [
                'schedule_type' => 'weekly',
                'period' => $displayPeriod,
                'storage_period' => $displayPeriod + 3,
            ];
        }

        $displayPeriod = match ($period) {
            '15' => 1,
            '30' => 2,
            default => (int) $period,
        };

        if ((string) $displayPeriod !== $period && !in_array($period, ['15', '30'], true)) {
            throw ValidationException::withMessages([
                'period' => 'Regular deductions must use the 15th, 30th, or 15th & 30th post period.',
            ]);
        }

        if ($displayPeriod < 1 || $displayPeriod > 3) {
            throw ValidationException::withMessages([
                'period' => 'Regular deductions must use the 15th, 30th, or 15th & 30th post period.',
            ]);
        }

        return [
            'schedule_type' => 'regular',
            'period' => $displayPeriod,
            'storage_period' => $displayPeriod,
        ];
    }

    private function personalStoredPeriod(string $period, string $scheduleType): int
    {
        $period = trim($period);

        if ($scheduleType === 'weekly') {
            $displayPeriod = (int) $period;

            if ((string) $displayPeriod !== $period || $displayPeriod < 1 || $displayPeriod > 5) {
                throw ValidationException::withMessages([
                    'period' => 'Weekly deductions must use a post period from 1st Week through 5th Week.',
                ]);
            }

            return $displayPeriod + 3;
        }

        if ($period === '15') {
            return 1;
        }

        if ($period === '30') {
            return 2;
        }

        $storedPeriod = (int) $period;
        if ((string) $storedPeriod !== $period || $storedPeriod < 1 || $storedPeriod > 3) {
            throw ValidationException::withMessages([
                'period' => 'Regular deductions must use the 15th, 30th, or 15th & 30th post period.',
            ]);
        }

        return $storedPeriod;
    }

    private function personalScheduleType(int $storedPeriod): string
    {
        return $storedPeriod >= 4 && $storedPeriod <= 8 ? 'weekly' : 'regular';
    }

    private function personalScheduleTypeLabel(string $scheduleType): string
    {
        return $scheduleType === 'weekly' ? 'Weekly' : 'Regular Cut-Off';
    }

    private function personalDisplayPeriod(int $storedPeriod): int
    {
        return $this->personalScheduleType($storedPeriod) === 'weekly'
            ? $storedPeriod - 3
            : $storedPeriod;
    }

    private function personalPeriodLabel(int $storedPeriod): string
    {
        if ($this->personalScheduleType($storedPeriod) === 'weekly') {
            return match ($this->personalDisplayPeriod($storedPeriod)) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown',
            };
        }

        return match ($storedPeriod) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            default => 'Unknown',
        };
    }

    private function contributionBracket(int $deductionId, float $salaryBase): ?object
    {
        $query = DB::table('deductablecontri')
            ->where('deduction', $deductionId);

        $matchingBracket = (clone $query)
            ->where('sgrage1', '<=', $salaryBase)
            ->where(function ($range) use ($salaryBase) {
                $range->where('sgrage2', '>=', $salaryBase)
                    ->orWhereNull('sgrage2')
                    ->orWhere(function ($openEnded) {
                        $openEnded->where('sgrage1', '>', 0)
                            ->where('sgrage2', 0);
                    });
            })
            ->orderByDesc('sgrage1')
            ->first();

        if ($matchingBracket) {
            return $matchingBracket;
        }

        $highestBracket = (clone $query)
            ->where('sgrage1', '>', 0)
            ->orderByDesc('sgrage1')
            ->first();

        if (!$highestBracket) {
            return null;
        }

        $highestRangeEnd = (float) ($highestBracket->sgrage2 ?? 0);
        if ($salaryBase > max((float) $highestBracket->sgrage1, $highestRangeEnd)) {
            return $highestBracket;
        }

        return null;
    }

    private function employeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function contributionExemptionFields(): array
    {
        return [
            'sss' => 'sss_exempt',
            'philhealth' => 'philhealth_exempt',
            'pagibig' => 'pagibig_exempt',
        ];
    }

    private function employeeExemptions($employee): array
    {
        $legacy = (int) ($employee->obligatory_deduction_exempt ?? 0) === 1;

        return [
            'legacy' => $legacy,
            'sss' => $legacy || (int) ($employee->sss_exempt ?? 0) === 1,
            'philhealth' => $legacy || (int) ($employee->philhealth_exempt ?? 0) === 1,
            'pagibig' => $legacy || (int) ($employee->pagibig_exempt ?? 0) === 1,
        ];
    }

    private function deductionExemptionKey($deduction): ?string
    {
        $code = strtolower(trim((string) ($deduction->code ?? '')));
        $name = strtolower(trim((string) ($deduction->name ?? '')));
        $text = preg_replace('/[^a-z0-9]+/', ' ', $code . ' ' . $name) ?? '';

        // Loans are separate deductions and should not be removed when the
        // employee is exempt from the corresponding statutory contribution.
        if (str_contains($text, 'loan')) {
            return null;
        }

        if (str_contains($text, 'sss')) {
            return 'sss';
        }

        if (str_contains($text, 'philhealth') || str_contains($text, 'phil health') || str_contains($text, 'phic')) {
            return 'philhealth';
        }

        if (str_contains($text, 'pagibig') || str_contains($text, 'pag ibig') || str_contains($text, 'hdmf')) {
            return 'pagibig';
        }

        return null;
    }

    private function deductionIsExempt($deduction, array $exemptions): bool
    {
        if (($exemptions['legacy'] ?? false) === true) {
            return true;
        }

        $key = $this->deductionExemptionKey($deduction);

        return $key !== null && ($exemptions[$key] ?? false) === true;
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

    private function formatFilterAudit(?int $branchId, ?int $departmentId, int|string $period, string $scheduleType = 'regular'): string
    {
        return sprintf(
            'schedule=%s, period=%s, branch=%s, department=%s',
            $scheduleType === 'weekly' ? 'Weekly' : 'Regular Cut-Off',
            $this->periodLabel((string) $period),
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
            '1' => '15th of the Month',
            '2' => '30th of the Month',
            '3' => '15th & 30th of the Month',
            '4' => '1st Week',
            '5' => '2nd Week',
            '6' => '3rd Week',
            '7' => '4th Week',
            '8' => '5th Week',
            default => 'Unknown',
        };
    }

    private function deductionModeLabel(string $mode): string
    {
        return match ($mode) {
            'one_time' => 'One-time',
            'monthly' => 'Monthly',
            'custom' => 'Custom',
            default => 'Every cutoff',
        };
    }
}
