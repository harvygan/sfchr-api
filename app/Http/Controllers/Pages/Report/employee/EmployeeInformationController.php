<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeRemarkModel;
use App\Models\EmployeePositionModel;
use App\Models\EmployeeSalaryModel;
use App\Models\EmployeeBenefitModel;
use App\Models\SalaryGrade;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeInformationController extends Controller
{
    private const MODULE_KEY = 'employee_information';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report employee information'), 403);

        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();
        $emremarks = EmployeeRemarkModel::orderBy('title')->get();

        $this->writeActivityLog(
            activity: 'Viewed employee information report page for employee profile, assignment, and compensation details.'
        );

        return view('pages.report.employee.information', compact(
            'branches',
            'departments',
            'emremarks'
        ));
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report employee information'), 403);

        $validated = $request->validate([
            'status'     => ['nullable', 'numeric'],
            'type'       => ['nullable', 'numeric'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
            'employee_type' => ['nullable', 'string', 'in:regular,non_regularized,outsourced,key_personnel'],
            'work_category' => ['nullable', 'string', 'in:office,non_office'],
        ]);

        $rows = $this->buildQuery($validated)->get()->map(function ($emp) {
            $address = trim(implode(' ', array_filter([
                $emp->street ?? '',
                $emp->barangay ?? '',
                $emp->municipality ?? '',
                $emp->province ?? '',
            ])));

            return [
                'id' => $emp->id,
                'fname' => $emp->fname,
                'mname' => $emp->mname,
                'lname' => $emp->lname,
                'ecode' => $emp->ecode,
                'dtrid' => $emp->dtrid,
                'present_address' => $address,
                'designation' => $emp->designation ?? '',
                'contactno' => $emp->contactno ?? '',
                'entrydate' => $emp->entrydate,
                'dateperma' => $emp->dateperma,
                'bdate' => $emp->bdate ?? '',
                'age' => $emp->age ?? '',
                'sex' => match ((int) $emp->sex) {
                    1 => 'Male',
                    2 => 'Female',
                    default => '',
                },
                'cstatus' => match ((int) $emp->cstatus) {
                    1 => 'Single',
                    2 => 'Married',
                    3 => 'Widowed',
                    4 => 'Separated',
                    default => '',
                },
                'branch_name' => $emp->branch_name ?? '',
                'department_name' => $emp->department_name ?? '',
                'employee_type' => $emp->employee_type ?: 'regular',
                'employee_type_label' => $this->employeeTypeLabel($emp->employee_type),
                'work_category' => $emp->work_category ?: 'office',
                'work_category_label' => $this->workCategoryLabel($emp->work_category),
                'holiday_pay_eligible' => (bool) ($emp->holiday_pay_eligible ?? true),
                'holiday_pay_eligible_label' => (bool) ($emp->holiday_pay_eligible ?? true) ? 'Yes' : 'No',
                'salary_grade_code' => $emp->salary_grade_code ?? '',
                'salary_grade_amount' => (float) ($emp->salary_grade_amount ?? 0),
                'benefits_amount' => (float) ($emp->benefits_amount ?? 0),
                'dateeffect' => $emp->dateeffect,
                'sssno' => $emp->sssno,
                'philno' => $emp->philno,
                'pagibigtrack' => $emp->pagibigtrack,
                'pagibigmid' => $emp->pagibigmid,
                'tin' => $emp->tin,
            ];
        })->values();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function download(Request $request)
    {
        abort_unless(auth()->user()?->can('report download employee information'), 403);

        $validated = $request->validate([
            'status'     => ['nullable', 'numeric'],
            'type'       => ['nullable', 'numeric'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
            'employee_type' => ['nullable', 'string', 'in:regular,non_regularized,outsourced,key_personnel'],
            'work_category' => ['nullable', 'string', 'in:office,non_office'],
        ]);

        $response = $this->list($request);
        $payload = $response->getData(true);
        $employees = $payload['data'] ?? [];

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded employee information report: ' . $this->buildFilterSummary(
                filters: $validated,
                rowCount: count($employees)
            ) . '.'
        );

        $filename = 'employee_information_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($employees) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'No.',
                'Name',
                'Em ID',
                'Present Address',
                'Current Position',
                'Contact #',
                'Date Hired',
                'Date of Permanency',
                'Date of Birth',
                'Age',
                'Gender',
                'Civil Status',
                'Department/Branch',
                'Employee Type',
                'Work Category',
                'Holiday Pay Eligible',
                'Salary Grade',
                'Benefits',
                'Total',
                'Effective Date',
                'SSS',
                'PhilHealth',
                'Pagibig Track',
                'Pagibig MID',
                'TIN'
            ]);

            foreach ($employees as $i => $r) {
                $salary = (float) ($r['salary_grade_amount'] ?? 0);
                $benefits = (float) ($r['benefits_amount'] ?? 0);
                $total = $salary + $benefits;

                fputcsv($file, [
                    $i + 1,
                    trim(($r['lname'] ?? '') . ', ' . ($r['fname'] ?? '') . ' ' . ($r['mname'] ?? '')),
                    $r['ecode'] ?: ($r['dtrid'] ?? ''),
                    $r['present_address'] ?? '',
                    $r['designation'] ?? '',
                    $r['contactno'] ?? '',
                    $r['entrydate'] ?? '',
                    $r['dateperma'] ?? '',
                    $r['bdate'] ?? '',
                    $r['age'] ?? '',
                    $r['sex'] ?? '',
                    $r['cstatus'] ?? '',
                    trim(($r['branch_name'] ?? '') . ' ' . ($r['department_name'] ?? '')),
                    $r['employee_type_label'] ?? 'Regular',
                    $r['work_category_label'] ?? 'Office',
                    $r['holiday_pay_eligible_label'] ?? 'Yes',
                    $salary,
                    $benefits,
                    $total,
                    $r['dateeffect'] ?? '',
                    $r['sssno'] ?? '',
                    $r['philno'] ?? '',
                    $r['pagibigtrack'] ?? '',
                    $r['pagibigmid'] ?? '',
                    $r['tin'] ?? '',
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildQuery(array $filters)
    {
        $positionTable = (new EmployeePositionModel)->getTable();
        $salaryTable = (new EmployeeSalaryModel)->getTable();
        $salaryGradeTable = (new SalaryGrade)->getTable();
        $benefitTable = (new EmployeeBenefitModel)->getTable();

        $salarySub = DB::table($salaryTable . ' as es')
            ->leftJoin($salaryGradeTable . ' as sg', 'sg.id', '=', 'es.salid')
            ->select(
                'es.emid',
                DB::raw('COALESCE(sg.code, "") as salary_grade_code'),
                DB::raw('COALESCE(sg.sgamount, 0) as salary_grade_amount')
            );

        $benefitsSub = DB::table($benefitTable)
            ->select(
                'emid',
                DB::raw('COALESCE(SUM(amt), 0) as benefits_amount')
            )
            ->groupBy('emid');

        return EmployeeModel::query()
            ->leftJoin('eminfo as info', 'employee.id', '=', 'info.id')
            ->leftJoin($positionTable . ' as p', 'p.id', '=', 'employee.empos')
            ->leftJoin('combranch as b', 'b.id', '=', 'employee.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'employee.dept')
            ->leftJoinSub($salarySub, 'salary_data', function ($join) {
                $join->on('salary_data.emid', '=', 'employee.id');
            })
            ->leftJoinSub($benefitsSub, 'benefit_data', function ($join) {
                $join->on('benefit_data.emid', '=', 'employee.id');
            })
            ->select(
                'employee.id',
                'employee.fname',
                'employee.mname',
                'employee.lname',
                'employee.ecode',
                'employee.dtrid',
                'employee.entrydate',
                'employee.dateperma',
                'employee.dateeffect',
                'employee.sssno',
                'employee.philno',
                'employee.pagibigtrack',
                'employee.pagibigmid',
                'employee.tin',
                'employee.emrem',
                'employee.emremark',
                DB::raw('COALESCE(NULLIF(employee.employee_type, ""), "regular") as employee_type'),
                DB::raw('COALESCE(NULLIF(employee.work_category, ""), "office") as work_category'),
                'employee.holiday_pay_eligible',
                'info.street',
                'info.barangay',
                'info.municipality',
                'info.province',
                'info.contactno',
                'info.bdate',
                'info.age',
                'info.sex',
                'info.cstatus',
                DB::raw('COALESCE(p.title, employee.designation, "") as designation'),
                DB::raw('COALESCE(b.name, "") as branch_name'),
                DB::raw('COALESCE(d.name, "") as department_name'),
                DB::raw('COALESCE(salary_data.salary_grade_code, "") as salary_grade_code'),
                DB::raw('COALESCE(salary_data.salary_grade_amount, 0) as salary_grade_amount'),
                DB::raw('COALESCE(benefit_data.benefits_amount, 0) as benefits_amount')
            )
            ->when(!empty($filters['status']), function ($q) use ($filters) {
                $q->where('employee.emrem', $filters['status']);
            })
            ->when(!empty($filters['type']), function ($q) use ($filters) {
                $q->where('employee.emremark', $filters['type']);
            })
            ->when(!empty($filters['branch']), function ($q) use ($filters) {
                $q->where('employee.branch', $filters['branch']);
            })
            ->when(!empty($filters['department']), function ($q) use ($filters) {
                $q->where('employee.dept', $filters['department']);
            })
            ->when(!empty($filters['employee']), function ($q) use ($filters) {
                $search = trim($filters['employee']);
                $q->where(function ($x) use ($search) {
                    $x->where('employee.fname', 'LIKE', "%{$search}%")
                        ->orWhere('employee.lname', 'LIKE', "%{$search}%")
                        ->orWhere('employee.mname', 'LIKE', "%{$search}%")
                        ->orWhere('employee.ecode', 'LIKE', "%{$search}%")
                        ->orWhere('employee.dtrid', 'LIKE', "%{$search}%");
                });
            })
            ->when(!empty($filters['employee_type']), function ($q) use ($filters) {
                $q->where('employee.employee_type', $filters['employee_type']);
            })
            ->when(!empty($filters['work_category']), function ($q) use ($filters) {
                $q->where('employee.work_category', $filters['work_category']);
            })
            ->orderBy('employee.lname')
            ->orderBy('employee.fname')
            ->orderBy('employee.mname');
    }

    private function buildFilterSummary(array $filters, int $rowCount): string
    {
        $status = isset($filters['status']) && $filters['status'] !== null
            ? (int) $filters['status']
            : null;

        $typeId = isset($filters['type']) && $filters['type'] !== null
            ? (int) $filters['type']
            : null;

        $branchId = isset($filters['branch']) && $filters['branch'] !== null
            ? (int) $filters['branch']
            : null;

        $departmentId = isset($filters['department']) && $filters['department'] !== null
            ? (int) $filters['department']
            : null;

        $employeeSearch = trim((string) ($filters['employee'] ?? ''));

        return 'status=' . $this->formatStatusReference($status)
            . ', type=' . $this->formatTypeReference($typeId)
            . ', branch=' . $this->formatBranchReference($branchId)
            . ', department=' . $this->formatDepartmentReference($departmentId)
            . ', employee_type=' . (filled($filters['employee_type'] ?? null) ? $this->employeeTypeLabel($filters['employee_type']) : 'All')
            . ', work_category=' . (filled($filters['work_category'] ?? null) ? $this->workCategoryLabel($filters['work_category']) : 'All')
            . ', employee_search=' . ($employeeSearch !== '' ? $employeeSearch : 'All')
            . ', rows=' . $rowCount;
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

    private function formatStatusReference(?int $status): string
    {
        return match ($status) {
            null => 'All',
            1 => 'Active',
            2 => 'Inactive',
            default => (string) $status,
        };
    }

    private function formatTypeReference(?int $typeId): string
    {
        if ($typeId === null) {
            return 'All';
        }

        $title = EmployeeRemarkModel::query()
            ->where('id', $typeId)
            ->value('title');

        return 'id=' . $typeId . ', title=' . (filled($title) ? trim((string) $title) : 'Unknown');
    }

    private function formatBranchReference(?int $branchId): string
    {
        if ($branchId === null) {
            return 'All';
        }

        $name = ComBranch::query()
            ->where('id', $branchId)
            ->value('name');

        return 'id=' . $branchId . ', name=' . (filled($name) ? trim((string) $name) : 'Unknown');
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if ($departmentId === null) {
            return 'All';
        }

        $name = DepartmentModel::query()
            ->where('id', $departmentId)
            ->value('name');

        return 'id=' . $departmentId . ', name=' . (filled($name) ? trim((string) $name) : 'Unknown');
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
        }
    }
}
