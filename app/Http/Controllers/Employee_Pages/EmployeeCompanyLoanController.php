<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\EmployeeModel;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeCompanyLoanController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
    )
    {
        $this->middleware('permission:view employee company loans');
    }

    public function index(): View
    {
        return view('pages.employee_page.filling.company_loans.index', [
            'canFileCompanyLoan' => Auth::user()?->can('employee company loan filing') ?? false,
        ]);
    }

    public function list(): JsonResponse
    {
        $employee = $this->currentEmployee();
        $rows = CompanyLoanRequest::query()
            ->with('departmentApprover')
            ->where('employee_id', $employee->id)
            ->latest('id')
            ->get()
            ->map(fn (CompanyLoanRequest $loan) => [
                'id' => (int) $loan->id,
                'requested_amount' => (float) $loan->requested_amount,
                'requested_term_months' => (int) $loan->requested_term_months,
                'purpose' => $loan->purpose,
                'status' => $loan->status,
                'department_approval_status' => $loan->department_approval_status,
                'department_approver_name' => $loan->departmentApprover?->full_name,
                'requested_at' => optional($loan->created_at)->format('M d, Y h:i A'),
                'approved_amount' => $loan->approved_amount !== null ? (float) $loan->approved_amount : null,
                'approved_term_months' => $loan->approved_term_months,
                'monthly_amortization' => $loan->monthly_amortization !== null ? (float) $loan->monthly_amortization : null,
                'start_month' => $loan->start_month,
                'rejected_reason' => $loan->rejected_reason,
                'remarks' => $loan->remarks,
                'emloan_id' => $loan->emloan_id,
            ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'requested_amount' => ['required', 'numeric', 'min:1', 'max:9999999999.99'],
            'requested_term_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'purpose' => ['required', 'string', 'max:4000'],
            'authorization_confirmed' => ['accepted'],
        ], [
            'authorization_confirmed.accepted' => 'Please authorize the payroll deduction before submitting the request.',
        ]);

        $approverResolution = $this->departmentApproverResolver->resolveOrFail($employee, 'company_loan');
        $departmentApprover = $approverResolution->approver;

        $loan = DB::transaction(function () use ($employee, $validated, $approverResolution, $departmentApprover): CompanyLoanRequest {
            $loan = CompanyLoanRequest::query()->create([
                'employee_id' => (int) $employee->id,
                'requested_amount' => round((float) $validated['requested_amount'], 2),
                'requested_term_months' => (int) $validated['requested_term_months'],
                'purpose' => trim($validated['purpose']),
                'authorized_for_deduction' => true,
                'authorized_at' => now(),
                'status' => 'pending',
                'department_approver_employee_id' => (int) $departmentApprover->id,
                'department_approver_assignment_id' => $approverResolution->assignment?->id,
                'department_approver_source' => $approverResolution->approverType,
                'department_approval_status' => 'pending',
            ]);

            $this->activityLogger->write(
                moduleKey: 'company_loan',
                actionKey: 'create',
                activity: sprintf(
                    'Submitted company loan request: request_id=%d; employee_id=%d; requested_amount=%s; requested_term_months=%d.',
                    (int) $loan->id,
                    (int) $employee->id,
                    number_format((float) $loan->requested_amount, 2, '.', ''),
                    (int) $loan->requested_term_months,
                ),
                employeeId: (int) $employee->id,
            );

            return $loan;
        });

        return response()->json([
            'status' => true,
            'message' => 'Company Loan request submitted to your department approver.',
            'data' => ['id' => (int) $loan->id],
        ], 201);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (! empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);
            if ($employee) {
                return $employee;
            }
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null, $user->fullname ?? null]) as $accountName) {
            $employee = EmployeeModel::query()->where('accname', $accountName)->first();
            if ($employee) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }
}
