<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\TravelPass;
use App\Services\TravelPassPrintService;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeTravelPassController extends Controller
{
    public function __construct(private TravelPassPrintService $printService, private DepartmentApproverResolver $departmentApproverResolver)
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
        $employees = EmployeeModel::with('position')->orderBy('lname')->orderBy('fname')->get();

        return view('pages.employee_page.filling.travel_pass.index', [
            'employee' => $this->employee(),
            'managers' => $employees,
            'employees' => $employees,
            'passengerOptions' => $employees->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->full_name,
                'position' => $item->position?->title,
            ])->values(),
        ]);
    }

    public function list()
    {
        $employee = $this->employee();

        return response()->json([
            'data' => TravelPass::select(['id', 'employee_id', 'operations_manager_employee_id', 'department_approver_employee_id', 'driver', 'vehicle_plate', 'travel_date', 'status', 'created_at'])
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

    public function store(Request $request)
    {
        $employee = $this->employee();
        $validated = $request->validate([
            'operations_manager_employee_id' => 'nullable|integer|exists:employee,id',
            'department_approver_employee_id' => 'nullable|integer|exists:employee,id',
            'driver_employee_id' => 'required|integer|exists:employee,id',
            'driver' => 'nullable|string|max:255',
            'vehicle_plate' => 'required|string|max:255',
            'travel_date' => 'required|date',
            'time_out' => 'required|date_format:H:i',
            'time_in' => 'required|date_format:H:i',
            'purpose' => 'required|string|max:2000',
            'is_payrollable' => 'nullable|boolean',
            'allowance_type' => 'nullable|string|in:none,fixed,per_day,per_travel_order,custom',
            'allowance_rate' => 'nullable|numeric|min:0',
            'allowance_days' => 'nullable|numeric|min:0',
            'allowance_amount' => 'nullable|numeric|min:0',
            'allowance_remarks' => 'nullable|string|max:1000',
            'passengers' => 'required|array|max:20',
            'passengers.*.employee_id' => 'nullable|integer|exists:employee,id',
            'passengers.*.name' => 'nullable|string|max:255',
            'passengers.*.position' => 'nullable|string|max:255',
            'passengers.*.signature' => 'nullable|string|max:255',
        ]);

        $resolution = $this->departmentApproverResolver->resolve($employee, 'travel_pass', $validated['travel_date']);
        if ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
            if ($resolution->fallbackCandidates === []) {
                throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
            }
            try {
                $approver = $this->departmentApproverResolver->validateManualSelection($employee, 'travel_pass', $validated['travel_date'], null, (int) ($validated['department_approver_employee_id'] ?? 0));
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
            }
            $source = DepartmentApproverResolver::SOURCE_MANUAL;
        } else {
            $approver = $resolution->approver;
            $source = $resolution->approverType;
        }

        if (! $approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
        }

        $driver = EmployeeModel::query()->findOrFail($validated['driver_employee_id']);
        $validated['driver'] = $driver->full_name;
        $validated = array_merge($validated, $this->computeAllowancePayload($validated));

        $pass = DB::transaction(function () use ($validated, $employee, $approver, $source) {
            $passengerEmployees = EmployeeModel::with('position')
                ->whereIn('id', collect($validated['passengers'])->pluck('employee_id')->filter()->unique())
                ->get()
                ->keyBy('id');

            $pass = TravelPass::create(array_merge(
                collect($validated)->except(['passengers', 'driver_employee_id'])->all(),
                [
                    'employee_id' => $employee->id,
                    'operations_manager_employee_id' => null,
                    'department_approver_employee_id' => $approver->id,
                    'department_approver_source' => $source,
                    'branch_id' => $employee->branch,
                    'status' => 'pending',
                    'created_by' => Auth::id(),
                ]
            ));

            foreach ($validated['passengers'] as $index => $row) {
                $linkedEmployee = $passengerEmployees->get((int) ($row['employee_id'] ?? 0));
                $name = $linkedEmployee?->full_name ?: trim((string) ($row['name'] ?? ''));

                if ($name === '') {
                    continue;
                }

                $pass->passengers()->create([
                    'employee_id' => $linkedEmployee?->id,
                    'sort_order' => $index + 1,
                    'name' => $name,
                    'position' => $linkedEmployee?->position?->title ?: ($row['position'] ?? null),
                    'signature' => $row['signature'] ?? null,
                ]);
            }

            return $pass;
        });

        return response()->json([
            'status' => true,
            'message' => 'Travel pass filed successfully.',
            'data' => $pass,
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

    private function computeAllowancePayload(array $validated): array
    {
        $isPayrollable = (bool) ($validated['is_payrollable'] ?? false);
        $type = $validated['allowance_type'] ?? 'none';
        $rate = round((float) ($validated['allowance_rate'] ?? 0), 2);
        $days = isset($validated['allowance_days']) && $validated['allowance_days'] !== ''
            ? round((float) $validated['allowance_days'], 2)
            : null;
        $amount = round((float) ($validated['allowance_amount'] ?? 0), 2);

        if (!$isPayrollable || $type === 'none') {
            return [
                'is_payrollable' => false,
                'allowance_type' => 'none',
                'allowance_rate' => 0,
                'allowance_days' => null,
                'allowance_amount' => 0,
                'allowance_remarks' => $validated['allowance_remarks'] ?? null,
            ];
        }

        if ($type === 'per_day') {
            $amount = round($rate * (float) ($days ?? 0), 2);
        } elseif (in_array($type, ['fixed', 'per_travel_order'], true)) {
            $amount = $rate;
            $days = null;
        }

        return [
            'is_payrollable' => true,
            'allowance_type' => $type,
            'allowance_rate' => $rate,
            'allowance_days' => $days,
            'allowance_amount' => $amount,
            'allowance_remarks' => $validated['allowance_remarks'] ?? null,
        ];
    }
}
