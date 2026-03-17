<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaryController extends Controller
{
    public function index()
    {
        abort_unless(
            auth()->user()?->can('view salary') || auth()->check(),
            403
        );

        return view('pages.transaction.employee.salary');
    }

    public function branches()
    {
        abort_unless(
            auth()->user()?->can('view salary') || auth()->check(),
            403
        );

        return response()->json([
            'data' => ComBranch::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function departments(Request $request)
    {
        abort_unless(
            auth()->user()?->can('view salary') || auth()->check(),
            403
        );

        return response()->json([
            'data' => DepartmentModel::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function list(Request $request)
    {
        abort_unless(
            auth()->user()?->can('view salary') || auth()->check(),
            403
        );

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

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

        $salaryRows = DB::table('emsalary')
            ->whereIn('emid', $employeeIds)
            ->get()
            ->keyBy('emid');

        $salaryGrades = DB::table('salarygrade')
            ->select('id', 'code', 'sgamount', 'sghalf', 'dayamt', 'hramt', 'mnamt')
            ->orderBy('id')
            ->get();

        $gradeMap = $salaryGrades->keyBy('id');

        $rows = [];
        foreach ($employees as $index => $employee) {
            $emsalary = $salaryRows[$employee->id] ?? null;
            $salaryGradeId = (int) ($emsalary->salid ?? 0);
            $grade = $gradeMap[$salaryGradeId] ?? null;

            $rows[] = [
                'no'                => $index + 1,
                'employee_id'       => (int) $employee->id,
                'employee_name'     => $this->employeeName($employee),
                'salary_grade_id'   => $salaryGradeId ?: null,
                'salary_grade_name' => $grade->code ?? '',
                'on_hold'           => (int) ($emsalary->ohs ?? 0),
                'probationary'      => (int) ($emsalary->emstat ?? 0),
                'month'             => (float) ($grade->sgamount ?? 0),
                'half_month'        => (float) ($grade->sghalf ?? 0),
                'day'               => (float) ($grade->dayamt ?? 0),
                'hour'              => (float) ($grade->hramt ?? 0),
                'minute'            => (float) ($grade->mnamt ?? 0),
                'salary_options'    => $salaryGrades->map(function ($item) {
                    return [
                        'id'    => (int) $item->id,
                        'code'  => $item->code ?? '',
                        'month' => (float) ($item->sgamount ?? 0),
                    ];
                })->values(),
            ];
        }

        $this->logHistory('Load Salary Setup List', 'View');

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function save(Request $request)
    {
        abort_unless(
            auth()->user()?->can('update salary') || auth()->check(),
            403
        );

        $validated = $request->validate([
            'employee_id'      => ['required', 'integer', 'exists:employee,id'],
            'salary_grade_id'  => ['nullable', 'integer'],
            'on_hold'          => ['nullable', 'integer', 'in:0,1'],
            'probationary'     => ['nullable', 'integer', 'in:0,1'],
        ]);

        $employeeId = (int) $validated['employee_id'];

        $existing = DB::table('emsalary')
            ->where('emid', $employeeId)
            ->first();

        $payload = [
            'salid'  => !empty($validated['salary_grade_id']) ? (int) $validated['salary_grade_id'] : 0,
            'ohs'    => (int) ($validated['on_hold'] ?? 0),
            'emstat' => (int) ($validated['probationary'] ?? 0),
        ];

        if ($existing) {
            DB::table('emsalary')
                ->where('emid', $employeeId)
                ->update($payload);
        } else {
            DB::table('emsalary')->insert([
                'emid'   => $employeeId,
                'salid'  => $payload['salid'],
                'ohs'    => $payload['ohs'],
                'emstat' => $payload['emstat'],
            ]);
        }

        $this->logHistory('Save Salary Setup Record', 'Update');

        return response()->json([
            'success' => true,
            'message' => 'Salary setup saved successfully.',
        ]);
    }

    private function employeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function logHistory(string $activity, string $actionType = 'View'): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
        }
    }
}