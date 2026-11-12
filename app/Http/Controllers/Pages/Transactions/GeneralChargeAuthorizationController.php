<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use Carbon\Carbon;
use App\Http\Controllers\Controller;
use App\Models\EmployeeChargeAuthorizationHistory;
use App\Models\EmployeeChargeAuthorizationAttachment;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeChargeCategory;
use App\Models\EmployeeModel;
use App\Services\GeneralChargeAuthorizationService;
use App\Services\GeneralChargeAttachmentService;
use App\Services\Approval\DepartmentApproverVisibility;
use App\ValueObjects\PayrollCutoff;
use App\ValueObjects\WeeklyPayrollPeriod;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class GeneralChargeAuthorizationController extends Controller
{
    public function __construct(
        private readonly GeneralChargeAuthorizationService $service,
        private readonly GeneralChargeAttachmentService $attachments,
    ) {}

    public function filingPage(): View
    {
        return view('pages.transaction.general_charge_atd_filing');
    }

    public function departmentIndex(): View
    {
        return view('pages.employee_page.approval.account_charge_requests.index');
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $keyword = trim((string) ($validated['q'] ?? ''));

        $rows = EmployeeModel::query()
            ->with(['department:id,name', 'position:id,title'])
            ->select(['id', 'ecode', 'fname', 'mname', 'lname', 'dept', 'empos', 'designation', 'entrydate', 'dateperma', 'dateeffect'])
            ->where('emrem', 1)
            ->when($keyword !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('ecode', 'like', "%{$keyword}%")->orWhere('fname', 'like', "%{$keyword}%")
                ->orWhere('mname', 'like', "%{$keyword}%")->orWhere('lname', 'like', "%{$keyword}%")))
            ->orderBy('lname')->orderBy('fname')->limit(50)->get()
            ->map(fn (EmployeeModel $employee) => [
                'id' => (int) $employee->id,
                'text' => trim(($employee->ecode ? $employee->ecode.' - ' : '').$employee->full_name),
                'employee_code' => (string) ($employee->ecode ?? ''),
                'employee_name' => $employee->full_name,
                'department' => $employee->department?->name ?? '',
                'position' => $employee->displayPositionTitle(),
                'date_hired' => $this->hiredDate($employee),
            ])->values();
        return response()->json(['results' => $rows]);
    }

    private function hiredDate(EmployeeModel $employee): string
    {
        foreach ([$employee->entrydate, $employee->dateperma, $employee->dateeffect] as $value) {
            if (!$value || $value === '0000-00-00') {
                continue;
            }

            try {
                return Carbon::parse($value)->toDateString();
            } catch (\Throwable) {
            }
        }

        return '';
    }

    public function categories(Request $request): JsonResponse
    {
        $query = EmployeeChargeCategory::query();
        if (! $request->user()?->can('transaction general charge setup manage')) {
            $query->where('is_active', true);
        }

        return response()->json(['status' => true, 'data' => $query->orderBy('sort_order')->orderBy('label')->get()->map(fn ($category) => [
            'id' => (int) $category->id, 'code' => $category->code, 'label' => $category->label,
            'is_active' => (bool) $category->is_active, 'sort_order' => (int) $category->sort_order,
            'used' => EmployeeChargeAuthorizationRequest::query()->where('category', $category->code)->exists(),
        ])->values()]);
    }

    public function weeklyPeriods(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_period' => ['required', 'regex:/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/'],
        ]);
        [$year, $month] = array_map('intval', explode('-', $validated['start_period']));

        $periods = collect(range(1, 5))
            ->map(fn (int $week) => new WeeklyPayrollPeriod($year, $month, $week))
            ->filter(fn (WeeklyPayrollPeriod $period) => $period->hasCanonicalOccurrence())
            ->map(fn (WeeklyPayrollPeriod $period) => [
                'week' => $period->period,
                'payroll_period' => $period->period + 3,
                'key' => $period->key(),
                'label' => $period->label(),
                'canonical_date' => $period->canonicalDate(),
            ])->values();

        return response()->json(['status' => true, 'data' => $periods]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('employee_charge_categories', 'code')],
            'label' => ['required', 'string', 'min:2', 'max:160'],
            'is_active' => ['nullable', 'boolean'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        $category = EmployeeChargeCategory::query()->create([
            'code' => strtolower($data['code']), 'label' => trim($data['label']),
            'is_active' => (bool) ($data['is_active'] ?? true), 'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
        return response()->json(['status' => true, 'data' => $category], 201);
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = EmployeeChargeCategory::query()->findOrFail($id);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('employee_charge_categories', 'code')->ignore($id)],
            'label' => ['required', 'string', 'min:2', 'max:160'],
            'is_active' => ['required', 'boolean'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        if ($category->code !== $data['code'] && EmployeeChargeAuthorizationRequest::query()->where('category', $category->code)->exists()) {
            return response()->json(['status' => false, 'message' => 'A category used by a historical request cannot be renamed. Deactivate it and create a new category instead.'], 422);
        }
        $category->update(['code' => strtolower($data['code']), 'label' => trim($data['label']), 'is_active' => (bool) $data['is_active'], 'sort_order' => (int) ($data['sort_order'] ?? 0)]);
        return response()->json(['status' => true, 'data' => $category->fresh()]);
    }

    public function deactivateCategory(int $id): JsonResponse
    {
        $category = EmployeeChargeCategory::query()->findOrFail($id);
        $category->update(['is_active' => false]);
        return response()->json(['status' => true, 'message' => 'Category deactivated. Historical Account Charge terms remain unchanged.']);
    }

    public function preview(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->service->preview($request->validate($this->previewRules()))]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            ...$this->previewRules(),
            'category' => ['required', 'string', 'max:60', 'exists:employee_charge_categories,code'],
            'description' => ['required', 'string', 'min:3', 'max:5000'],
            'incident_date' => ['nullable', 'date'],
            'supporting_document' => $this->attachments->validationRules(),
        ]);
        $record = $this->service->file($validated, (int) Auth::id());
        return response()->json(['status' => true, 'message' => 'Account Charge filed for Department Approver review.', 'data' => ['id' => (int) $record->id, 'reference_no' => $record->reference_no]], 201);
    }

    public function managementList(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'string', 'max:40'],
            'date_from' => ['nullable', 'date'], 'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $query = EmployeeChargeAuthorizationRequest::query()->with(['employee.department', 'filedBy', 'departmentApprover', 'supportingDocument'])->orderByDesc('filed_at')->orderByDesc('id');
        if (filled($filters['search'] ?? null)) {
            $term = trim((string) $filters['search']);
            $query->where(fn ($q) => $q->where('reference_no', 'like', "%{$term}%")->orWhereHas('employee', fn ($employee) => $employee
                ->where('ecode', 'like', "%{$term}%")->orWhere('fname', 'like', "%{$term}%")
                ->orWhere('mname', 'like', "%{$term}%")->orWhere('lname', 'like', "%{$term}%")));
        }
        if (filled($filters['status'] ?? null) && $filters['status'] !== 'all') $query->where('status', $filters['status']);
        if (filled($filters['date_from'] ?? null)) $query->whereDate('filed_at', '>=', $filters['date_from']);
        if (filled($filters['date_to'] ?? null)) $query->whereDate('filed_at', '<=', $filters['date_to']);
        return response()->json(['status' => true, 'data' => $query->limit(500)->get()->map(fn ($row) => $this->payload($row))]);
    }

    public function managementShow(int $id): JsonResponse
    {
        $row = EmployeeChargeAuthorizationRequest::query()->with([
            'employee.department', 'employee.branchDetail', 'filedBy', 'decisionUser', 'cancelledBy', 'departmentApprover',
            'departmentApproverEmployee', 'departmentActionUser', 'accountCharge.schedules', 'accountCharge.deductions.schedule',
            'accountCharge.histories.actorUser', 'histories.actorUser', 'supportingDocument',
        ])->findOrFail($id);
        return response()->json(['status' => true, 'data' => $this->payload($row, true)]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $record = $this->service->cancel($id, (int) Auth::id(), $data['reason'], $request->ip(), (string) $request->userAgent());
        return response()->json(['status' => true, 'message' => 'Account Charge request cancelled.', 'data' => ['id' => (int) $record->id, 'status' => $record->status]]);
    }

    public function departmentList(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'all'])],
        ]);
        $managerEmployeeId = (int) (Auth::user()?->employee_id ?? 0);
        $status = $validated['status'] ?? 'pending';
        $query = EmployeeChargeAuthorizationRequest::query()
            ->with(['employee.department', 'departmentApprover', 'supportingDocument']);
        $manager = EmployeeModel::query()->findOrFail($managerEmployeeId);
        DepartmentApproverVisibility::constrain($query, $manager, 'employee_id', 'id', 'employee_charge_authorization_requests.filed_at', ['department_approver_employee_id']);

        if ($status === 'pending') {
            $query->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT)
                ->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL)
                ->where('department_approval_status', 'pending');
        } elseif ($status === 'approved') {
            $query->where(function ($approved): void {
                $approved->where('department_approval_status', 'approved')
                    ->orWhere(function ($legacy): void {
                        $legacy->whereNull('department_approval_status')
                            ->whereIn('workflow_stage', [
                                EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION,
                                EmployeeChargeAuthorizationRequest::STATUS_PENDING,
                            ]);
                    });
            });
        } elseif ($status === 'rejected') {
            $query->where(function ($rejected): void {
                $rejected->where('department_approval_status', 'rejected')
                    ->orWhere(function ($legacy): void {
                        $legacy->whereNull('department_approval_status')
                            ->where('status', EmployeeChargeAuthorizationRequest::STATUS_REJECTED);
                    });
            });
        }

        $rows = $query->orderByDesc('filed_at')->get()
            ->map(fn ($row) => $this->payload($row, true));
        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function departmentShow(int $id): JsonResponse
    {
        $managerEmployeeId = (int) (Auth::user()?->employee_id ?? 0);
        $manager = EmployeeModel::query()->findOrFail($managerEmployeeId);
        $query = EmployeeChargeAuthorizationRequest::query()->with(['employee.department', 'departmentApprover', 'supportingDocument'])->whereKey($id);
        DepartmentApproverVisibility::constrain($query, $manager, 'employee_id', 'id', 'employee_charge_authorization_requests.filed_at', ['department_approver_employee_id']);
        $row = $query->firstOrFail();
        return response()->json(['status' => true, 'data' => $this->payload($row, true)]);
    }

    public function managementAttachment(int $id)
    {
        $attachment = EmployeeChargeAuthorizationAttachment::query()
            ->whereHas('request', fn ($query) => $query->whereKey($id))
            ->firstOrFail();

        return $this->attachments->download($attachment);
    }

    public function departmentAttachment(int $id)
    {
        $managerEmployeeId = (int) (Auth::user()?->employee_id ?? 0);
        $manager = EmployeeModel::query()->findOrFail($managerEmployeeId);
        $requestQuery = EmployeeChargeAuthorizationRequest::query()->whereKey($id);
        DepartmentApproverVisibility::constrain($requestQuery, $manager, 'employee_id', 'id', 'employee_charge_authorization_requests.filed_at', ['department_approver_employee_id']);
        $record = $requestQuery->firstOrFail();
        $attachment = EmployeeChargeAuthorizationAttachment::query()->where('employee_charge_authorization_request_id', $record->id)->firstOrFail();

        return $this->attachments->download($attachment);
    }

    public function departmentApprove(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['remarks' => ['nullable', 'string', 'max:2000']]);
        $employeeId = (int) (Auth::user()?->employee_id ?? 0);
        $record = $this->service->approveDepartment($id, $employeeId, (int) Auth::id(), $validated['remarks'] ?? null, $request->ip(), (string) $request->userAgent());
        return response()->json(['status' => true, 'message' => 'Account Charge approved for employee authorization.', 'data' => ['id' => (int) $record->id, 'status' => $record->status]]);
    }

    public function departmentReject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $employeeId = (int) (Auth::user()?->employee_id ?? 0);
        $record = $this->service->rejectDepartment($id, $employeeId, (int) Auth::id(), $validated['rejection_reason'], $request->ip(), (string) $request->userAgent());
        return response()->json(['status' => true, 'message' => 'Account Charge disapproved. No financial charge was activated.', 'data' => ['id' => (int) $record->id, 'status' => $record->status]]);
    }

    private function previewRules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'total_amount' => ['required', 'regex:/^\\d{1,10}(?:\\.\\d{1,2})?$/'],
            'number_of_installments' => ['required', 'integer', 'between:1,1200'],
            'frequency' => ['required', Rule::in([EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR, EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY])],
            'payroll_coverage_type' => ['nullable', Rule::in(['cutoff', 'weekly'])],
            'auto_start_period' => ['sometimes', 'boolean'],
            'start_month' => ['nullable', 'date_format:Y-m'],
            'start_period' => ['nullable', 'regex:/^(20\\d{2}|2100)-(0[1-9]|1[0-2])$/'],
            'start_pay_period' => ['nullable', 'integer', 'between:1,5'],
            'start_cutoff' => ['nullable', 'integer', Rule::in([1, 2])],
            'start_week' => ['nullable', 'integer', Rule::in([1, 2, 3, 4, 5])],
            'regular_periods' => ['nullable', 'array'],
            'regular_periods.*' => ['integer', Rule::in([1, 2])],
            'weekly_periods' => ['nullable', 'array'],
            'weekly_periods.*' => ['integer', 'between:1,4'],
        ];
    }

    private function payload(EmployeeChargeAuthorizationRequest $row, bool $details = false): array
    {
        $employee = $row->employee;
        $charge = $row->accountCharge;
        $terms = $row->frozen_terms ?? [];
        $schedule = $charge?->schedules?->sortBy('installment_sequence')->map(fn ($item) => [
            'installment' => $item->installment_sequence,
            'period' => $item->payrollCutoffLabel(), 'year' => (int) $item->payroll_year,
            'month' => (int) $item->payroll_month, 'payroll_period' => (int) $item->payroll_period,
            'amount' => (string) $item->scheduled_amount, 'deducted' => (string) $item->deducted_amount,
            'remaining_after' => (string) $item->remaining_after, 'status' => $item->status,
        ])->values()->all();
        if (! $schedule && is_array($terms['schedule'] ?? null)) $schedule = $terms['schedule'];
        $frequency = (string) ($terms['frequency'] ?? $row->frequency);
        $frequencyLabel = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? 'Weekly Cut-off' : (in_array($frequency, [EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR, EmployeeChargeAuthorizationRequest::FREQUENCY_SEMI_MONTHLY], true) ? 'Regular Cut-off' : (string) $frequency);
        $payload = [
            'id' => (int) $row->id, 'reference_no' => $row->reference_no,
            'employee_id' => (int) $row->employee_id, 'employee_name' => $employee?->full_name ?? '', 'employee_code' => $employee?->ecode ?? '',
            'company' => $employee?->branchDetail?->name ?? '', 'department' => $employee?->department?->name ?? '',
            'category' => $row->category, 'category_label' => $row->categoryLabel(), 'description' => $row->description,
            'incident_date' => optional($row->incident_date)->toDateString(), 'filed_by' => $row->filedBy?->fullname ?? $row->filedBy?->username ?? '',
            'filed_at' => optional($row->filed_at)->format('Y-m-d H:i'), 'filing_remarks' => $row->filing_remarks,
            'status' => $row->status, 'workflow_stage' => $row->workflow_stage,
            'department_approval_status' => $row->departmentApprovalStatus(),
            'employee_authorization_status' => match ($row->status) {
                EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT => 'not_yet_actionable',
                EmployeeChargeAuthorizationRequest::STATUS_PENDING => 'pending_employee_authorization',
                EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED => 'authorized',
                EmployeeChargeAuthorizationRequest::STATUS_DECLINED => 'declined',
                EmployeeChargeAuthorizationRequest::STATUS_REJECTED => 'department_rejected',
                EmployeeChargeAuthorizationRequest::STATUS_CANCELLED => 'cancelled',
                EmployeeChargeAuthorizationRequest::STATUS_COMPLETED => 'completed',
                default => (string) $row->status,
            },
            'department_approver' => $row->department_approver_snapshot['name'] ?? $row->departmentApprover?->full_name ?? '',
            'department_decided_at' => optional($row->department_decided_at)->format('Y-m-d H:i'),
            'department_approval_remarks' => $row->department_approval_remarks,
            'employee_decision' => $row->employee_decision, 'employee_decided_at' => optional($row->employee_decided_at)->format('Y-m-d H:i'),
            'employee_remarks' => $row->employee_remarks, 'total_amount' => (string) $row->total_amount,
            'number_of_installments' => (int) ($row->number_of_installments ?: count($schedule)),
            'frequency' => $frequency, 'frequency_label' => $frequencyLabel,
            'start_period' => $schedule[0]['period'] ?? '',
            'financial_status' => $charge?->status ?? 'not_activated',
            'paid_amount' => $charge ? (string) $charge->paid_amount : null,
            'remaining_balance' => $charge ? (string) $charge->remaining_balance : null,
            'account_charge_id' => $charge ? (int) $charge->id : null,
            'can_cancel' => in_array($row->workflow_stage, [EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL, EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION], true)
                && $row->employee_account_charge_id === null && (Auth::user()?->can('transaction general charge atd cancel') ?? false),
            'can_print' => Auth::user()?->can('transaction employee account charges view') ?? false,
            'supporting_document' => $this->supportingDocumentPayload($row),
        ];
        if (! $details) return $payload;
        $payload['total_amount'] = (string) $row->total_amount;
        $payload['filed_by_user_id'] = $row->filed_by_user_id;
        $payload['department_approver_snapshot'] = $row->department_approver_snapshot;
        $payload['department_approved_by'] = $row->departmentApproverEmployee?->full_name ?? '';
        $payload['department_action_user'] = $row->departmentActionUser?->fullname ?? $row->departmentActionUser?->username ?? '';
        $payload['department_action_ip'] = $row->department_action_ip;
        $payload['employee_decision_ip'] = $row->employee_decision_ip;
        $payload['employee_decision_user_agent'] = $row->employee_decision_user_agent;
        $payload['authorization_statement'] = $row->authorization_statement;
        $payload['authorization_statement_version'] = $row->authorization_statement_version;
        $payload['authorization_statement_text'] = $row->authorization_statement ?: EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT;
        $payload['cancelled_by'] = $row->cancelledBy?->fullname ?? $row->cancelledBy?->username ?? '';
        $payload['cancelled_at'] = optional($row->cancelled_at)->format('Y-m-d H:i');
        $payload['cancelled_reason'] = $row->cancelled_reason;
        $payload['schedule'] = $schedule;
        $payload['deductions'] = $charge?->deductions?->map(fn ($deduction) => [
            'period' => $deduction->schedule?->payrollCutoffLabel() ?? sprintf('%04d-%02d / %d', (int) $deduction->payroll_year, (int) $deduction->payroll_month, (int) $deduction->payroll_period),
            'amount' => (string) $deduction->amount, 'status' => $deduction->status,
            'posted_at' => optional($deduction->posted_at)->format('Y-m-d H:i'), 'reversed_at' => optional($deduction->reversed_at)->format('Y-m-d H:i'),
        ])->values() ?? [];
        $payload['histories'] = $row->histories->map(fn (EmployeeChargeAuthorizationHistory $history) => [
            'event' => $history->event, 'old_status' => $history->old_status, 'new_status' => $history->new_status,
            'old_stage' => $history->old_stage, 'new_stage' => $history->new_stage,
            'created_at' => optional($history->created_at)->format('Y-m-d H:i'), 'remarks' => $history->remarks,
            'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
        ])->values();
        $payload['charge_histories'] = $charge?->histories?->map(fn ($history) => [
            'event' => $history->action, 'created_at' => optional($history->created_at)->format('Y-m-d H:i'),
            'remarks' => $history->description, 'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
        ])->values() ?? [];
        return $payload;
    }

    private function supportingDocumentPayload(EmployeeChargeAuthorizationRequest $row): ?array
    {
        $attachment = $row->supportingDocument;
        if (! $attachment) return null;

        $url = request()->routeIs('employee_page.approval.account_charge_requests.*')
            ? route('employee_page.approval.account_charge_requests.attachment', ['id' => $row->id])
            : route('transaction.account_charge.management.attachment', ['id' => $row->id]);

        return [
            'original_filename' => $attachment->original_filename,
            'mime_type' => $attachment->mime_type,
            'size_bytes' => (int) $attachment->size_bytes,
            'download_url' => $url,
        ];
    }
}
