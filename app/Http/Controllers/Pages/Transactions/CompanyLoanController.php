<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\CompanyLoanRequest;
use App\Models\DeductionModel;
use App\Models\EmLoanModel;
use App\Models\EmLoanScheduleModel;
use App\Services\System\ActivityLogger;
use App\Services\CashAdvanceCanonicalScheduleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyLoanController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly CashAdvanceCanonicalScheduleService $canonicalSchedule,
    )
    {
    }

    public function index(): RedirectResponse
    {
        return redirect()->route('transaction.loan.index');
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:all,pending,approved,rejected'],
        ]);

        $query = CompanyLoanRequest::query()
            ->with(['employee:id,ecode,fname,mname,lname', 'deduction:id,name', 'departmentApprover'])
            ->when(($validated['status'] ?? 'pending') === 'pending', fn ($query) => $this->whereReadyForHrReview($query))
            ->when(($validated['status'] ?? 'pending') === 'approved', fn ($query) => $query->where('status', 'approved'))
            ->when(($validated['status'] ?? 'pending') === 'rejected', fn ($query) => $query->where('status', 'rejected'));

        if (($validated['status'] ?? 'pending') === 'all') {
            $query->where(function ($all) {
                $all->whereIn('status', ['approved', 'rejected'])
                    ->orWhere(fn ($pending) => $this->whereReadyForHrReview($pending));
            });
        }

        $rows = $query->latest('id')->get()
            ->map(function (CompanyLoanRequest $loan): array {
                $employee = $loan->employee;

                return [
                    'id' => (int) $loan->id,
                    'employee_id' => (int) $loan->employee_id,
                    'employee_code' => $employee?->ecode ?? '',
                    'employee_name' => $employee
                        ? trim($employee->lname . ', ' . $employee->fname . ' ' . ($employee->mname ?? ''))
                        : 'Unknown employee',
                    'requested_amount' => (float) $loan->requested_amount,
                    'requested_term_months' => (int) $loan->requested_term_months,
                    'purpose' => $loan->purpose,
                    'authorized_for_deduction' => (bool) $loan->authorized_for_deduction,
                    'authorized_at' => optional($loan->authorized_at)->format('M d, Y h:i A'),
                    'department_approval_status' => $loan->department_approval_status,
                    'department_approver_name' => $loan->departmentApprover?->full_name,
                    'department_approval_remarks' => $loan->department_approval_remarks,
                    'status' => $loan->status,
                    'requested_at' => optional($loan->created_at)->format('M d, Y h:i A'),
                    'approved_amount' => $loan->approved_amount !== null ? (float) $loan->approved_amount : null,
                    'approved_term_months' => $loan->approved_term_months,
                    'deduction_id' => $loan->deduction_id,
                    'deduction_name' => $loan->deduction?->name,
                    'monthly_amortization' => $loan->monthly_amortization !== null ? (float) $loan->monthly_amortization : null,
                    'coverage_type' => $loan->coverage_type,
                    'selected_periods' => $loan->selected_periods ?? [],
                    'start_month' => $loan->start_month,
                    'emloan_id' => $loan->emloan_id,
                    'rejected_reason' => $loan->rejected_reason,
                    'remarks' => $loan->remarks,
                ];
            });

        return response()->json(['status' => true, 'data' => $rows]);
    }

    private function whereReadyForHrReview($query)
    {
        return $query->where('status', 'pending')
            ->where(fn ($stage) => $stage->where('department_approval_status', 'approved')->orWhereNull('department_approval_status'));
    }

    public function deductions(): JsonResponse
    {
        $rows = DeductionModel::query()->select('id', 'name')->orderBy('name')->get();
        $default = $rows->first(fn ($row) => strtolower(trim((string) $row->name)) === 'company loans');

        return response()->json([
            'status' => true,
            'default_id' => $default?->id,
            'data' => $rows,
        ]);
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()->findOrFail($id);
        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'gt:0'],
            'approved_term_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'coverage_type' => ['required', 'in:cutoff,weekly'],
            'selected_periods' => ['required', 'array', 'min:1'],
            'selected_periods.*' => ['required', 'integer', 'between:1,4'],
            'start_month' => ['required', 'date_format:Y-m'],
        ]);

        if ((float) $validated['approved_amount'] > (float) $loan->requested_amount) {
            return response()->json(['message' => 'Approved amount cannot exceed the amount requested.'], 422);
        }

        $displayPeriods = array_values(array_unique(array_map('intval', $validated['selected_periods'])));
        sort($displayPeriods);
        $canonicalPeriods = $validated['coverage_type'] === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $displayPeriods)
            : $displayPeriods;
        $manualStart = $this->canonicalSchedule->resolveManualStart(
            $validated['coverage_type'],
            ['start_month' => $validated['start_month'], 'start_pay_period' => $displayPeriods[0]],
            $canonicalPeriods,
        );
        $plan = $this->canonicalSchedule->calculate(
            (int) $loan->employee_id,
            round((float) $validated['approved_amount'], 2),
            $validated['coverage_type'],
            $canonicalPeriods,
            (int) $validated['approved_term_months'],
            now(),
            $manualStart,
            true,
        );

        return response()->json(['status' => true, 'data' => [
            'start' => $plan['start'],
            'end' => $plan['end'],
            'installment_count' => $plan['installments'],
            'regular_amortization' => $plan['regular_amortization'],
            'final_amortization' => $plan['final_amortization'],
            'monthly_amortization' => round((float) $validated['approved_amount'] / (int) $validated['approved_term_months'], 2),
            'occurrences' => $plan['occurrences'],
        ]]);
    }

    public function termOptions(Request $request, int $id): JsonResponse
    {
        $loan = CompanyLoanRequest::query()->findOrFail($id);
        $validated = $request->validate([
            'coverage_type' => ['required', 'in:cutoff,weekly'],
            'selected_periods' => ['required', 'array', 'min:1'],
            'selected_periods.*' => ['required', 'integer', 'between:1,4'],
        ]);
        $displayPeriods = array_values(array_unique(array_map('intval', $validated['selected_periods'])));
        sort($displayPeriods);
        $canonicalPeriods = $validated['coverage_type'] === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $displayPeriods)
            : $displayPeriods;

        return response()->json(['status' => true, 'data' => $this->canonicalSchedule->payableTermOptions(
            (int) $loan->employee_id,
            $validated['coverage_type'],
            $canonicalPeriods,
            now(),
        )]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'approved_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'approved_term_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'monthly_amortization' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'coverage_type' => ['required', 'in:cutoff,weekly'],
            'selected_periods' => ['required', 'array', 'min:1'],
            'selected_periods.*' => ['required', 'integer', 'between:1,4'],
            'start_month' => ['required', 'date_format:Y-m'],
            'remarks' => ['nullable', 'string', 'max:4000'],
        ]);

        $selectedPeriods = array_values(array_unique(array_map('intval', $validated['selected_periods'])));
        sort($selectedPeriods);
        $allowedPeriods = $validated['coverage_type'] === 'weekly' ? [1, 2, 3, 4] : [1, 2];
        if ($selectedPeriods === [] || array_diff($selectedPeriods, $allowedPeriods) !== []) {
            throw ValidationException::withMessages([
                'selected_periods' => $validated['coverage_type'] === 'weekly'
                    ? 'Select one or more weekly deduction periods.'
                    : 'Select the 15th and/or 30th Cut-off.',
            ]);
        }

        $startMonth = Carbon::createFromFormat('Y-m', $validated['start_month'])->startOfMonth();
        if ($startMonth->lt(now()->startOfMonth())) {
            throw ValidationException::withMessages([
                'start_month' => 'The first deduction month cannot be earlier than the current month.',
            ]);
        }

        $approvedAmount = round((float) $validated['approved_amount'], 2);
        $monthlyAmortization = round($approvedAmount / (int) $validated['approved_term_months'], 2);
        $termMonths = (int) $validated['approved_term_months'];

        $coverageType = $validated['coverage_type'];
        $storagePeriods = $coverageType === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $selectedPeriods)
            : $selectedPeriods;
        $loanPeriod = $coverageType === 'weekly'
            ? $storagePeriods[0]
            : (count($selectedPeriods) === 2 ? 3 : $selectedPeriods[0]);
        $manualStart = $this->canonicalSchedule->resolveManualStart(
            $coverageType,
            ['start_month' => $validated['start_month'], 'start_pay_period' => $selectedPeriods[0]],
            $storagePeriods,
        );
        $plan = $this->canonicalSchedule->calculate(
            (int) CompanyLoanRequest::query()->whereKey($id)->value('employee_id'),
            $approvedAmount,
            $coverageType,
            $storagePeriods,
            $termMonths,
            now(),
            $manualStart,
            true,
        );
        $start = Carbon::create((int) $plan['start']['year'], (int) $plan['start']['month'], 1);
        $end = Carbon::create((int) $plan['end']['year'], (int) $plan['end']['month'], 1);
        $payrollLoan = DB::transaction(function () use (
            $id,
            $validated,
            $selectedPeriods,
            $storagePeriods,
            $loanPeriod,
            $start,
            $end,
            $termMonths,
            $approvedAmount,
            $monthlyAmortization,
            $coverageType,
            $plan,
        ): EmLoanModel {
            $requestRow = CompanyLoanRequest::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($requestRow->status !== 'pending'
                || ! in_array($requestRow->department_approval_status, ['approved', null], true)
                || $requestRow->emloan_id !== null) {
                throw ValidationException::withMessages(['request' => 'This Company Loan request has already been decided.']);
            }
            if ($approvedAmount > (float) $requestRow->requested_amount) {
                throw ValidationException::withMessages(['approved_amount' => 'Approved amount cannot exceed the amount requested.']);
            }
            if (! $requestRow->authorized_for_deduction) {
                throw ValidationException::withMessages(['request' => 'The employee has not authorized payroll deduction for this request.']);
            }

            $loan = EmLoanModel::query()->create([
                'employee' => (int) $requestRow->employee_id,
                'deduction' => (int) $validated['deduction_id'],
                'loanamt' => $approvedAmount,
                'amortization' => $monthlyAmortization,
                'nomnth' => $termMonths,
                'smnth' => $start->format('Y-m'),
                'emnth' => $end->format('Y-m'),
                'ldate' => now()->toDateString(),
                'lperiod' => $loanPeriod,
                'loanstatus' => 1,
            ]);

            foreach ($plan['occurrences'] as $index => $occurrence) {
                $installment = $index === count($plan['occurrences']) - 1
                    ? (float) $plan['final_amortization']
                    : (float) $plan['regular_amortization'];
                EmLoanScheduleModel::query()->create([
                    'emloan' => (int) $loan->id,
                    'lperiod' => (int) ($occurrence['payroll_period'] ?? $occurrence['display_period']),
                    'lmnth' => (int) $occurrence['month'],
                    'lyr' => (int) $occurrence['year'],
                    'amortization' => $installment,
                ]);
            }

            $requestRow->update([
                'status' => 'approved',
                'approved_amount' => $approvedAmount,
                'approved_term_months' => $termMonths,
                'deduction_id' => (int) $validated['deduction_id'],
                'monthly_amortization' => $monthlyAmortization,
                'coverage_type' => $coverageType,
                'selected_periods' => $selectedPeriods,
                'start_month' => $start->format('Y-m'),
                'emloan_id' => (int) $loan->id,
                'approved_by_user_id' => Auth::id(),
                'approved_at' => now(),
                'remarks' => isset($validated['remarks']) ? trim($validated['remarks']) : null,
            ]);

            app(ActivityLogger::class)->write(
                moduleKey: 'company_loan',
                actionKey: 'approve',
                activity: sprintf(
                    'Approved company loan request: request_id=%d; payroll_loan_id=%d; employee_id=%d; amount=%s; term_months=%d; deduction_id=%d; monthly_amortization=%s.',
                    (int) $requestRow->id,
                    (int) $loan->id,
                    (int) $requestRow->employee_id,
                    number_format($approvedAmount, 2, '.', ''),
                    $termMonths,
                    (int) $validated['deduction_id'],
                    number_format($monthlyAmortization, 2, '.', ''),
                ),
                employeeId: (int) $requestRow->employee_id,
            );

            return $loan;
        });

        return response()->json([
            'status' => true,
            'message' => 'Company Loan approved and added to the payroll loan schedule.',
            'data' => ['emloan_id' => (int) $payrollLoan->id],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:4000'],
        ]);

        DB::transaction(function () use ($id, $validated): void {
            $requestRow = CompanyLoanRequest::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($requestRow->status !== 'pending'
                || ! in_array($requestRow->department_approval_status, ['approved', null], true)
                || $requestRow->emloan_id !== null) {
                throw ValidationException::withMessages(['request' => 'This Company Loan request has already been decided.']);
            }

            $reason = trim($validated['rejected_reason']);
            $requestRow->update([
                'status' => 'rejected',
                'rejected_by_user_id' => Auth::id(),
                'rejected_at' => now(),
                'rejected_reason' => $reason,
            ]);

            $this->activityLogger->write(
                moduleKey: 'company_loan',
                actionKey: 'reject',
                activity: sprintf('Rejected company loan request: request_id=%d; employee_id=%d; reason=%s.', (int) $requestRow->id, (int) $requestRow->employee_id, $reason),
                employeeId: (int) $requestRow->employee_id,
            );
        });

        return response()->json(['status' => true, 'message' => 'Company Loan request disapproved.']);
    }
}
