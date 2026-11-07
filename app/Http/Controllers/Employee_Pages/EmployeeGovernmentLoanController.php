<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\GovernmentLoan;
use App\Models\GovernmentLoanAgency;
use App\Models\GovernmentLoanAttachment;
use App\Services\GovernmentLoanAttachmentService;
use App\Services\GovernmentLoanFilingService;
use App\Services\GovernmentLoanQueryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\CarbonImmutable;

final class EmployeeGovernmentLoanController extends Controller
{
    public function __construct(
        private readonly GovernmentLoanFilingService $filing,
        private readonly GovernmentLoanQueryService $query,
        private readonly GovernmentLoanAttachmentService $attachments,
    ) {}

    public function index(): View
    {
        return view('pages.employee_page.filling.government_loan.index', [
            'agencies' => GovernmentLoanAgency::query()->with(['loanTypes' => fn ($q) => $q->where('active', true)->orderBy('display_order')])->where('active', true)->orderBy('display_order')->get(),
            'applicationDate' => CarbonImmutable::now(config('app.timezone', 'Asia/Manila'))->toDateString(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $status = $request->validate(['status' => ['nullable', 'string', 'max:40']])['status'] ?? null;
        $rows = GovernmentLoan::query()->with(['agency', 'loanType', 'departmentApprover'])->where('employee_id', $employee->id)
            ->when($status && $status !== 'all', fn ($q) => $q->where('status', $status))->latest('id')->get();
        return response()->json(['status' => true, 'data' => $rows->map(fn ($loan) => $this->query->payload($loan))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'government_loan_agency_id' => ['required', 'integer', 'exists:government_loan_agencies,id'],
            'government_loan_type_id' => ['required', 'integer', 'exists:government_loan_types,id'],
            'application_date' => ['required', 'date_format:Y-m-d'],
            'requested_principal' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            // Legacy department-routing input intentionally disabled. Keep this
            // commented for future restoration if the workflow is reintroduced:
            // 'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'attachment' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'attachment.required' => 'Supporting document is required.',
        ]);
        $loan = $this->filing->file($this->currentEmployee(), $validated, $request->file('attachment'), Auth::id());
        // Legacy response retained for future restoration:
        // 'message' => 'Government Loan request submitted for Department approval.',
        return response()->json(['status' => true, 'message' => 'Government Loan request submitted to HR/Admin for approval.', 'data' => $this->query->payload($loan, true)]);
    }

    public function show(int $id): JsonResponse
    {
        $loan = GovernmentLoan::query()->where('employee_id', $this->currentEmployee()->id)->findOrFail($id);
        return response()->json(['status' => true, 'data' => $this->query->payload($loan, true)]);
    }

    public function attachment(int $loanId, int $attachmentId)
    {
        $loan = GovernmentLoan::query()->where('employee_id', $this->currentEmployee()->id)->findOrFail($loanId);
        $attachment = GovernmentLoanAttachment::query()->where('government_loan_id', $loan->id)->findOrFail($attachmentId);
        return $this->attachments->download($attachment);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user(); abort_unless($user, 401);
        $employee = $user->employee_id ? EmployeeModel::query()->find($user->employee_id) : null;
        abort_unless($employee, 403, 'Authenticated user is not linked to an employee record.');
        return $employee;
    }
}
