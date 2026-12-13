<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\TravelPass;
use App\Services\PdfDownloadService;
use App\Services\TravelPassPrintService;
use App\Support\PdfFilename;
use Illuminate\Support\Facades\Auth;

class EmployeeTravelPassController extends Controller
{
    public function __construct(private TravelPassPrintService $printService)
    {
    }

    private function employee(): EmployeeModel
    {
        $employee = EmployeeModel::with(['position', 'branchDetail'])->find(Auth::user()->employee_id);
        abort_if(!$employee, 403, 'Employee record not found.');

        return $employee;
    }

    public function index()
    {
        return view('pages.employee_page.filling.travel_pass.index');
    }

    public function list()
    {
        $employee = $this->employee();

        return response()->json([
            'data' => TravelPass::select([
                'id', 'employee_id', 'operations_manager_employee_id',
                'department_approver_employee_id', 'driver', 'vehicle_plate',
                'travel_date', 'time_of_travel', 'destination_from', 'destination',
                'status', 'guard_log_status', 'created_at',
            ])
                ->with(['operationsManager', 'departmentApprover'])
                ->where(function ($query) use ($employee) {
                    $query->where('employee_id', $employee->id)
                        ->orWhereHas('passengers', function ($passengerQuery) use ($employee) {
                            $passengerQuery->where('employee_id', $employee->id);
                        });
                })
                ->latest()
                ->get(),
        ]);
    }

    public function print(int $id)
    {
        $employee = $this->employee();
        $pass = TravelPass::where(function ($query) use ($employee) {
            $query->where('employee_id', $employee->id)
                ->orWhereHas('passengers', function ($passengerQuery) use ($employee) {
                    $passengerQuery->where('employee_id', $employee->id);
                });
        })->findOrFail($id);

        return view('pages.employee_page.filling.travel_pass.print', $this->printService->payload($pass));
    }

    public function download(int $id, PdfDownloadService $pdf)
    {
        $employee = $this->employee();
        $pass = TravelPass::query()->where(function ($query) use ($employee): void {
            $query->where('employee_id', $employee->id)
                ->orWhereHas('passengers', fn ($passengerQuery) => $passengerQuery->where('employee_id', $employee->id));
        })->findOrFail($id);

        $payload = $this->printService->payload(
            $pass,
            $this->printService->settingsForPdfDownload((int) $pass->branch_id)
        );

        return $pdf->download(
            'pages.employee_page.filling.travel_pass.print',
            $payload,
            PdfFilename::make([
                'Travel_Pass',
                'ID_' . $pass->id,
                $pass->travel_date ?: $pass->created_at?->format('Y-m-d'),
                $employee->full_name,
            ])
        );
    }

}
