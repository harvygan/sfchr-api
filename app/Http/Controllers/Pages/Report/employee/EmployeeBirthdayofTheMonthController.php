<?php

namespace App\Http\Controllers\Pages\Report\employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeInformationModel;

class EmployeeBirthdayofTheMonthController extends Controller
{

    public function index()
    {
        $branches = ComBranch::orderBy('name')->get();
        $departments = DepartmentModel::orderBy('name')->get();

        return view(
            'pages.report.employee.BirthdayOfTheMonth',
            compact('branches','departments')
        );
    }


    public function list(Request $request)
    {

        $employees = EmployeeModel::query()
            ->leftJoin('eminfo','employee.id','=','eminfo.id')
            ->select(
                'employee.id',
                'employee.dtrid',
                'employee.fname',
                'employee.lname',
                'employee.branch',
                'employee.dept',
                'eminfo.bdate',
                'eminfo.age'
            );

        if(!empty($request->month)){
            $employees->whereRaw("MONTH(eminfo.bdate) = ?", [$request->month]);
        }

        if(!empty($request->branch)){
            $employees->where('employee.branch',$request->branch);
        }

        if(!empty($request->department)){
            $employees->where('employee.dept',$request->department);
        }

        if(!empty($request->employee)){

            $search = trim($request->employee);

            $employees->where(function($q) use ($search){
                $q->where('employee.dtrid','LIKE',"%$search%")
                  ->orWhere('employee.fname','LIKE',"%$search%")
                  ->orWhere('employee.lname','LIKE',"%$search%");
            });
        }

        $employees = $employees->get();

        return response()->json([
            'data'=>$employees
        ]);
    }


    public function download(Request $request)
    {

        $employees = EmployeeModel::query()
            ->leftJoin('eminfo','employee.id','=','eminfo.id')
            ->select(
                'employee.dtrid',
                'employee.fname',
                'employee.lname',
                'eminfo.bdate',
                'eminfo.age'
            );

        if(!empty($request->month)){
            $employees->whereRaw("MONTH(eminfo.bdate) = ?", [$request->month]);
        }

        if(!empty($request->branch)){
            $employees->where('employee.branch',$request->branch);
        }

        if(!empty($request->department)){
            $employees->where('employee.dept',$request->department);
        }

        $employees = $employees->get();

        $filename = 'birthday_of_the_month_' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $callback = function() use ($employees){

            $file = fopen('php://output','w');

            fputcsv($file,[
                'No.',
                'DTR ID',
                'Last Name',
                'First Name',
                'Birthday',
                'Age'
            ]);

            foreach($employees as $index => $emp){

                fputcsv($file,[
                    $index+1,
                    $emp->dtrid,
                    $emp->lname,
                    $emp->fname,
                    $emp->bdate,
                    $emp->age
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback,200,$headers);
    }

}