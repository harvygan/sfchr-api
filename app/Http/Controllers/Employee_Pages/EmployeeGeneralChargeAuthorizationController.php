<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeChargeAuthorizationHistory;
use App\Models\EmployeeChargeAuthorizationAttachment;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\GeneralChargeAtdPrintService;
use App\Services\GeneralChargeAuthorizationService;
use App\Services\GeneralChargeAttachmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EmployeeGeneralChargeAuthorizationController extends Controller
{
    public function __construct(
        private readonly GeneralChargeAuthorizationService $service,
        private readonly GeneralChargeAtdPrintService $printService,
        private readonly GeneralChargeAttachmentService $attachments,
    ) {}

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();
        $status = (string) $request->query('status', 'all');
        $statusFilter = match ($status) {
            'pending' => null,
            'approved' => EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
            'rejected' => EmployeeChargeAuthorizationRequest::STATUS_DECLINED,
            'cancelled' => EmployeeChargeAuthorizationRequest::STATUS_CANCELLED,
            'completed' => EmployeeChargeAuthorizationRequest::STATUS_COMPLETED,
            default => null,
        };
        $rows = EmployeeChargeAuthorizationRequest::query()
            ->with(['filedBy', 'employee.department', 'categoryRecord', 'supportingDocument'])
            ->where('employee_id', $employee->id)
            ->where(function ($visible): void {
                $visible->whereIn('status', [
                    EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
                    EmployeeChargeAuthorizationRequest::STATUS_DECLINED,
                    EmployeeChargeAuthorizationRequest::STATUS_REJECTED,
                    EmployeeChargeAuthorizationRequest::STATUS_CANCELLED,
                    EmployeeChargeAuthorizationRequest::STATUS_COMPLETED,
                ])->orWhere(function ($pending): void {
                    $pending->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING)
                        ->whereNull('employee_decision')
                        ->where(function ($stage): void {
                            $stage->where(function ($v2): void {
                                $v2->where('workflow_stage', EmployeeChargeAuthorizationRequest::STAGE_EMPLOYEE_AUTHORIZATION)
                                    ->where(fn ($department) => $department->whereNull('department_approval_status')->orWhere('department_approval_status', 'approved'));
                            })->orWhere(fn ($v1) => $v1->where('workflow_stage', EmployeeChargeAuthorizationRequest::STATUS_PENDING)->whereNull('department_approval_status'));
                        });
                });
            })
            ->when($status === 'pending', fn ($query) => $query->where('status', EmployeeChargeAuthorizationRequest::STATUS_PENDING))
            ->when($statusFilter, fn ($query) => $query->where('status', $statusFilter))
            ->orderByDesc('filed_at')->orderByDesc('id')->get()
            ->map(fn (EmployeeChargeAuthorizationRequest $row) => $this->payload($row));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $record = EmployeeChargeAuthorizationRequest::query()
            ->with(['filedBy', 'employee.department', 'categoryRecord', 'accountCharge.schedules', 'histories.actorUser', 'supportingDocument'])
            ->where('employee_id', $employee->id)->whereKey($id)->firstOrFail();
        return response()->json(['status' => true, 'data' => $this->payload($record, true)]);
    }

    public function attachment(int $id)
    {
        $employee = $this->currentEmployee();
        $attachment = EmployeeChargeAuthorizationAttachment::query()
            ->whereHas('request', fn ($query) => $query->whereKey($id)->where('employee_id', $employee->id))
            ->firstOrFail();

        return $this->attachments->download($attachment);
    }

    public function print(int $id): View
    {
        $employee = $this->currentEmployee();
        $record = EmployeeChargeAuthorizationRequest::query()
            ->with(['employee.department', 'employee.position', 'filedBy', 'departmentApprover', 'accountCharge.schedules'])
            ->where('employee_id', $employee->id)->whereKey($id)->firstOrFail();
        return view('pages.report.account_charge_atd_print', $this->printService->build($record));
    }

    public function authorizeRequest(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate(['approval_confirmed' => ['accepted'], 'remarks' => ['nullable', 'string', 'max:2000']]);
        $record = $this->service->authorize($id, (int) $employee->id, (int) Auth::id(), $request->ip(), (string) $request->userAgent(), $validated['remarks'] ?? null);
        return response()->json(['status' => true, 'message' => 'General Charge authorization recorded.', 'data' => ['id' => (int) $record->id, 'status' => $record->status]]);
    }

    public function decline(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $record = $this->service->decline($id, (int) $employee->id, (int) Auth::id(), $validated['reason'], $request->ip(), (string) $request->userAgent());
        return response()->json(['status' => true, 'message' => 'General Charge request declined. No payroll charge was activated.', 'data' => ['id' => (int) $record->id, 'status' => $record->status]]);
    }

    private function payload(EmployeeChargeAuthorizationRequest $record, bool $details = false): array
    {
        $terms = $record->frozen_terms ?? [];
        $category = $record->categoryLabel();
        $frequency = (string) ($terms['frequency'] ?? $record->frequency);
        $frequencyLabel = $frequency === EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY ? 'Weekly Cut-off' : 'Regular Cut-off';
        $payload = [
            'id' => (int) $record->id,
            'source_type' => 'general_charge',
            'source_label' => 'Account Charge — '.$category,
            'reference_no' => $record->reference_no,
            'status' => $record->status,
            'request_status' => $record->status,
            'deduction_display' => number_format((float) $record->total_amount, 2),
            'category' => $record->category,
            'category_label' => $category,
            'number_of_installments' => (int) ($record->number_of_installments ?: count($terms['schedule'] ?? [])),
            'frequency_label' => $frequencyLabel,
            'created_at' => optional($record->filed_at)->format('Y-m-d H:i'),
            'requested_by' => $record->filedBy?->fullname ?? $record->filedBy?->username ?? '',
            'employee_name' => $record->employee?->full_name ?? '',
            'employee_code' => $record->employee?->employee_code ?? '',
            'department' => $record->employee?->department?->name ?? '',
            'can_approve' => $record->isEmployeeActionable(),
            'can_reject' => $record->isEmployeeActionable(),
            'department_approval_status' => $record->departmentApprovalStatus(),
            'supporting_document' => $this->supportingDocumentPayload($record),
        ];
        if (! $details) return $payload;

        $payload += [
            'description' => $record->description,
            'incident_date' => optional($record->incident_date)->toDateString(),
            'total_amount' => (string) $record->total_amount,
            'installment_amount' => (string) $record->installment_amount,
            'frequency' => $frequency,
            'start_period' => $terms['schedule'][0]['label'] ?? '',
            'filed_at' => optional($record->filed_at)->format('Y-m-d H:i'),
            'filed_by' => $record->filedBy?->fullname ?? $record->filedBy?->username ?? '',
            'filing_remarks' => $record->filing_remarks,
            'employee_remarks' => $record->employee_remarks,
            'employee_decided_at' => optional($record->employee_decided_at)->format('Y-m-d H:i'),
            'department_approver' => $record->department_approver_snapshot['name'] ?? $record->departmentApprover?->full_name ?? '',
            'department_decided_at' => optional($record->department_decided_at)->format('Y-m-d H:i'),
            'department_approval_remarks' => $record->department_approval_remarks,
            'authorization_statement' => $record->authorization_statement ?: EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT,
            'authorization_statement_version' => $record->authorization_statement_version,
            'paid_amount' => (string) ($record->accountCharge?->paid_amount ?? '0.00'),
            'remaining_balance' => (string) ($record->accountCharge?->remaining_balance ?? $record->total_amount),
            'schedule' => $record->accountCharge
                ? $record->accountCharge->schedules->sortBy('installment_sequence')->map(fn ($schedule) => [
                    'period' => $schedule->payrollCutoffLabel(),
                    'amount' => (string) $schedule->scheduled_amount, 'status' => $schedule->status,
                ])->values()
                : collect($this->service->previewPeriodsFromTerms($record->frozen_terms ?? []))->map(fn ($period) => [
                    'period' => $period['label'] ?? '',
                    'amount' => $period['amount'] ?? \App\Support\MoneyCents::toDecimal($period['amount_cents']), 'status' => 'preview',
                ])->values(),
            'histories' => $record->histories->map(fn (EmployeeChargeAuthorizationHistory $history) => [
                'created_at' => optional($history->created_at)->format('Y-m-d H:i'), 'action' => $history->event,
                'description' => $history->remarks, 'actor' => $history->actorUser?->fullname ?? $history->actorUser?->username ?? '',
            ])->values(),
        ];
        return $payload;
    }

    private function supportingDocumentPayload(EmployeeChargeAuthorizationRequest $record): ?array
    {
        $attachment = $record->supportingDocument;
        if (! $attachment) return null;

        return [
            'original_filename' => $attachment->original_filename,
            'mime_type' => $attachment->mime_type,
            'size_bytes' => (int) $attachment->size_bytes,
            'download_url' => route('employee_page.general_charge_authorizations.attachment', ['id' => $record->id]),
        ];
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user instanceof UserModel && $user->hasValidEmployeeContext() && $user->employee_id, 403);
        return EmployeeModel::query()->whereKey((int) $user->employee_id)->firstOrFail();
    }
}
