<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(): View|RedirectResponse
    {
        if (auth()->user()?->hasRole('employee')) {
            return redirect()->route('employee_page.dashboard');
        }

        $totalEmployees = EmployeeModel::count();
        $totalBranches = ComBranch::count();
        $totalDepartments = DepartmentModel::count();

        // follows existing convention used elsewhere in the app:
        // eminfo.sex: 1 = Male, 2 = Female
        $totalMaleEmployees = EmployeeModel::whereHas('eminfo', function ($q) {
            $q->where('sex', 1);
        })->count();

        $totalFemaleEmployees = EmployeeModel::whereHas('eminfo', function ($q) {
            $q->where('sex', 2);
        })->count();

        // employee.emrem is used as active flag (1 active, 0/NULL inactive)
        $totalActiveEmployees = EmployeeModel::where('emrem', 1)->count();
        $totalInactiveEmployees = EmployeeModel::where(function ($q) {
            $q->whereNull('emrem')->orWhere('emrem', '!=', 1);
        })->count();

        return view('pages.dashboard', compact(
            'totalEmployees',
            'totalBranches',
            'totalDepartments',
            'totalMaleEmployees',
            'totalFemaleEmployees',
            'totalActiveEmployees',
            'totalInactiveEmployees'
        ));
    }
}
