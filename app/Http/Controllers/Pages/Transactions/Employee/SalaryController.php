<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\SalaryGrade;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaryController extends Controller
{
    private const MODULE_KEY = 'employee_salary';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('permission:view employee salary')->only([
            'index',
            'branches',
            'departments',
            'list',
        ]);

        $this->middleware('permission:edit employee salary')->only([
            'save',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed employee salary page for maintaining salary grade, salary basis, holiday pay eligibility, hold status, and probationary status.'
        );

        return view('pages.transaction.employee.salary');
    }

    public function branches(): JsonResponse
    {
        return response()->json([
            'data' => ComBranch::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function departments(Request $request): JsonResponse
    {
        return response()->json([
            'data' => DepartmentModel::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_type' => ['nullable', 'string', 'in:regular,non_regularized,outsourced,key_personnel'],
            'work_category' => ['nullable', 'string', 'in:office,non_office'],
        ]);

        $employees = EmployeeModel::query()
            ->select([
                'employee.id',
                'employee.lname',
                'employee.fname',
                'employee.mname',
                'employee.branch',
                'employee.dept',
                'employee.employee_type',
                'employee.salary_basis',
                'employee.work_category',
                'employee.holiday_pay_eligible',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('employee.branch', $validated['branch_id']);
            })
            ->where('employee.emrem', 1)
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('employee.dept', $validated['department_id']);
            })
            ->when(!empty($validated['employee_type']), function ($query) use ($validated) {
                $query->where('employee.employee_type', $validated['employee_type']);
            })
            ->when(!empty($validated['work_category']), function ($query) use ($validated) {
                $query->where('employee.work_category', $validated['work_category']);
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
                'employee_type'     => $employee->employee_type ?: 'regular',
                'employee_type_label' => $this->employeeTypeLabel($employee->employee_type),
                'work_category'     => $employee->work_category ?: 'office',
                'work_category_label' => $this->workCategoryLabel($employee->work_category),
                'holiday_pay_eligible' => (bool) ($employee->holiday_pay_eligible ?? true),
                'holiday_pay_eligible_label' => (bool) ($employee->holiday_pay_eligible ?? true) ? 'Yes' : 'No',
                'salary_basis'      => $employee->salary_basis ?: EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED,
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

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'      => ['required', 'integer', 'exists:employee,id'],
            'salary_grade_id'  => ['nullable', 'integer'],
            'on_hold'          => ['nullable', 'integer', 'in:0,1'],
            'probationary'     => ['nullable', 'integer', 'in:0,1'],
            'holiday_pay_eligible' => ['required', 'boolean'],
            'salary_basis' => ['required', 'in:Attendance-Based,Fixed'],
        ]);

        $employeeId = (int) $validated['employee_id'];
        $employee = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname', 'emrem', 'holiday_pay_eligible', 'salary_basis')
            ->findOrFail($employeeId);

        if ((int) ($employee->emrem ?? 0) !== 1) {
            return response()->json([
                'status' => false,
                'message' => 'Inactive employees cannot be assigned active salary setup.',
            ], 422);
        }

        $existing = DB::table('emsalary')
            ->where('emid', $employeeId)
            ->first();

        $oldSalaryGradeId = !empty($existing->salid) ? (int) $existing->salid : null;
        $newSalaryGradeId = !empty($validated['salary_grade_id']) ? (int) $validated['salary_grade_id'] : null;
        $oldHolidayPayEligible = (int) ($employee->holiday_pay_eligible ?? true);
        $newHolidayPayEligible = (int) $validated['holiday_pay_eligible'];
        $oldSalaryBasis = $employee->salary_basis ?: EmployeeModel::SALARY_BASIS_ATTENDANCE_BASED;
        $newSalaryBasis = $validated['salary_basis'];

        DB::table('employee')
            ->where('id', $employeeId)
            ->update([
                'holiday_pay_eligible' => $newHolidayPayEligible,
                'salary_basis' => $newSalaryBasis,
            ]);

        $payload = [
            'salid'  => $newSalaryGradeId ?? 0,
            'ohs'    => (int) ($validated['on_hold'] ?? 0),
            'emstat' => (int) ($validated['probationary'] ?? 0),
        ];

        $salaryGrades = SalaryGrade::query()
            ->whereIn('id', array_filter([$oldSalaryGradeId, $newSalaryGradeId]))
            ->get(['id', 'code', 'sgamount'])
            ->keyBy('id');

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

        $actionKey = $existing ? 'update' : 'create';

        $this->logActivity(
            actionKey: $actionKey,
            activity: $existing
                ? sprintf(
                    'Updated employee salary setup: employee=%s; changes: %s.',
                    $this->formatEmployeeReference($employee),
                    $this->buildSalaryChangeSummary(
                        $existing,
                        $payload,
                        $salaryGrades,
                        $oldHolidayPayEligible,
                        $newHolidayPayEligible,
                        $oldSalaryBasis,
                        $newSalaryBasis
                    )
                )
                : sprintf(
                    'Created employee salary setup: employee=%s; salary_grade=%s; on_hold=%s; probationary=%s; holiday_pay_eligible=%s; salary_basis=%s.',
                    $this->formatEmployeeReference($employee),
                    $this->formatSalaryGradeReference($newSalaryGradeId, $salaryGrades->get($newSalaryGradeId)),
                    $this->formatBooleanStatus($payload['ohs']),
                    $this->formatBooleanStatus($payload['emstat']),
                    $this->formatBooleanStatus($newHolidayPayEligible),
                    $newSalaryBasis
                ),
            employeeId: $employeeId
        );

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

    private function employeeTypeLabel(?string $value): string
    {
        return match ($value ?: 'regular') {
            'non_regularized' => 'Non-Regularized',
            'outsourced' => 'Outsourced',
            'key_personnel' => 'Key Personnel',
            default => 'Regular',
        };
    }

    private function workCategoryLabel(?string $value): string
    {
        return ($value ?: 'office') === 'non_office' ? 'Non-Office' : 'Office';
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->employeeName($employee))
        );
    }

    private function formatSalaryGradeReference(?int $salaryGradeId, mixed $salaryGrade = null): string
    {
        if (empty($salaryGradeId)) {
            return 'null';
        }

        $salaryGrade ??= SalaryGrade::query()
            ->select('id', 'code', 'sgamount')
            ->find($salaryGradeId);

        return sprintf(
            'id=%d, code=%s, month=%s',
            $salaryGradeId,
            $this->formatAuditValue($salaryGrade?->code ?? 'Unknown'),
            $this->formatAmount((float) ($salaryGrade?->sgamount ?? 0))
        );
    }

    private function buildSalaryChangeSummary(
        object $existing,
        array $payload,
        $salaryGrades,
        int $oldHolidayPayEligible,
        int $newHolidayPayEligible,
        string $oldSalaryBasis,
        string $newSalaryBasis
    ): string
    {
        $changes = [];

        $oldSalaryGradeId = !empty($existing->salid) ? (int) $existing->salid : null;
        $newSalaryGradeId = !empty($payload['salid']) ? (int) $payload['salid'] : null;

        if ($oldSalaryGradeId !== $newSalaryGradeId) {
            $changes[] = sprintf(
                'salary_grade: %s -> %s',
                $this->formatSalaryGradeReference($oldSalaryGradeId, $salaryGrades->get($oldSalaryGradeId)),
                $this->formatSalaryGradeReference($newSalaryGradeId, $salaryGrades->get($newSalaryGradeId))
            );
        }

        $oldOnHold = (int) ($existing->ohs ?? 0);
        $newOnHold = (int) ($payload['ohs'] ?? 0);
        if ($oldOnHold !== $newOnHold) {
            $changes[] = sprintf(
                'on_hold: %s -> %s',
                $this->formatBooleanStatus($oldOnHold),
                $this->formatBooleanStatus($newOnHold)
            );
        }

        $oldProbationary = (int) ($existing->emstat ?? 0);
        $newProbationary = (int) ($payload['emstat'] ?? 0);
        if ($oldProbationary !== $newProbationary) {
            $changes[] = sprintf(
                'probationary: %s -> %s',
                $this->formatBooleanStatus($oldProbationary),
                $this->formatBooleanStatus($newProbationary)
            );
        }

        if ($oldHolidayPayEligible !== $newHolidayPayEligible) {
            $changes[] = sprintf(
                'holiday_pay_eligible: %s -> %s',
                $this->formatBooleanStatus($oldHolidayPayEligible),
                $this->formatBooleanStatus($newHolidayPayEligible)
            );
        }

        if ($oldSalaryBasis !== $newSalaryBasis) {
            $changes[] = sprintf('salary_basis: %s -> %s', $oldSalaryBasis, $newSalaryBasis);
        }

        return $changes === []
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatBooleanStatus(mixed $value): string
    {
        return (int) $value === 1 ? 'Yes' : 'No';
    }

    private function formatAmount(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so employee salary actions still work.
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
