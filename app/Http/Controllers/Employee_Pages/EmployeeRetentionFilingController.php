<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Services\EmployeeRetentionFilingPrintService;
use App\Services\RetentionRequestService;
use App\Services\Approval\DepartmentApproverResolver;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeRetentionFilingController extends Controller
{
    private const FIXED_NOTED_BY = 'AR. ARMANDO S. TAN / EDINA L. TAN';

    public function __construct(
        private readonly RetentionRequestService $requestService,
        private readonly EmployeeRetentionFilingPrintService $printService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
        $this->middleware('permission:employee retention filing')->except(['print']);
        $this->middleware('permission:employee retention filing print')->only(['print']);
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();

        return view('pages.employee_page.filling.retention.index', [
            'employee' => $employee->loadMissing(['branchDetail', 'position']),
            'today' => now()->toDateString(),
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();

        $rows = EmployeeRetentionRequest::query()
            ->with('operationsManager:id,fname,mname,lname')
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeRetentionRequest $request) => $this->payload($request));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $rows = EmployeeModel::query()
            ->when(filled($validated['search'] ?? null), function ($query) use ($validated) {
                $search = trim((string) $validated['search']);
                $query->where(function ($query) use ($search) {
                    $query->where('ecode', 'like', '%' . $search . '%')
                        ->orWhere('fname', 'like', '%' . $search . '%')
                        ->orWhere('mname', 'like', '%' . $search . '%')
                        ->orWhere('lname', 'like', '%' . $search . '%');
                });
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(100)
            ->get(['id', 'ecode', 'fname', 'mname', 'lname'])
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'code' => $employee->ecode,
                'name' => $employee->full_name,
            ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'deduction_amount' => ['required', 'numeric', 'gt:0'],
            'retention_type' => ['required', Rule::in([
                EmployeeRetentionRequest::RETENTION_TYPE_MANDATORY,
                EmployeeRetentionRequest::RETENTION_TYPE_DISCRETIONARY,
            ])],
            'deduction_start_date' => ['required', 'date'],
            'deduction_end_date' => ['required', 'date', 'after_or_equal:deduction_start_date'],
            'deduction_frequency' => ['required', 'in:semi_monthly,monthly_month_end,15,30'],
            'operations_manager_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'purpose' => ['nullable', 'string', 'max:2000'],
        ]);

        [$manager, $source] = $this->resolveDepartmentApprover($employee, $validated);

        $startDate = Carbon::parse($validated['deduction_start_date']);

        $retentionRequest = $this->requestService->createRequest(
            employee: $employee,
            data: [
                'deduction_amount' => $validated['deduction_amount'],
                'deduction_type' => EmployeeRetentionRequest::TYPE_FIXED_AMOUNT,
                'mode_of_payment' => EmployeeRetentionRequest::MODE_PAYROLL_DEDUCTION,
                'payment_schedule' => 'Every Payroll',
                'start_month' => (int) $startDate->month,
                'start_year' => (int) $startDate->year,
                'start_pay_period' => $startDate->day <= 15 ? 1 : 2,
                'purpose' => filled($validated['purpose'] ?? null) ? $validated['purpose'] : 'Employee retention savings request',
                'request_origin' => EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED,
                'retention_type' => $validated['retention_type'],
                'deduction_start_date' => $validated['deduction_start_date'],
                'deduction_frequency' => $validated['deduction_frequency'],
                'deduction_end_date' => $validated['deduction_end_date'],
                'operations_manager_employee_id' => (int) $manager->id,
                'department_approver_employee_id' => (int) $manager->id,
                'department_approver_source' => $source,
                'operations_manager_snapshot' => $manager->full_name,
                'noted_by_snapshot' => self::FIXED_NOTED_BY,
            ],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention request filed successfully.',
            'data' => $this->payload($retentionRequest->loadMissing('operationsManager')),
        ]);
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve($employee, 'retention', now()->toDateString());
        if ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
            if ($resolution->fallbackCandidates === []) {
                throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
            }
            try {
                $candidate = $this->departmentApproverResolver->validateManualSelection($employee, 'retention', now()->toDateString(), null, (int) ($validated['department_approver_employee_id'] ?? 0));
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
            }
            return [$candidate, DepartmentApproverResolver::SOURCE_MANUAL];
        }
        if (! $resolution->approver) {
            throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
        }
        return [$resolution->approver, $resolution->approverType];
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $request = $this->ownRequest($employee, $id);

        return response()->json(['status' => true, 'data' => $this->payload($request, true)]);
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();
        $request = $this->ownRequest($employee, $id);

        return view(
            'pages.employee_page.filling.retention.retention_request_employee_print',
            $this->printService->buildPayload($request)
        );
    }

    private function ownRequest(EmployeeModel $employee, int $id): EmployeeRetentionRequest
    {
        return EmployeeRetentionRequest::query()
            ->with(['operationsManager', 'approvedSetting'])
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_EMPLOYEE_FILED)
            ->whereKey($id)
            ->firstOrFail();
    }

    private function payload(EmployeeRetentionRequest $request, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'deduction_amount' => (float) $request->deduction_amount,
            'retention_type' => $request->retention_type,
            'deduction_start_date' => optional($request->deduction_start_date)->format('Y-m-d'),
            'deduction_frequency' => $request->deduction_frequency,
            'deduction_frequency_label' => app(\App\Services\RetentionScheduleCalculator::class)->label($request->deduction_frequency),
            'deduction_end_date' => optional($request->deduction_end_date)->format('Y-m-d'),
            'operations_manager' => $request->operations_manager_snapshot ?: $request->operationsManager?->full_name,
            'status' => $request->status,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
        ];

        if ($withDetails) {
            $payload['purpose'] = $request->purpose;
            $payload['payroll_setting_status'] = $request->approvedSetting?->status;
            $payload['operations_manager_status'] = $request->operations_manager_status;
            $payload['rejection_reason'] = $request->operations_manager_rejection_reason;
        }

        return $payload;
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id) && ($employee = EmployeeModel::query()->find($user->employee_id))) {
            return $employee;
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null]) as $accountName) {
            if ($employee = EmployeeModel::query()->where('accname', $accountName)->first()) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }
}
