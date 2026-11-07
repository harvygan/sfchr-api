<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\ServiceChargeFiling;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceChargeFilingController extends Controller
{
    private const MODULE_KEY = 'service_charge_filing';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
    )
    {
        $this->middleware('permission:transaction service charge filing view')->only([
            'index',
            'list',
            'show',
            'employees',
        ]);
        $this->middleware('permission:transaction service charge filing create')->only(['store', 'update', 'cancel']);
        $this->middleware('permission:transaction service charge filing approve')->only(['approve', 'updatePayrollPeriod']);
        $this->middleware('permission:transaction service charge filing disapprove')->only(['disapprove']);
    }

    public function index()
    {
        $this->logActivity('view', 'Viewed service charge filing transaction page.');

        return view('pages.transaction.dtr_filling.service_charge', [
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'combranch', 'name']),
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $rows = EmployeeModel::query()
            ->with(['department:id,name', 'branchDetail:id,name'])
            ->select('id', 'ecode', 'fname', 'mname', 'lname', 'branch', 'dept')
            ->where('emrem', 1)
            ->when(!empty($validated['branch_id']), fn ($query) => $query->where('branch', (int) $validated['branch_id']))
            ->when(!empty($validated['department_id']), fn ($query) => $query->where('dept', (int) $validated['department_id']))
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'code' => $employee->ecode ?? '',
                'name' => $this->employeeName($employee),
                'department' => $employee->department?->name ?? '',
                'branch' => $employee->branchDetail?->name ?? '',
            ])
            ->values();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
            'status' => ['nullable', Rule::in(['pending', 'department_approved', 'approved', 'disapproved', 'cancelled', 'all'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'schedule_type' => ['nullable', Rule::in(['regular', 'weekly'])],
            'period' => ['nullable', 'string'],
        ]);

        $period = $this->filterStoragePeriod(
            $validated['period'] ?? null,
            $validated['schedule_type'] ?? null
        );
        $status = ($validated['status'] ?? null) ?: 'all';
        $includeUnassignedQueue = in_array($status, ['all', 'pending', 'department_approved', 'approved'], true);
        $unassignedStatuses = [
            ServiceChargeFiling::STATUS_PENDING,
            ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED,
            ServiceChargeFiling::STATUS_APPROVED,
        ];

        $rows = ServiceChargeFiling::query()
            ->with([
                'payrollPeriodRecord:id,title',
                'employee:id,ecode,fname,mname,lname,dept,branch',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'filedByEmployee:id,fname,mname,lname',
                'departmentApprover:id,fname,mname,lname',
                'checkedByEmployee:id,fname,mname,lname',
                'approvedByEmployee:id,fname,mname,lname',
                'disapprovedByEmployee:id,fname,mname,lname',
            ])
            ->when(!empty($validated['employee_id']), fn ($query) => $query->where('employee_id', (int) $validated['employee_id']))
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('branch', (int) $validated['branch_id']));
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('dept', (int) $validated['department_id']));
            })
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when(!empty($validated['from']), fn ($query) => $query->whereDate('filing_date', '>=', $validated['from']))
            ->when(!empty($validated['to']), fn ($query) => $query->whereDate('filing_date', '<=', $validated['to']))
            ->when(!empty($validated['month']), function ($query) use ($validated, $includeUnassignedQueue, $unassignedStatuses) {
                $query->where(function ($periodQuery) use ($validated, $includeUnassignedQueue, $unassignedStatuses) {
                    $periodQuery->where('payroll_month', (int) $validated['month']);
                    if ($includeUnassignedQueue) {
                        $periodQuery->orWhere(function ($unassignedQuery) use ($unassignedStatuses) {
                            $unassignedQuery->whereNull('payroll_month')->whereIn('status', $unassignedStatuses);
                        });
                    }
                });
            })
            ->when(!empty($validated['year']), function ($query) use ($validated, $includeUnassignedQueue, $unassignedStatuses) {
                $query->where(function ($periodQuery) use ($validated, $includeUnassignedQueue, $unassignedStatuses) {
                    $periodQuery->where('payroll_year', (int) $validated['year']);
                    if ($includeUnassignedQueue) {
                        $periodQuery->orWhere(function ($unassignedQuery) use ($unassignedStatuses) {
                            $unassignedQuery->whereNull('payroll_year')->whereIn('status', $unassignedStatuses);
                        });
                    }
                });
            })
            ->when($period !== null, fn ($query) => $query->where('payroll_period', $period))
            ->orderByDesc('id')
            ->get()
            ->map(fn (ServiceChargeFiling $filing) => $this->payload($filing))
            ->values();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(ServiceChargeFiling $serviceCharge): JsonResponse
    {
        $serviceCharge->loadMissing([
            'employee.department',
            'filedByEmployee',
            'departmentApprover',
            'checkedByEmployee',
            'approvedByEmployee',
            'disapprovedByEmployee',
            'cancelledByEmployee',
        ]);

        return response()->json(['status' => true, 'data' => $this->payload($serviceCharge, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatedPayload($request);
        $actor = $this->actorEmployeeId();
        $routing = $this->resolveDepartmentApprover((int) $validated['employee_id']);

        $filing = ServiceChargeFiling::query()->create(array_merge($validated, [
            'status' => ServiceChargeFiling::STATUS_PENDING,
            'filed_by' => $actor,
            ...$routing,
        ]));

        $this->logActivity(
            'create',
            sprintf('Created service charge filing: id=%d, employee_id=%d, amount=%s.', (int) $filing->id, (int) $filing->employee_id, number_format((float) $filing->service_charge_amount, 2, '.', '')),
            (int) $filing->employee_id
        );

        return response()->json(['status' => true, 'message' => 'Service charge filed successfully.', 'data' => $this->payload($filing->loadMissing(['employee', 'departmentApprover']))]);
    }

    public function update(Request $request, ServiceChargeFiling $serviceCharge): JsonResponse
    {
        if (!$this->canEdit($serviceCharge)) {
            return response()->json(['status' => false, 'message' => 'This service charge filing can no longer be edited.'], 422);
        }

        $validated = $this->validatedPayload($request);
        $routing = $this->resolveDepartmentApprover((int) $validated['employee_id']);
        $serviceCharge->update(array_merge($validated, $routing));

        $this->logActivity('update', 'Updated service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $serviceCharge->employee_id);

        return response()->json(['status' => true, 'message' => 'Service charge updated successfully.', 'data' => $this->payload($serviceCharge->refresh())]);
    }

    public function approve(ServiceChargeFiling $serviceCharge): JsonResponse
    {
        if (!$this->canHrAct($serviceCharge)) {
            return response()->json(['status' => false, 'message' => 'The Department Approver must approve this filing before HR can approve it.'], 422);
        }

        $actor = $this->actorEmployeeId();
        $serviceCharge->update([
            'status' => ServiceChargeFiling::STATUS_APPROVED,
            'approved_by' => $actor,
            'approved_at' => now(),
            'disapproved_by' => null,
            'disapproved_at' => null,
            'disapproval_reason' => null,
        ]);

        $this->logActivity('approve', 'Approved service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $serviceCharge->employee_id);

        return response()->json(['status' => true, 'message' => 'Service charge approved by HR successfully.']);
    }

    public function updatePayrollPeriod(Request $request, ServiceChargeFiling $serviceCharge): JsonResponse
    {
        if (!$this->canHrAct($serviceCharge)) {
            return response()->json(['status' => false, 'message' => 'The payroll period can only be changed while this filing is awaiting HR approval.'], 422);
        }

        $validated = $request->validate([
            'payroll_month' => ['required', 'integer', 'between:1,12'],
            'payroll_year' => ['required', 'integer', 'between:2000,2100'],
            'schedule_type' => ['required', Rule::in(['regular', 'weekly'])],
            'period' => ['required', 'string'],
        ]);
        $period = array_merge([
            'payroll_month' => (int) $validated['payroll_month'],
            'payroll_year' => (int) $validated['payroll_year'],
        ], $this->resolvePeriodPayload($validated));

        $serviceCharge->update($period);
        $serviceCharge->loadMissing(['employee', 'departmentApprover']);

        $this->logActivity(
            'update_payroll_period',
            sprintf(
                'Updated HR payroll period for service charge filing: id=%d, payroll=%04d-%02d, schedule=%s, period=%s.',
                (int) $serviceCharge->id,
                (int) $validated['payroll_year'],
                (int) $validated['payroll_month'],
                (string) $validated['schedule_type'],
                (string) $validated['period']
            ),
            (int) $serviceCharge->employee_id
        );

        return response()->json([
            'status' => true,
            'message' => 'Payroll period updated successfully.',
            'data' => $this->payload($serviceCharge->refresh()),
        ]);
    }

    public function disapprove(Request $request, ServiceChargeFiling $serviceCharge): JsonResponse
    {
        if ($serviceCharge->applied_to_payroll) {
            return response()->json(['status' => false, 'message' => 'Applied service charge filings cannot be disapproved.'], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if (!$this->canHrAct($serviceCharge)) {
            return response()->json(['status' => false, 'message' => 'The Department Approver must approve this filing before HR can disapprove it.'], 422);
        }

        $serviceCharge->update([
            'status' => ServiceChargeFiling::STATUS_DISAPPROVED,
            'disapproved_by' => $this->actorEmployeeId(),
            'disapproved_at' => now(),
            'disapproval_reason' => $validated['reason'],
        ]);

        $this->logActivity('disapprove', 'Disapproved service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $serviceCharge->employee_id);

        return response()->json(['status' => true, 'message' => 'Service charge disapproved successfully.']);
    }

    public function cancel(ServiceChargeFiling $serviceCharge): JsonResponse
    {
        if (!$this->canCancel($serviceCharge)) {
            return response()->json(['status' => false, 'message' => 'This service charge filing can no longer be cancelled.'], 422);
        }

        $serviceCharge->update([
            'status' => ServiceChargeFiling::STATUS_CANCELLED,
            'cancelled_by' => $this->actorEmployeeId(),
            'cancelled_at' => now(),
        ]);

        $this->logActivity('cancel', 'Cancelled service charge filing: id=' . (int) $serviceCharge->id . '.', (int) $serviceCharge->employee_id);

        return response()->json(['status' => true, 'message' => 'Service charge cancelled successfully.']);
    }

    private function validatedPayload(Request $request): array
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'payroll_period_id' => ['nullable', 'integer', 'exists:payperiordrec,id'],
            'schedule_type' => ['nullable', Rule::in(['regular', 'weekly'])],
            'period' => ['nullable', 'string'],
            'payroll_month' => ['required', 'integer', 'between:1,12'],
            'payroll_year' => ['required', 'integer', 'between:2000,2100'],
            'filing_date' => ['required', 'date'],
            'service_charge_amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $period = $this->resolvePeriodPayload($validated);
        unset($validated['schedule_type'], $validated['period']);
        $validated = array_merge($validated, $period);

        return $validated;
    }

    private function canEdit(ServiceChargeFiling $filing): bool
    {
        return (
            in_array($filing->status, [
                ServiceChargeFiling::STATUS_PENDING,
                ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED,
            ], true)
            || $filing->status === ServiceChargeFiling::STATUS_APPROVED
                && is_null($filing->payroll_month)
                && is_null($filing->payroll_year)
                && is_null($filing->payroll_period)
        ) && !$filing->applied_to_payroll;
    }

    private function canCancel(ServiceChargeFiling $filing): bool
    {
        return $filing->status === ServiceChargeFiling::STATUS_PENDING && !$filing->applied_to_payroll;
    }

    private function canHrAct(ServiceChargeFiling $filing): bool
    {
        return $filing->status === ServiceChargeFiling::STATUS_DEPARTMENT_APPROVED
            && !$filing->applied_to_payroll;
    }

    /** @return array{department_approver_employee_id: int, department_approver_source: string} */
    private function resolveDepartmentApprover(int $employeeId): array
    {
        $employee = EmployeeModel::query()->findOrFail($employeeId);
        $resolution = $this->departmentApproverResolver->resolveOrFail($employee, 'service_charge');

        return [
            'department_approver_employee_id' => (int) $resolution->approver->id,
            'department_approver_source' => (string) $resolution->approverType,
        ];
    }

    private function payload(ServiceChargeFiling $filing, bool $details = false): array
    {
        $storagePeriod = (int) ($filing->payroll_period ?: $filing->payroll_period_id);
        $scheduleType = $this->periodScheduleType($storagePeriod);
        $displayPeriod = $this->displayPeriod($storagePeriod);
        $periodId = $scheduleType === 'regular'
            ? ((int) ($filing->payroll_period_id ?: $storagePeriod) ?: null)
            : null;
        $periodTitle = $this->periodLabel($storagePeriod);
        $payrollPeriodText = $periodTitle !== '' && $filing->payroll_month && $filing->payroll_year
            ? sprintf('%04d-%02d / %s', (int) $filing->payroll_year, (int) $filing->payroll_month, $periodTitle)
            : 'Not yet assigned by HR';

        $data = [
            'id' => (int) $filing->id,
            'employee_id' => (int) $filing->employee_id,
            'employee_code' => $filing->employee?->ecode ?? '',
            'employee_name' => $filing->employee ? $this->employeeName($filing->employee) : '',
            'department' => $filing->employee?->department?->name ?? '',
            'filing_date' => optional($filing->filing_date)->format('Y-m-d'),
            'payroll_period_id' => $periodId,
            'payroll_period' => $storagePeriod ?: null,
            'schedule_type' => $scheduleType,
            'period' => $displayPeriod,
            'payroll_period_label' => $periodTitle !== '' ? $periodTitle : 'N/A',
            'payroll_month' => (int) ($filing->payroll_month ?? 0),
            'payroll_year' => (int) ($filing->payroll_year ?? 0),
            'payroll_period_text' => $payrollPeriodText,
            'service_charge_amount' => (float) $filing->service_charge_amount,
            'reason' => $filing->reason ?? '',
            'status' => $filing->status,
            'applied_to_payroll' => (bool) $filing->applied_to_payroll,
            'filed_by' => $filing->filedByEmployee ? $this->employeeName($filing->filedByEmployee) : '',
            'department_approver' => $filing->departmentApprover ? $this->employeeName($filing->departmentApprover) : '',
            'department_approved_by' => $filing->checkedByEmployee && $filing->checked_at
                ? $this->employeeName($filing->checkedByEmployee)
                : '',
            'disapproved_by' => $filing->disapprovedByEmployee
                ? $this->employeeName($filing->disapprovedByEmployee)
                : '',
            // Do not display a stale assignment as an approval. `approved_by`
            // is only meaningful after the filing has been approved.
            'approved_by' => $filing->status === ServiceChargeFiling::STATUS_APPROVED && $filing->approvedByEmployee
                ? $this->employeeName($filing->approvedByEmployee)
                : '',
            'can_edit' => $this->canEdit($filing),
            'can_cancel' => $this->canCancel($filing),
            'can_approve' => $this->canHrAct($filing),
            'can_disapprove' => $this->canHrAct($filing),
        ];

        if ($details) {
            $data['department_approved_at'] = optional($filing->checked_at)->format('Y-m-d H:i:s');
            $data['approved_at'] = optional($filing->approved_at)->format('Y-m-d H:i:s');
            $data['disapproved_at'] = optional($filing->disapproved_at)->format('Y-m-d H:i:s');
            $data['disapproval_reason'] = $filing->disapproval_reason ?? '';
            $data['applied_at'] = optional($filing->applied_at)->format('Y-m-d H:i:s');
        }

        return $data;
    }

    private function resolvePeriodPayload(array $validated): array
    {
        $scheduleType = strtolower(trim((string) ($validated['schedule_type'] ?? '')));
        $period = trim((string) ($validated['period'] ?? ''));

        if ($scheduleType === '' && $period === '') {
            $scheduleType = 'regular';
            $period = (string) ($validated['payroll_period_id'] ?? '');
        }

        if ($scheduleType === 'weekly') {
            $displayPeriod = (int) $period;
            if ((string) $displayPeriod !== $period || $displayPeriod < 1 || $displayPeriod > 5) {
                throw ValidationException::withMessages([
                    'period' => 'Weekly service charges must use a post period from 1st Week through 5th Week.',
                ]);
            }

            return [
                'payroll_period_id' => null,
                'payroll_period' => $displayPeriod + 3,
            ];
        }

        $displayPeriod = match ($period) {
            '15' => 1,
            '30' => 2,
            '1530' => 3,
            default => (int) $period,
        };

        if ((string) $displayPeriod !== $period && !in_array($period, ['15', '30', '1530'], true)) {
            throw ValidationException::withMessages([
                'period' => 'Regular service charges must use the 15th, 30th, or 15th & 30th post period.',
            ]);
        }

        if ($displayPeriod < 1 || $displayPeriod > 3) {
            throw ValidationException::withMessages([
                'period' => 'Regular service charges must use the 15th, 30th, or 15th & 30th post period.',
            ]);
        }

        return [
            'payroll_period_id' => $displayPeriod,
            'payroll_period' => $displayPeriod,
        ];
    }

    private function filterStoragePeriod(?string $period, ?string $scheduleType): ?int
    {
        $period = trim((string) ($period ?? ''));
        if ($period === '') {
            return null;
        }

        $type = strtolower(trim((string) ($scheduleType ?? '')));
        $value = (int) $period;

        if ($type === 'weekly' && (string) $value === $period && $value >= 1 && $value <= 5) {
            return $value + 3;
        }

        if ($type !== 'weekly' && (string) $value === $period && $value >= 1 && $value <= 3) {
            return $value;
        }

        return null;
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

    private function serviceChargeBenefitId(): ?int
    {
        $row = BenefitModel::query()
            ->where('code', 'SERVICE_CHARGE')
            ->orWhere('name', 'Service Charge')
            ->orderBy('id')
            ->first(['id']);

        return $row ? (int) $row->id : null;
    }

    private function actorEmployeeId(): ?int
    {
        return auth()->user()?->employee_id;
    }

    private function employeeName(?object $employee): string
    {
        if (!$employee) {
            return '';
        }

        $last = trim((string) ($employee->lname ?? ''));
        $first = trim((string) ($employee->fname ?? ''));
        $middle = trim((string) ($employee->mname ?? ''));

        return trim($last . ', ' . $first . ($middle !== '' ? ' ' . $middle : ''));
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(self::MODULE_KEY, $actionKey, $activity, $employeeId);
        } catch (\Throwable) {
        }
    }
}
