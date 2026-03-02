<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;

class EmployeeBirthdayofTheMonthController extends Controller
{
    /**
     * Show the Birthday Report page (index)
     */
    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('combranch')->get();

        return view(
            'pages.report.employee.BirthdayOfTheMonth',
            compact('branches', 'departments')
        );
    }

    /**
     * List birthdays via AJAX
     */
    public function list(Request $request)
    {

        $employees = EmployeeModel::orderBy('fname');

        if(!empty($request->month)) {
            $month = (int) $request->month;
            if ($month >= 1 && $month <= 12) {
                $employees->whereRaw("MONTH(STR_TO_DATE(bday, '%m/%d/%Y')) = ?", [$month]);
            }
        }

        if(!empty($request->branch)){
            $employees->where('branch', $request->branch);
        }

        if(!empty($request->department)){
            $employees->where('branch', $request->department);
        }

        if (!empty($request->employee)) {
            $employeeName = $request->employee;

            $employees->whereRaw("CONCAT(fname, ' ', lname) LIKE ?", ["%{$employeeName}%"]);
        }

        $employees->whereNotNull('bday');

        $employees = $employees->get();

        return response()->json([
            'data' => $employees
        ]);
    }

    /**
     * Download birthdays as CSV
     */
    public function download(Request $request)
    {
        $query = EmployeeModel::query();

        // Filters
        if ($request->status && $request->status != 'All') {
            $query->where('status', $request->status);
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->branch) {
            $query->where('branch', $request->branch);
        }

        if ($request->department) {
            $query->where('department', $request->department);
        }

        if ($request->employee) {
            $name = $request->employee;
            $query->whereRaw("CONCAT(fname, ' ', lname) LIKE ?", ["%{$name}%"]);
        }

        $employees = $query->get();

        $filename = 'employee_info_' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function () use ($employees) {
            $file = fopen('php://output', 'w');

            // Header row
            fputcsv($file, [
                'Name', 'Employee ID', 'Present Address', 'Position', 'Contact #', 'Date Hired', 'Date Permanency', 'Date of Birth'
            ]);

            foreach ($employees as $emp) {
                fputcsv($file, [
                    ($emp->fname ?? '') . ' ' . ($emp->lname ?? ''),
                    $emp->em_id ?? $emp->employee_id ?? $emp->id_number ?? '',
                    $emp->present_address ?? $emp->address ?? '',
                    $emp->current_position ?? $emp->position ?? '',
                    $emp->contact_no ?? $emp->contact ?? '',
                    $emp->date_hired ?? '',
                    $emp->date_permanency ?? $emp->date_of_permanency ?? '',
                    $emp->date_birth ?? $emp->birthdate ?? ''
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

}