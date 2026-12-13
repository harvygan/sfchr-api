<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\ServiceChargeFiling;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeServiceChargeFilingController extends Controller
{
    private const MODULE_KEY = 'employee_service_charge_filing';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
    )
    {
        $this->middleware('permission:employee service charge filing view')->only(['index', 'list', 'show']);
        $this->middleware('permission:employee service charge filing create')->only(['store', 'cancel']);
    }

    public function index()
    {
        $employee = $this->currentEmployee();
        $this->logActivity('view', 'Viewed employee service charge filing page.', (int) $employee->id);

        return view('pages.employee_page.filling.service_charge.index', [
            'employeeName' => $this->employeeName($employee),
            'employeeId' => (int) $employee->id,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'department_approved', 'approved', 'disapproved', 'cancelled', 'all'])],
        ]);

        $rows = ServiceChargeFiling::query()
            ->with(['payrollPeriodRecord:id,title', 'departmentApprover:id,fname,mname,lname'])
            ->where('employee_id', (int) $employee->id)
            ->when(($validated['status'] ?? 'all') !== 'all', fn ($query) => $query->where('status', $validated['status']))
            ->orderByDesc('id')
            ->get()
            ->map(fn (ServiceChargeFiling $filing) => $this->payload($filing))
            ->values();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(ServiceChargeFiling $serviceCharge): JsonResponse
    {
        $employee = $this->currentEmployee();
        abort_unless((int) $serviceCharge->employee_id === (int) $employee->id, 403);

        return response()->json(['status' => true, 'data' => $this->payload($serviceCharge)]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'id' => ['nullable', 'integer'],
            'filing_date' => ['required', 'date'],
            'service_charge_amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $filingPayload = [
            'filing_date' => $validated['filing_date'],
            'service_charge_amount' => $validated['service_charge_amount'],
            'reason' => $validated['reason'] ?? null,
        ];
        $resolution = $this->departmentApproverResolver->resolve($employee, 'service_charge', $validated['filing_date']);

        if (!$resolution->approver) {
            throw ValidationException::withMessages([
                'department_approver_employee_id' => 'No eligible configured Department Approver can approve this service charge filing. Please contact an administrator.',
            ]);
        }

        $routing = [
            'department_approver_employee_id' => (int) $resolution->approver->id,
            'department_approver_source' => $resolution->approverType,
        ];

        if (!empty($validated['id'])) {
            $filing = ServiceChargeFiling::query()
                ->where('id', (int) $validated['id'])
                ->where('employee_id', (int) $employee->id)
                ->firstOrFail();

            if (!$this->canModify($filing)) {
                return response()->json(['status' => false, 'message' => 'This service charge filing can no longer be edited.'], 422);
            }

            $filing->update(array_merge($filingPayload, $routing, [
                // `approved_by` is the person who actually approves the filing;
                // it must not contain a supervisor merely because the filing was edited.
                'approved_by' => null,
            ]));
            $this->logActivity('update', 'Updated employee service charge filing: id=' . (int) $filing->id . '.', (int) $employee->id);

            return response()->json([
                'status' => true,
                'message' => 'Service charge updated successfully.',
                'data' => ['id' => (int) $filing->id, 'status' => (string) $filing->status],
            ]);
        }

        $filing = ServiceChargeFiling::query()->create(array_merge($filingPayload, [
            'employee_id' => (int) $employee->id,
            'payroll_period_id' => null,
            'payroll_month' => null,
            'payroll_year' => null,
            'payroll_period' => null,
            'status' => ServiceChargeFiling::STATUS_PENDING,
            'filed_by' => (int) $employee->id,
            ...$routing,
            // A pending filing has no approver until someone actually approves it.
            'approved_by' => null,
        ]));

        $this->logActivity('create', 'Filed employee service charge: id=' . (int) $filing->id . '.', (int) $employee->id);

        return response()->json([
            'status' => true,
            'message' => 'Service charge filed successfully.',
            'data' => ['id' => (int) $filing->id, 'status' => (string) $filing->status],
        ]);
    }

    public function cancel(ServiceChargeFiling $serviceCharge): JsonResponse
    {
        $employee = $this->currentEmployee();
        abort_unless((int) $serviceCharge->employee_id === (int) $employee->id, 403);

        if (!$this->canModify($serviceCharge)) {
            return response()->json(['status' => false, 'message' => 'This service charge filing can no longer be cancelled.'], 422);
        }

        $serviceCharge->update([
            'status' => ServiceChargeFiling::STATUS_CANCELLED,
            'cancelled_by' => (int) $employee->id,
            'cancelled_at' => now(),
        ]);

        $this->logActivity('cancel', 'Cancelled employee service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $employee->id);

        return response()->json(['status' => true, 'message' => 'Service charge cancelled successfully.']);
    }

    private function payload(ServiceChargeFiling $filing): array
    {
        $storagePeriod = (int) ($filing->payroll_period ?: $filing->payroll_period_id);
        $scheduleType = $this->periodScheduleType($storagePeriod);
        $displayPeriod = $this->displayPeriod($storagePeriod);
        $periodId = $scheduleType === 'regular'
            ? ((int) ($filing->payroll_period_id ?: $storagePeriod) ?: null)
            : null;
        $periodTitle = $this->periodLabel($storagePeriod);
        $payrollPeriodText = $filing->payroll_month && $filing->payroll_year && $periodTitle !== 'N/A'
            ? sprintf('%04d-%02d / %s', (int) $filing->payroll_year, (int) $filing->payroll_month, $periodTitle)
            : 'Not yet assigned by HR';

        return [
            'id' => (int) $filing->id,
            'filing_date' => optional($filing->filing_date)->format('Y-m-d'),
            'payroll_month' => (int) $filing->payroll_month,
            'payroll_year' => (int) $filing->payroll_year,
            'payroll_period_id' => $periodId,
            'payroll_period' => $storagePeriod ?: null,
            'schedule_type' => $scheduleType,
            'period' => $displayPeriod,
            'payroll_period_text' => $payrollPeriodText,
            'service_charge_amount' => (float) $filing->service_charge_amount,
            'reason' => $filing->reason ?? '',
            'disapproval_reason' => $filing->disapproval_reason ?? '',
            'status' => $filing->status,
            'department_approver' => $filing->departmentApprover?->full_name ?? '',
            'applied_to_payroll' => (bool) $filing->applied_to_payroll,
            'can_edit' => $this->canModify($filing),
            'can_cancel' => $this->canModify($filing),
        ];
    }

    private function periodScheduleType(int $storagePeriod): string
    {
        return $storagePeriod >= 4 && $storagePeriod <= 8 ? 'weekly' : 'regular';
    }

    private function displayPeriod(int $storagePeriod): int
    {
        return $this->periodScheduleType($storagePeriod) === 'weekly'
            ? $storagePeriod - 3
            : $storagePeriod;
    }

    private function periodLabel(int $storagePeriod): string
    {
        return match ($storagePeriod) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th and 30th of the Month',
            4 => '1st Week',
            5 => '2nd Week',
            6 => '3rd Week',
            7 => '4th Week',
            8 => '5th Week',
            default => 'N/A',
        };
    }

    private function canModify(ServiceChargeFiling $filing): bool
    {
        return $filing->status === ServiceChargeFiling::STATUS_PENDING && !$filing->applied_to_payroll;
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = EmployeeModel::query()->where('id', $user?->employee_id)->first();
        abort_if(!$employee, 404, 'Employee record not found.');
        return $employee;
    }

    private function employeeName(?object $employee): string
    {
        return trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . (!empty($employee->mname) ? ' ' . $employee->mname : ''));
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(self::MODULE_KEY, $actionKey, $activity, $employeeId);
        } catch (\Throwable) {
        }
    }
}
