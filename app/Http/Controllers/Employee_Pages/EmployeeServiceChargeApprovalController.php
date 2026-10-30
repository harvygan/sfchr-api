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

class EmployeeServiceChargeApprovalController extends Controller
{
    private const MODULE_KEY = 'employee_service_charge_approval';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    )
    {
        $this->middleware('permission:employee service charge approval view')->only(['index', 'list', 'show']);
        $this->middleware('permission:employee service charge approval approve')->only(['approve']);
        $this->middleware('permission:employee service charge approval disapprove')->only(['disapprove']);
    }

    public function index()
    {
        $approver = $this->currentEmployee();
        $this->logActivity('view', 'Viewed service charge approval page.', (int) $approver->id);

        return view('pages.employee_page.approval.service_charge.index');
    }

    public function list(Request $request): JsonResponse
    {
        $approver = $this->currentEmployee();
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'department_approved', 'approved', 'disapproved', 'cancelled', 'all'])],
        ]);

        $rows = $this->visibleFilingsQuery($approver)
            ->with(['employee:id,ecode,fname,mname,lname,dept', 'employee.department:id,name', 'departmentApprover:id,fname,mname,lname'])
            ->when(($validated['status'] ?? 'pending') !== 'all', fn ($query) => $query->where('status', $validated['status'] ?? 'pending'))
            ->orderByDesc('id')
            ->get()
            ->map(fn (ServiceChargeFiling $filing) => $this->payload($filing))
            ->values();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(ServiceChargeFiling $serviceCharge): JsonResponse
    {
        $approver = $this->currentEmployee();
        $serviceCharge = $this->visibleFilingsQuery($approver)->whereKey($serviceCharge->id)->firstOrFail();
        $serviceCharge->loadMissing(['employee.department', 'filedByEmployee', 'approvedByEmployee', 'departmentApprover']);
        return response()->json(['status' => true, 'data' => $this->payload($serviceCharge, true)]);
    }

    public function approve(Request $request, ServiceChargeFiling $serviceCharge): JsonResponse
    {
        $approver = $this->currentEmployee();

        if (!$this->canAct($serviceCharge, $approver)) {
            return response()->json(['status' => false, 'message' => 'This service charge filing is not pending for approval.'], 422);
        }

        $period = $this->validatedPeriod($request);

        $serviceCharge->update([
            'status' => ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED,
            'checked_by' => (int) $approver->id,
            'checked_at' => now(),
            ...$period,
            'approved_by' => null,
            'approved_at' => null,
            'disapproved_by' => null,
            'disapproved_at' => null,
            'disapproval_reason' => null,
        ]);

        $this->logActivity('approve', 'Approved service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $serviceCharge->employee_id);

        return response()->json(['status' => true, 'message' => 'Service charge approved by the Department Approver. Awaiting HR final approval.']);
    }

    public function disapprove(Request $request, ServiceChargeFiling $serviceCharge): JsonResponse
    {
        $approver = $this->currentEmployee();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if (!$this->canAct($serviceCharge, $approver)) {
            return response()->json(['status' => false, 'message' => 'This service charge filing is not pending for approval.'], 422);
        }

        $serviceCharge->update([
            'status' => ServiceChargeFiling::STATUS_DISAPPROVED,
            'approved_by' => null,
            'approved_at' => null,
            'disapproved_by' => (int) $approver->id,
            'disapproved_at' => now(),
            'disapproval_reason' => $validated['reason'],
        ]);

        $this->logActivity('disapprove', 'Disapproved service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $serviceCharge->employee_id);

        return response()->json(['status' => true, 'message' => 'Service charge disapproved successfully.']);
    }

    private function canAct(ServiceChargeFiling $filing, EmployeeModel $approver): bool
    {
        if ($filing->status !== ServiceChargeFiling::STATUS_PENDING || $filing->applied_to_payroll) {
            return false;
        }

        if (!empty($filing->department_approver_employee_id)) {
            return (int) $filing->department_approver_employee_id === (int) $approver->id
                || ($filing->department_approver_source !== null
                    && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                        $approver,
                        (int) $filing->employee_id,
                        'service_charge'
                    ));
        }

        // Legacy rows did not have a separate routing-owner column.
        return empty($filing->approved_by) || (int) $filing->approved_by === (int) $approver->id;
    }

    private function visibleFilingsQuery(EmployeeModel $approver)
    {
        return ServiceChargeFiling::query()->where(function ($query) use ($approver): void {
            $query->where('department_approver_employee_id', (int) $approver->id)
                ->orWhere(function ($legacy) use ($approver): void {
                    $legacy->whereNull('department_approver_employee_id')
                        ->where(function ($owner) use ($approver): void {
                            $owner->where('approved_by', (int) $approver->id)
                                ->orWhereNull('approved_by');
                        });
                })
                ->orWhere(fn ($configured) => $this->departmentApproverResolver->constrainForConfiguredApprover(
                    $configured,
                    $approver,
                    'service_charge'
                ));
        });
    }

    private function validatedPeriod(Request $request): array
    {
        $validated = $request->validate([
            'payroll_month' => ['required', 'integer', 'between:1,12'],
            'payroll_year' => ['required', 'integer', 'between:2000,2100'],
            'schedule_type' => ['required', Rule::in(['regular', 'weekly'])],
            'period' => ['required', 'string'],
        ]);

        $scheduleType = strtolower(trim($validated['schedule_type']));
        $period = trim($validated['period']);
        $displayPeriod = (int) $period;
        $maxPeriod = $scheduleType === 'weekly' ? 5 : 3;

        if ((string) $displayPeriod !== $period || $displayPeriod < 1 || $displayPeriod > $maxPeriod) {
            throw ValidationException::withMessages([
                'period' => $scheduleType === 'weekly'
                    ? 'Weekly service charges must use a post period from 1st Week through 5th Week.'
                    : 'Regular service charges must use the 15th, 30th, or 15th & 30th post period.',
            ]);
        }

        return [
            'payroll_month' => (int) $validated['payroll_month'],
            'payroll_year' => (int) $validated['payroll_year'],
            'payroll_period_id' => $scheduleType === 'regular' ? $displayPeriod : null,
            'payroll_period' => $scheduleType === 'weekly' ? $displayPeriod + 3 : $displayPeriod,
        ];
    }

    private function payload(ServiceChargeFiling $filing, bool $details = false): array
    {
        $storagePeriod = (int) ($filing->payroll_period ?: $filing->payroll_period_id);
        $scheduleType = $this->periodScheduleType($storagePeriod);
        $displayPeriod = $this->displayPeriod($storagePeriod);
        $periodTitle = $this->periodLabel($storagePeriod);
        $payrollPeriodText = $periodTitle !== '' && $filing->payroll_month && $filing->payroll_year
            ? sprintf('%04d-%02d / %s', (int) $filing->payroll_year, (int) $filing->payroll_month, $periodTitle)
            : 'Not yet assigned by HR';

        $data = [
            'id' => (int) $filing->id,
            'employee_code' => $filing->employee?->ecode ?? '',
            'employee_name' => $filing->employee ? $this->employeeName($filing->employee) : '',
            'department' => $filing->employee?->department?->name ?? '',
            'filing_date' => optional($filing->filing_date)->format('Y-m-d'),
            'payroll_month' => (int) ($filing->payroll_month ?? 0),
            'payroll_year' => (int) ($filing->payroll_year ?? 0),
            'schedule_type' => $scheduleType,
            'period' => $displayPeriod ?: null,
            'payroll_period_text' => $payrollPeriodText,
            'service_charge_amount' => (float) $filing->service_charge_amount,
            'reason' => $filing->reason ?? '',
            'disapproval_reason' => $filing->disapproval_reason ?? '',
            'status' => $filing->status,
            'department_approver' => $filing->departmentApprover?->full_name ?? '',
            'action_label' => 'View',
            'can_approve' => $filing->status === ServiceChargeFiling::STATUS_PENDING,
            'can_disapprove' => $filing->status === ServiceChargeFiling::STATUS_PENDING,
        ];

        if ($details) {
            $data['filed_by'] = $filing->filedByEmployee ? $this->employeeName($filing->filedByEmployee) : '';
        }

        return $data;
    }

    private function currentEmployee(): EmployeeModel
    {
        $employee = EmployeeModel::query()->where('id', Auth::user()?->employee_id)->first();
        abort_if(!$employee, 404, 'Employee record not found.');
        return $employee;
    }

    private function employeeName(?object $employee): string
    {
        return trim(($employee->lname ?? '') . ', ' . ($employee->fname ?? '') . (!empty($employee->mname) ? ' ' . $employee->mname : ''));
    }

    private function periodLabel(int $period): string
    {
        return match ($period) {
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

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(self::MODULE_KEY, $actionKey, $activity, $employeeId);
        } catch (\Throwable) {
        }
    }
}
