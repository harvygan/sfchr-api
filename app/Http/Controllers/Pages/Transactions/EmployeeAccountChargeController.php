<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\EmLoanModel;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeChargeAuthorizationHistory;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeChargeCategory;
use App\Services\CashAdvanceAdditionalDeductionService;
use App\Services\GeneralChargeAtdPrintService;
use App\Support\OrganizationFilterOptions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeAccountChargeController extends Controller
{
    public function __construct(
        private readonly CashAdvanceAdditionalDeductionService $additionalDeductionService
    )
    {
        $this->middleware('permission:transaction employee account charges view');
    }

    public function index(): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('report.account_charges.index');
    }

    public function reportIndex(): View
    {
        return view('pages.report.account_charges', [
            ...OrganizationFilterOptions::viewData(),
            'categories' => EmployeeChargeCategory::query()->orderBy('sort_order')->orderBy('label')->get(),
        ]);
    }

    /** The existing Employee Records -> Account Charges page is the V2 workflow + financial report. */
    public function reportList(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'string', 'max:60'],
            'date_from' => ['nullable', 'date'], 'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'department_status' => ['nullable', 'string', 'max:30'], 'employee_status' => ['nullable', 'string', 'max:40'],
            'financial_status' => ['nullable', 'string', 'max:30'],
            ...OrganizationFilterOptions::rules(),
        ]);
        $term = trim((string) ($filters['search'] ?? ''));
        $rows = OrganizationFilterOptions::applyToEmployeeRelation(
            $this->generalChargeReportQuery(),
            $filters,
        )
            ->with(['employee.department', 'employee.branchDetail', 'filedBy', 'decisionUser', 'cancelledBy', 'departmentApprover', 'accountCharge.schedules', 'accountCharge.deductions.schedule', 'histories.actorUser'])
            ->when(filled($filters['category'] ?? null) && $filters['category'] !== 'all', fn ($query) => $query->where('category', $filters['category']))
            ->when(filled($filters['date_from'] ?? null), fn ($query) => $query->whereDate('filed_at', '>=', $filters['date_from']))
            ->when(filled($filters['date_to'] ?? null), fn ($query) => $query->whereDate('filed_at', '<=', $filters['date_to']))
            ->when(filled($filters['employee_status'] ?? null) && $filters['employee_status'] !== 'all', function ($query) use ($filters) {
                $status = $filters['employee_status'];
                if ($status === 'pending') $query->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION)->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING);
                else $query->where('status', $status);
            })
            ->when(filled($filters['department_status'] ?? null) && $filters['department_status'] !== 'all', function ($query) use ($filters) {
                $status = $filters['department_status'];
                if ($status === 'approved') $query->where(fn ($q) => $q->where('department_approval_status', 'approved')->orWhere(fn ($legacy) => $legacy->whereNull('department_approval_status')->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION)));
                else $query->where('department_approval_status', $status);
            })
            ->when($term !== '', fn ($query) => $query->where(fn ($q) => $q->where('reference_no', 'like', "%{$term}%")->orWhereHas('employee', fn ($employee) => $employee
                ->where('ecode', 'like', "%{$term}%")->orWhere('fname', 'like', "%{$term}%")->orWhere('mname', 'like', "%{$term}%")->orWhere('lname', 'like', "%{$term}%"))))
            ->orderByDesc('filed_at')->orderByDesc('id')->limit(1000)->get()
            ->filter(fn ($row) => ! filled($filters['financial_status'] ?? null) || $filters['financial_status'] === 'all' || ($row->accountCharge?->status ?? 'not_activated') === $filters['financial_status'])
            ->map(fn ($row) => $this->authorizationReportPayload($row))->values();
        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function reportShow(int $id): JsonResponse
    {
        $request = $this->generalChargeReportQuery()->with([
            'employee.department', 'employee.branchDetail', 'filedBy', 'decisionUser', 'cancelledBy', 'departmentApprover',
            'departmentApproverEmployee', 'departmentActionUser', 'accountCharge.schedules', 'accountCharge.deductions.schedule',
            'accountCharge.histories.actorUser', 'histories.actorUser',
        ])->findOrFail($id);
        return response()->json(['status' => true, 'data' => $this->authorizationReportPayload($request, true)]);
    }

    public function reportPrint(int $id, GeneralChargeAtdPrintService $printService): View
    {
        $request = $this->generalChargeReportQuery()
            ->with(['employee.department', 'employee.position', 'filedBy', 'departmentApprover', 'accountCharge.schedules'])
            ->findOrFail($id);
        return view('pages.report.account_charge_atd_print', $printService->build($request));
    }

    /**
     * This report is the General Account Charge workflow view, not a second
     * Cash Advance ledger. Pending requests have no linked charge yet; once
     * activated, only the General Charge source is valid here.
     */
    private function generalChargeReportQuery(): Builder
    {
        return EmployeeChargeAuthorizationRequest::query()->where(function (Builder $query): void {
            $query->whereNull('employee_account_charge_id')
                ->orWhereHas('accountCharge', fn (Builder $charge) => $charge->where('source_type', EmployeeAccountCharge::SOURCE_GENERAL_CHARGE));
        });
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'source_type' => ['nullable', 'string', 'max:50'],
            'employee' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $keyword = trim((string) ($validated['employee'] ?? ''));
        $dateFrom = $validated['date_from'] ?? now()->subMonth()->toDateString();
        $dateTo = $validated['date_to'] ?? now()->toDateString();

        $charges = EmployeeAccountCharge::query()
            ->with(['employee', 'deduction', 'schedules', 'additionalDeductionRequests'])
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->when(!empty($validated['source_type']) && !in_array($validated['source_type'], ['all', EmployeeAccountCharge::SOURCE_LOAN], true), function ($query) use ($validated) {
                $query->where('source_type', $validated['source_type']);
            })
            ->when(($validated['source_type'] ?? 'all') === EmployeeAccountCharge::SOURCE_LOAN, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->whereHas('employee', function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('ecode', 'like', "%{$keyword}%")
                        ->orWhere('fname', 'like', "%{$keyword}%")
                        ->orWhere('mname', 'like', "%{$keyword}%")
                        ->orWhere('lname', 'like', "%{$keyword}%");
                });
            })
            ->orderByDesc('id')
            ->get()
            ->map(fn (EmployeeAccountCharge $charge) => $this->payload($charge));

        $loans = in_array($validated['source_type'] ?? 'all', ['all', EmployeeAccountCharge::SOURCE_LOAN], true)
            ? $this->loanRows($validated, $keyword, $dateFrom, $dateTo)
            : collect();

        // $charges remains an Eloquent collection after map(), while loan
        // rows are plain arrays. Eloquent's merge() expects model instances
        // and calls getKey() on each value, so merge both payload lists using
        // the base Support collection instead.
        $rows = collect($charges->all())->merge($loans)->values();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()
            ->with(['employee', 'deduction', 'schedules', 'deductions', 'histories.actorUser', 'additionalDeductionRequests'])
            ->find($id);

        if (!$charge) {
            return response()->json([
                'status' => false,
                'message' => 'Employee account charge not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->payload($charge, true),
        ]);
    }

    public function showLoan(int $id): JsonResponse
    {
        $loan = EmLoanModel::query()
            ->with(['employeeDetail:id,ecode,fname,mname,lname', 'deductionDetail:id,name'])
            ->find($id);

        if (!$loan) {
            return response()->json([
                'status' => false,
                'message' => 'Loan account charge not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data' => $this->loanPayload($loan, true),
        ]);
    }

    public function history(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()
            ->with('histories.actorUser')
            ->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $charge->histories->map(fn ($history) => [
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    public function schedules(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()->with('schedules')->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $charge->schedules->map(fn ($schedule) => [
                'period' => $schedule->scheduled_deduction_date ? $schedule->scheduled_deduction_date->format('Y-m-d') : ($schedule->payroll_period ? sprintf('%04d-%02d / %d', (int) $schedule->payroll_year, (int) $schedule->payroll_month, (int) $schedule->payroll_period) : ''),
                'scheduled_amount' => (float) $schedule->scheduled_amount,
                'deducted_amount' => (float) $schedule->deducted_amount,
                'remaining_after' => (float) $schedule->remaining_after,
                'status' => $schedule->status,
                'due_date' => optional($schedule->due_date)->format('Y-m-d'),
            ])->values(),
        ]);
    }

    public function deductions(int $id): JsonResponse
    {
        $charge = EmployeeAccountCharge::query()->with('deductions.schedule')->findOrFail($id);

        return response()->json([
            'status' => true,
            'data' => $charge->deductions->map(fn ($deduction) => [
                'period' => $deduction->payroll_period ? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period) : '',
                'amount' => (float) $deduction->amount,
                'status' => $deduction->status,
                'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
                'reversed_at' => optional($deduction->reversed_at)->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    private function authorizationReportPayload(EmployeeChargeAuthorizationRequest $request, bool $withDetails = false): array
    {
        $employee = $request->employee;
        $charge = $request->accountCharge;
        $terms = $request->frozen_terms ?? [];
        $schedule = $charge?->schedules?->sortBy('installment_sequence')->map(fn ($row) => [
            'installment' => (int) $row->installment_sequence, 'period' => $row->payrollCutoffLabel(),
            'amount' => (string) $row->scheduled_amount, 'deducted' => (string) $row->deducted_amount,
            'remaining_after' => (string) $row->remaining_after, 'status' => $row->status,
        ])->values()->all();
        if (! $schedule) $schedule = array_map(static fn (array $row): array => [
            'installment' => (int) (($row['installment'] ?? 0) ?: 0), 'period' => (string) ($row['label'] ?? ''),
            'amount' => (string) ($row['amount'] ?? '0.00'), 'deducted' => '0.00', 'remaining_after' => '', 'status' => 'scheduled',
        ], $terms['schedule'] ?? []);
        $frequency = (string) ($terms['frequency'] ?? $request->frequency);
        $departmentStatus = $request->departmentApprovalStatus();
        $employeeAuthorization = match ($request->status) {
            EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT => 'not_yet_actionable',
            EmployeeChargeAuthorizationRequest::STATUS_PENDING => 'pending_employee_authorization',
            EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED => 'authorized',
            EmployeeChargeAuthorizationRequest::STATUS_DECLINED => 'declined',
            EmployeeChargeAuthorizationRequest::STATUS_REJECTED => 'department_rejected',
            EmployeeChargeAuthorizationRequest::STATUS_CANCELLED => 'cancelled',
            EmployeeChargeAuthorizationRequest::STATUS_COMPLETED => 'completed',
            default => (string) $request->status,
        };
        $payload = [
            'id' => (int) $request->id, 'reference_no' => $request->reference_no,
            'employee_id' => (int) $request->employee_id, 'employee_code' => $employee?->ecode ?? '',
            'employee_name' => $employee?->full_name ?? '', 'company' => $employee?->branchDetail?->name ?? '',
            'department' => $employee?->department?->name ?? '', 'category' => $request->category,
            'category_label' => $request->categoryLabel(), 'description' => $request->description,
            'total_charge' => (string) ($charge?->original_amount ?? $request->total_amount),
            'number_of_installments' => (int) ($request->number_of_installments ?: count($schedule)),
            'frequency' => $frequency,
            'frequency_label' => $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? 'Weekly Cut-off' : 'Regular Cut-off',
            'department_approval_status' => $departmentStatus,
            'employee_authorization_status' => $employeeAuthorization,
            'paid_amount' => $charge ? (string) $charge->paid_amount : null,
            'remaining_balance' => $charge ? (string) $charge->remaining_balance : null,
            'financial_status' => $charge?->status ?? 'not_activated',
            'status' => $request->status,
            'filed_at' => optional($request->filed_at)->format('Y-m-d H:i'),
            'filed_by' => $request->filedBy?->fullname ?? $request->filedBy?->username ?? '',
            'department_approver' => $request->department_approver_snapshot['name'] ?? $request->departmentApprover?->full_name ?? '',
            'department_decided_at' => optional($request->department_decided_at)->format('Y-m-d H:i'),
            'employee_decided_at' => optional($request->employee_decided_at)->format('Y-m-d H:i'),
            'installment_amount' => $request->installment_amount === null ? null : (string) $request->installment_amount,
            'can_print' => true,
        ];
        if (! $withDetails) return $payload;

        $payload['account_charge_id'] = $charge ? (int) $charge->id : null;
        $payload['employee_decision_user'] = $request->decisionUser?->fullname ?? $request->decisionUser?->username ?? '';
        $payload['department_action_user'] = $request->departmentActionUser?->fullname ?? $request->departmentActionUser?->username ?? '';
        $payload['department_action_ip'] = $request->department_action_ip;
        $payload['employee_decision_ip'] = $request->employee_decision_ip;

        $payload['incident_date'] = optional($request->incident_date)->toDateString();
        $payload['filing_remarks'] = $request->filing_remarks;
        $payload['department_approval_remarks'] = $request->department_approval_remarks;
        $payload['department_approved_by'] = $request->departmentApproverEmployee?->full_name ?? '';
        $payload['department_action_user'] = $request->departmentActionUser?->fullname ?? $request->departmentActionUser?->username ?? '';
        $payload['employee_decision'] = $request->employee_decision;
        $payload['employee_remarks'] = $request->employee_remarks;
        $payload['employee_decision_ip'] = $request->employee_decision_ip;
        $payload['authorization_statement_version'] = $request->authorization_statement_version;
        $payload['authorization_statement'] = $request->authorization_statement ?: EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT;
        $payload['cancelled_by'] = $request->cancelledBy?->fullname ?? $request->cancelledBy?->username ?? '';
        $payload['cancelled_at'] = optional($request->cancelled_at)->format('Y-m-d H:i');
        $payload['cancelled_reason'] = $request->cancelled_reason;
        $payload['schedule'] = $schedule;
        $payload['deductions'] = $charge?->deductions?->map(fn ($deduction) => [
            'period' => $deduction->schedule?->payrollCutoffLabel() ?? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
            'amount' => (string) $deduction->amount, 'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i'), 'reversed_at' => optional($deduction->reversed_at)->format('Y-m-d H:i'),
        ])->values() ?? [];
        $payload['histories'] = $request->histories->map(fn (EmployeeChargeAuthorizationHistory $row) => [
            'event' => $row->event, 'status' => $row->new_status, 'stage' => $row->new_stage,
            'created_at' => optional($row->created_at)->format('Y-m-d H:i'), 'remarks' => $row->remarks,
            'actor' => $row->actorUser?->fullname ?? $row->actorUser?->username ?? '',
        ])->values();
        $payload['charge_histories'] = $charge?->histories?->map(fn ($row) => [
            'event' => $row->action, 'created_at' => optional($row->created_at)->format('Y-m-d H:i'),
            'remarks' => $row->description, 'actor' => $row->actorUser?->fullname ?? $row->actorUser?->username ?? '',
        ])->values() ?? [];
        return $payload;
    }

    private function payload(EmployeeAccountCharge $charge, bool $withDetails = false): array
    {
        $employee = $charge->employee;
        $projectedSchedules = $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE
            ? $this->additionalDeductionService->projectedScheduleRows($charge)
            : $charge->schedules;
        $projectedCompletion = $charge->source_type === EmployeeAccountCharge::SOURCE_CASH_ADVANCE
            ? $this->additionalDeductionService->projectedCompletionLabel($charge)
            : ($charge->schedule_mode === 'canonical_cutoff'
                ? $charge->endCutoffLabel()
                : optional($charge->schedules->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->sortByDesc('scheduled_deduction_date')->first()?->scheduled_deduction_date)->format('Y-m-d'));

        $payload = [
            'id' => (int) $charge->id,
            'record_type' => 'account_charge',
            'employee_id' => (int) $charge->employee_id,
            'employee_code' => $employee?->ecode ?? '',
            'employee_name' => $employee?->full_name ?? '',
            'source_type' => $charge->source_type,
            'source_id' => (int) ($charge->source_id ?? 0),
            'deduction_name' => $charge->deduction?->name ?? '',
            'approved_amount' => (float) $charge->approved_amount,
            'paid_amount' => (float) $charge->paid_amount,
            'remaining_balance' => (float) $charge->remaining_balance,
            'deduction_per_payroll' => (float) $charge->deduction_per_payroll,
            'additional_recurring_deduction' => (float) ($charge->additional_recurring_deduction ?? 0),
            'carryover_amount' => (float) ($charge->carryover_amount ?? 0),
            'successful_deduction_count' => (int) ($charge->successful_deduction_count ?? 0),
            'skipped_payroll_count' => (int) ($charge->skipped_payroll_count ?? 0),
            'effective_recurring_deduction' => round((float) $charge->deduction_per_payroll + (float) ($charge->additional_recurring_deduction ?? 0), 2),
            'additional_deduction_effective_date' => optional($charge->additional_deduction_effective_date)->format('Y-m-d'),
            'projected_remaining_payment_count' => $projectedSchedules->whereNull('payroll_run_key')->whereIn('status', ['pending', 'partial'])->count(),
            'projected_completion_date' => $projectedCompletion,
            'start_deduction_date' => optional($charge->start_deduction_date)->format('Y-m-d'),
            'status' => $charge->status,
            'start_period' => $charge->schedule_mode === 'canonical_cutoff'
                ? $charge->startCutoffLabel()
                : (optional($charge->start_deduction_date)->format('Y-m-d') ?: ($charge->start_year ? sprintf('%04d-%02d / %d', (int) $charge->start_year, (int) $charge->start_month, (int) $charge->start_pay_period) : '')),
            'end_period' => $charge->schedule_mode === 'canonical_cutoff'
                ? $charge->endCutoffLabel()
                : (optional($charge->schedules->sortByDesc('scheduled_deduction_date')->first()?->scheduled_deduction_date)->format('Y-m-d') ?: ($charge->end_year ? sprintf('%04d-%02d / %d', (int) $charge->end_year, (int) $charge->end_month, (int) $charge->end_pay_period) : '')),
            'deduction_interval_days' => (int) ($charge->deduction_interval_days ?? 0),
            'deduction_frequency' => $charge->resolvedDeductionFrequency(),
            'deduction_frequency_label' => $charge->deductionFrequencyLabel(),
            'start_deduction_date' => optional($charge->start_deduction_date)->format('Y-m-d'),
            'additional_recurring_deduction' => (float) ($charge->additional_recurring_deduction ?? 0),
            'carryover_amount' => (float) ($charge->carryover_amount ?? 0),
            'successful_deduction_count' => (int) ($charge->successful_deduction_count ?? 0),
            'skipped_payroll_count' => (int) ($charge->skipped_payroll_count ?? 0),
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedules'] = $projectedSchedules->map(fn ($schedule) => [
            'period' => $schedule->payrollCutoffLabel(),
            'scheduled_date' => optional($schedule->scheduled_deduction_date)->format('Y-m-d'),
            'payroll_cutoff_label' => $schedule->payrollCutoffLabel(),
            'installment_sequence' => $schedule->displayInstallmentSequence(),
            'scheduled_amount' => (float) $schedule->scheduled_amount,
            'base_amount' => (float) $schedule->scheduled_amount,
            'additional_amount' => (float) ($schedule->projected_additional_amount ?? 0),
            'projected_total' => (float) (($schedule->projected_total_amount ?? 0) ?: ((float) $schedule->scheduled_amount + (float) ($schedule->projected_additional_amount ?? 0))),
            'deducted_amount' => (float) $schedule->deducted_amount,
            'remaining_after' => (float) $schedule->remaining_after,
            'status' => $schedule->status,
            'due_date' => optional($schedule->due_date)->format('Y-m-d'),
        ])->values();

        $payload['deductions'] = $charge->deductions->map(fn ($deduction) => [
            'period' => $deduction->payroll_period ? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period) : '',
            'scheduled_date' => optional($deduction->schedule?->scheduled_deduction_date)->format('Y-m-d'),
            'coverage' => trim(($deduction->payroll_coverage_from ?? '') . ' to ' . ($deduction->payroll_coverage_to ?? '')),
            'amount' => (float) $deduction->amount,
            'base_due_amount' => (float) ($deduction->base_due_amount ?? 0),
            'additional_due_amount' => (float) ($deduction->additional_due_amount ?? 0),
            'carryover_amount' => (float) ($deduction->carryover_amount ?? 0),
            'attempted_amount' => (float) ($deduction->attempted_amount ?? $deduction->amount),
            'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i:s'),
            'reversed_at' => optional($deduction->reversed_at)->format('Y-m-d H:i:s'),
        ])->values();

        $payload['histories'] = $charge->histories->map(fn ($history) => [
            'action' => $history->action,
            'description' => $history->description,
            'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
            'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
        ])->values();

        return $payload;
    }

    private function loanRows(array $filters, string $keyword, string $dateFrom, string $dateTo): Collection
    {
        $rows = DB::table('emloan as l')
            ->join('employee as e', 'e.id', '=', 'l.employee')
            ->join('deduction as d', 'd.id', '=', 'l.deduction')
            ->leftJoin('payrelease as pr', function ($join) {
                $join->on('pr.emid', '=', 'l.employee')
                    ->on('pr.lnid', '=', 'l.id')
                    ->on('pr.payid', '=', 'l.deduction')
                    ->where('pr.paytype', '=', 5);
            })
            ->whereDate('l.ldate', '>=', $dateFrom)
            ->whereDate('l.ldate', '<=', $dateTo)
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($employeeQuery) use ($keyword) {
                    $employeeQuery->where('e.ecode', 'like', "%{$keyword}%")
                        ->orWhere('e.fname', 'like', "%{$keyword}%")
                        ->orWhere('e.mname', 'like', "%{$keyword}%")
                        ->orWhere('e.lname', 'like', "%{$keyword}%");
                });
            })
            ->groupBy(
                'l.id',
                'l.employee',
                'l.deduction',
                'l.loanamt',
                'l.amortization',
                'l.nomnth',
                'l.smnth',
                'l.emnth',
                'l.lperiod',
                'l.loanstatus',
                'e.ecode',
                'e.fname',
                'e.mname',
                'e.lname',
                'd.name'
            )
            ->orderByDesc('l.id')
            ->get([
                'l.id',
                'l.employee as employee_id',
                'l.deduction as deduction_id',
                'l.loanamt',
                'l.amortization',
                'l.nomnth',
                'l.smnth',
                'l.emnth',
                'l.lperiod',
                'l.loanstatus',
                'e.ecode as employee_code',
                'e.fname',
                'e.mname',
                'e.lname',
                'd.name as deduction_name',
                DB::raw('COALESCE(SUM(pr.eeamt), 0) as paid_amount'),
            ])
            ->map(fn ($loan) => $this->loanRowPayload($loan));

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $rows = $rows->where('status', $filters['status'])->values();
        }

        return $rows;
    }

    private function loanRowPayload(object $loan): array
    {
        $approvedAmount = round((float) ($loan->loanamt ?? 0), 2);
        $paidAmount = round((float) ($loan->paid_amount ?? 0), 2);
        $remainingBalance = round(max(0, $approvedAmount - $paidAmount), 2);
        $status = $remainingBalance <= 0
            ? EmployeeAccountCharge::STATUS_FULLY_PAID
            : ((int) ($loan->loanstatus ?? 0) === 1 ? EmployeeAccountCharge::STATUS_ONGOING : EmployeeAccountCharge::STATUS_ACTIVE);

        return [
            'id' => (int) $loan->id,
            'record_type' => 'loan',
            'employee_id' => (int) $loan->employee_id,
            'employee_code' => $loan->employee_code ?? '',
            'employee_name' => $this->employeeName($loan->fname, $loan->mname, $loan->lname),
            'source_type' => EmployeeAccountCharge::SOURCE_LOAN,
            'source_id' => (int) $loan->id,
            'deduction_name' => $loan->deduction_name ?? 'Loan',
            'approved_amount' => $approvedAmount,
            'paid_amount' => $paidAmount,
            'remaining_balance' => $remainingBalance,
            'deduction_per_payroll' => (float) ($loan->amortization ?? 0),
            'status' => $status,
            'start_period' => $loan->smnth ?? '',
            'end_period' => $loan->emnth ?? '',
        ];
    }

    private function loanPayload(EmLoanModel $loan, bool $withDetails = false): array
    {
        $paidByPeriod = $this->loanPaidByPeriod($loan);
        $paidAmount = round((float) $paidByPeriod->sum('amount'), 2);
        $approvedAmount = round((float) ($loan->loanamt ?? 0), 2);
        $remainingBalance = round(max(0, $approvedAmount - $paidAmount), 2);

        $payload = [
            'id' => (int) $loan->id,
            'record_type' => 'loan',
            'employee_id' => (int) $loan->employee,
            'employee_code' => $loan->employeeDetail?->ecode ?? '',
            'employee_name' => $loan->employeeDetail?->full_name ?? '',
            'source_type' => EmployeeAccountCharge::SOURCE_LOAN,
            'source_id' => (int) $loan->id,
            'deduction_name' => $loan->deductionDetail?->name ?? 'Loan',
            'approved_amount' => $approvedAmount,
            'paid_amount' => $paidAmount,
            'remaining_balance' => $remainingBalance,
            'deduction_per_payroll' => (float) ($loan->amortization ?? 0),
            'status' => $remainingBalance <= 0 ? EmployeeAccountCharge::STATUS_FULLY_PAID : ((int) ($loan->loanstatus ?? 0) === 1 ? EmployeeAccountCharge::STATUS_ONGOING : EmployeeAccountCharge::STATUS_ACTIVE),
            'start_period' => $loan->smnth ?? '',
            'end_period' => $loan->emnth ?? '',
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['schedules'] = $this->loanSchedules($loan, $paidByPeriod);
        $payload['deductions'] = $this->loanDeductions($loan);
        $payload['histories'] = [];

        return $payload;
    }

    private function loanPaidByPeriod(EmLoanModel $loan): Collection
    {
        return DB::table('payrelease')
            ->where('emid', (int) $loan->employee)
            ->where('lnid', (int) $loan->id)
            ->where('payid', (int) $loan->deduction)
            ->where('paytype', 5)
            ->groupBy('lyr', 'lmnth', 'payprd')
            ->get([
                'lyr',
                'lmnth',
                'payprd',
                DB::raw('COALESCE(SUM(eeamt), 0) as amount'),
            ])
            ->keyBy(fn ($row) => $this->periodKey((int) $row->lyr, (int) $row->lmnth, (int) $row->payprd));
    }

    private function loanSchedules(EmLoanModel $loan, Collection $paidByPeriod): array
    {
        $runningPaid = 0.0;

        return DB::table('emloansched')
            ->where('emloan', (int) $loan->id)
            ->orderBy('lyr')
            ->orderBy('lmnth')
            ->orderBy('lperiod')
            ->get()
            ->map(function ($schedule) use ($loan, $paidByPeriod, &$runningPaid) {
                $year = (int) $schedule->lyr;
                $month = (int) $schedule->lmnth;
                $period = (int) $schedule->lperiod;
                $deducted = (float) ($paidByPeriod[$this->periodKey($year, $month, $period)]->amount ?? 0);
                $runningPaid += $deducted;

                return [
                    'period' => sprintf('%04d-%02d / %d', $year, $month, $period),
                    'scheduled_amount' => (float) ($schedule->amortization ?? 0),
                    'deducted_amount' => round($deducted, 2),
                    'remaining_after' => round(max(0, (float) ($loan->loanamt ?? 0) - $runningPaid), 2),
                    'status' => $deducted <= 0 ? 'pending' : ($deducted >= (float) ($schedule->amortization ?? 0) ? 'deducted' : 'partial'),
                    'due_date' => '',
                ];
            })
            ->values()
            ->all();
    }

    private function loanDeductions(EmLoanModel $loan): array
    {
        return DB::table('payrelease')
            ->where('emid', (int) $loan->employee)
            ->where('lnid', (int) $loan->id)
            ->where('payid', (int) $loan->deduction)
            ->where('paytype', 5)
            ->groupBy('lyr', 'lmnth', 'payprd')
            ->orderBy('lyr')
            ->orderBy('lmnth')
            ->orderBy('payprd')
            ->get([
                'lyr',
                'lmnth',
                'payprd',
                DB::raw('COALESCE(SUM(eeamt), 0) as amount'),
            ])
            ->map(fn ($deduction) => [
                'period' => sprintf('%04d-%02d / %d', (int) $deduction->lyr, (int) $deduction->lmnth, (int) $deduction->payprd),
                'amount' => (float) $deduction->amount,
                'status' => 'posted',
                'posted_at' => '',
                'reversed_at' => '',
            ])
            ->values()
            ->all();
    }

    private function periodKey(int $year, int $month, int $period): string
    {
        return sprintf('%04d-%02d-%d', $year, $month, $period);
    }

    private function employeeName(?string $firstName, ?string $middleName, ?string $lastName): string
    {
        return trim(collect([$firstName, $middleName, $lastName])->filter()->implode(' '));
    }
}
