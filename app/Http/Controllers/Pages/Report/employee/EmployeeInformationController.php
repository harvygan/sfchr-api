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
    public function index(){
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
        
        // {r.fname ?? ''} ${r.mname ?? ''} ${r.lname ?? ''}`.trim(),
        // r.ecode ?? '',
        // r.branch ?? '',
        // r.designation ?? r.empos ?? '',
        // r.philno ?? '',
        // r.entrydate ?? '',
        // r.dateperma ?? '',
        // r.bday ?? ''
    }

    
    public function download(Request $request)
    {
        
    }
}

        // status: $('#filterStatus').val(),
        // type: $('#filterType').val(),
        // branch: $('#filterBranch').val(),
        // department: $('#filterDepartment').val(),
        // employee: $('#filterEmployee').val()

