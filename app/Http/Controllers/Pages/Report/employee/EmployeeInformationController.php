<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeRemarkModel;
use App\Models\EmployeeStatusModel;

class EmployeeInformationController extends Controller
{
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();
        $emremarks = EmployeeRemarkModel::orderBy('title')->get();
        $emstatus = EmployeeStatusModel::orderBy('name')->get();

        return view('pages.report.employee.information', compact(
            'branches',
            'departments',
            'emremarks',
            'emstatus'
        ));
    }

    public function list(Request $request)
    {
        $employees = EmployeeModel::with([
            'eminfo',
            'branchDetail',
            'department',
            'position'
        ]);

        if ($request->filled('status')) {
            $employees->where('emstatus', $request->status);
        }

        if ($request->filled('type')) {
            $employees->where('emremark', $request->type);
        }

        if ($request->filled('branch')) {
            $employees->where('branch', $request->branch);
        }

        if ($request->filled('department')) {
            $employees->where('dept', $request->department);
        }

        if ($request->filled('employee')) {
            $search = trim($request->employee);

            $employees->where(function ($q) use ($search) {
                $q->where('fname', 'LIKE', "%{$search}%")
                  ->orWhere('lname', 'LIKE', "%{$search}%")
                  ->orWhere('mname', 'LIKE', "%{$search}%")
                  ->orWhere('ecode', 'LIKE', "%{$search}%")
                  ->orWhere('dtrid', 'LIKE', "%{$search}%");
            });
        }

        $rows = $employees->get()->map(function ($emp) {
            $info = $emp->eminfo;

            $address = trim(implode(' ', array_filter([
                $info->street ?? '',
                $info->barangay ?? '',
                $info->municipality ?? '',
                $info->province ?? '',
            ])));

            return [
                'id' => $emp->id,
                'fname' => $emp->fname,
                'mname' => $emp->mname,
                'lname' => $emp->lname,
                'ecode' => $emp->ecode,
                'dtrid' => $emp->dtrid,

                'present_address' => $address,

                'designation' => optional($emp->position)->title ?? '',
                'contactno' => $info->contactno ?? '',

                'entrydate' => $emp->entrydate,
                'dateperma' => $emp->dateperma,

                'bdate' => $info->bdate ?? '',
                'age' => $info->age ?? '',
                'sex' => $info->sex ?? '',
                'cstatus' => $info->cstatus ?? '',

                'branch_name' => optional($emp->branchDetail)->name ?? '',
                'department_name' => optional($emp->department)->name ?? '',

                'salary_grade_amount' => 0,
                'benefits_amount' => 0,

                'dateeffect' => $emp->dateeffect,
                'sssno' => $emp->sssno,
                'philno' => $emp->philno,
                'pagibigtrack' => $emp->pagibigtrack,
                'pagibigmid' => $emp->pagibigmid,
                'tin' => $emp->tin
            ];
        })->values();

        return response()->json([
            'data' => $rows
        ]);
    }

    public function download(Request $request)
    {
        $response = $this->list($request);
        $payload = $response->getData(true);
        $employees = $payload['data'] ?? [];

        $filename = 'employee_information_' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () use ($employees) {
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
                $salary = (float)($r['salary_grade_amount'] ?? 0);
                $benefits = (float)($r['benefits_amount'] ?? 0);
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
        };

        return response()->stream($callback, 200, $headers);
    }
}