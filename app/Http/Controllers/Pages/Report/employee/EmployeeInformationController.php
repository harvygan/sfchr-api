<?php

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
use App\Models\System\LogHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeInformationController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('report employee information'), 403);

        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();
        $emremarks = EmployeeRemarkModel::orderBy('title')->get();

        $this->logHistory('View Employee Information Report Page', 'View');

        return view('pages.report.employee.information', compact(
            'branches',
            'departments',
            'emremarks'
        ));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('report employee information'), 403);

        $validated = $request->validate([
            'status'     => ['nullable', 'numeric'],
            'type'       => ['nullable', 'numeric'],
            'branch'     => ['nullable', 'numeric'],
            'department' => ['nullable', 'numeric'],
            'employee'   => ['nullable', 'string'],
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
                 'sex' => match((int)$emp->sex) {
                        1 => 'Male',
                        2 => 'Female',
                        default => ''
                    },
                
                    'cstatus' => match((int)$emp->cstatus) {
                        1 => 'Single',
                        2 => 'Married',
                        3 => 'Widowed',
                        4 => 'Separated',
                        default => ''
                    },
                'branch_name' => $emp->branch_name ?? '',
                'department_name' => $emp->department_name ?? '',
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

        $this->logHistory(
            'Load Employee Information Report: ' . json_encode($validated),
            'View'
        );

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
        ]);

        $response = $this->list($request);
        $payload = $response->getData(true);
        $employees = $payload['data'] ?? [];

        $this->logHistory(
            'Download Employee Information Report: ' . json_encode($validated),
            'Download'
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
            ->orderBy('employee.lname')
            ->orderBy('employee.fname')
            ->orderBy('employee.mname');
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