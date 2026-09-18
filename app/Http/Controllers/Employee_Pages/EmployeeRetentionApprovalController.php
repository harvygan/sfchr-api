<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionRequestHistory;
use App\Services\RetentionApprovalService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeRetentionApprovalController extends Controller
{
    private const APPROVAL_STATEMENT = 'I confirm that I reviewed this Authorization to Deduct request and voluntarily authorize the company to deduct the specified retention amount from my salary according to the approved schedule.';

    public function __construct(
        private readonly RetentionApprovalService $approvalService
    ) {
        $this->middleware('permission:employee retention approvals view')->only([
            'index',
            'list',
            'show',
        ]);

        $this->middleware('permission:employee retention approvals approve')->only([
            'approve',
        ]);

        $this->middleware('permission:employee retention approvals reject')->only([
            'reject',
        ]);
    }

    public function index(): View
    {
        return view('pages.employee_page.retention.approvals');
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        $query = EmployeeRetentionRequest::query()
            ->with('requestedBy:id,fullname,username')
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED)
            ->where(fn ($query) => $query->where('status', '!=', EmployeeRetentionRequest::STATUS_PENDING)->orWhere('operations_manager_status', 'approved'))
            ->when(!empty($validated['status']) && $validated['status'] !== 'all', function ($query) use ($validated) {
                $query->where('status', $validated['status']);
            })
            ->orderByDesc('id');

        $rows = $query->get()->map(fn (EmployeeRetentionRequest $request) => $this->payload($request));

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $request = EmployeeRetentionRequest::query()
            ->with(['requestedBy', 'employeeApprovalUser', 'cancelledBy', 'approvedSetting', 'histories.actorUser'])
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED)
            ->whereKey($id)
            ->firstOrFail();

        return response()->json([
            'status' => true,
            'data' => $this->payload($request, true),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'purpose' => ['required', 'string', 'max:2000'],
            'approval_confirmed' => ['accepted'],
        ]);

        $retentionRequest = EmployeeRetentionRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED)
            ->whereKey($id)
            ->firstOrFail();

        $approved = $this->approvalService->approveRequest(
            request: $retentionRequest,
            employee: $employee,
            purpose: $validated['purpose'],
            approvalStatement: self::APPROVAL_STATEMENT,
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention authorization approved successfully.',
            'data' => [
                'id' => (int) $approved->id,
                'status' => $approved->status,
            ],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $retentionRequest = EmployeeRetentionRequest::query()
            ->where('employee_id', (int) $employee->id)
            ->where('request_origin', EmployeeRetentionRequest::ORIGIN_ADMIN_CREATED)
            ->whereKey($id)
            ->firstOrFail();

        $rejected = $this->approvalService->rejectRequest(
            request: $retentionRequest,
            employee: $employee,
            reason: $validated['rejection_reason'],
            actorUserId: Auth::id(),
            ipAddress: $request->ip(),
            userAgent: (string) $request->userAgent()
        );

        return response()->json([
            'status' => true,
            'message' => 'Retention authorization disapproved successfully.',
            'data' => [
                'id' => (int) $rejected->id,
                'status' => $rejected->status,
            ],
        ]);
    }

    private function payload(EmployeeRetentionRequest $request, bool $withDetails = false): array
    {
        $payload = [
            'id' => (int) $request->id,
            'reference_no' => $request->reference_no,
            'deduction_amount' => (float) $request->deduction_amount,
            'deduction_percentage' => $request->deduction_percentage,
            'deduction_method' => $request->deduction_method,
            'deduction_display' => $request->deduction_method === EmployeeRetentionRequest::TYPE_PERCENTAGE
                ? rtrim(rtrim(number_format((float) $request->deduction_percentage, 4, '.', ''), '0'), '.').' %'
                : number_format((float) $request->deduction_amount, 2, '.', ''),
            'total_amount' => $request->total_amount !== null ? (float) $request->total_amount : null,
            'status' => $request->status,
            'operations_manager_status' => $request->operations_manager_status,
            'employee_acknowledgment_status' => $request->employee_acknowledgment_status,
            'created_at' => optional($request->created_at)->format('Y-m-d H:i:s'),
            'requested_by' => $this->userName($request->requestedBy),
            'can_approve' => $request->status === EmployeeRetentionRequest::STATUS_PENDING && $request->operations_manager_status === 'approved',
            'can_reject' => $request->status === EmployeeRetentionRequest::STATUS_PENDING && $request->operations_manager_status === 'approved',
        ];

        if (!$withDetails) {
            return $payload;
        }

        $payload['deduction_type'] = $request->deduction_type;
        $payload['deduction_frequency'] = $request->deduction_frequency;
        $payload['deduction_start_date'] = optional($request->deduction_start_date)->format('Y-m-d');
        $payload['mode_of_payment'] = $request->mode_of_payment;
        $payload['payment_schedule'] = $request->payment_schedule;
        $payload['start_month'] = $request->start_month;
        $payload['start_year'] = $request->start_year;
        $payload['start_pay_period'] = $request->start_pay_period;
        $payload['end_month'] = $request->end_month;
        $payload['end_year'] = $request->end_year;
        $payload['end_pay_period'] = $request->end_pay_period;
        $payload['deduction_start_label'] = $this->cutoffLabel($request->start_year, $request->start_month, $request->start_pay_period);
        $payload['deduction_end_label'] = $this->cutoffLabel($request->end_year, $request->end_month, $request->end_pay_period);
        $payload['purpose'] = $request->purpose;
        $payload['approval_statement'] = self::APPROVAL_STATEMENT;

        $payload['snapshots'] = [
            'employee_name' => $request->employee_name_snapshot,
            'employee_code' => $request->employee_code_snapshot,
            'department' => $request->department_snapshot,
            'position' => EmployeeModel::displayPositionValue($request->position_snapshot),
            'date_hired' => $this->dateText($request->date_hired_snapshot),
            'company_name' => $request->company_name_snapshot,
            'company_address' => $request->company_address_snapshot,
            'noted_by' => $request->noted_by_snapshot,
            'operations_manager' => $request->operations_manager_snapshot,
        ];

        $payload['approval'] = [
            'approved_at' => optional($request->employee_approved_at)->format('Y-m-d H:i:s'),
            'approved_by' => $this->userName($request->employeeApprovalUser),
            'approval_ip' => $request->employee_approval_ip,
            'approval_statement' => $request->employee_approval_statement,
            'rejected_at' => optional($request->employee_rejected_at)->format('Y-m-d H:i:s'),
            'rejection_reason' => $request->employee_rejection_reason,
            'cancelled_at' => optional($request->cancelled_at)->format('Y-m-d H:i:s'),
            'cancelled_by' => $this->userName($request->cancelledBy),
            'cancelled_reason' => $request->cancelled_reason,
            'completed_at' => optional($request->completed_at)->format('Y-m-d H:i:s'),
        ];

        $payload['setting'] = $request->approvedSetting ? [
            'id' => (int) $request->approvedSetting->id,
            'status' => $request->approvedSetting->status,
            'deduction_amount' => (float) $request->approvedSetting->deduction_amount,
            'started_at' => optional($request->approvedSetting->started_at)->format('Y-m-d H:i:s'),
        ] : null;

        $payload['histories'] = $request->histories
            ->map(fn (EmployeeRetentionRequestHistory $history) => [
                'created_at' => optional($history->created_at)->format('Y-m-d H:i:s'),
                'action' => $history->action,
                'description' => $history->description,
                'actor' => $this->userName($history->actorUser),
            ])
            ->values();

        return $payload;
    }

    private function cutoffLabel(mixed $year, mixed $month, mixed $period): string
    {
        return $year && $month && in_array((int) $period, [1, 2], true)
            ? (new \App\ValueObjects\PayrollCutoff((int) $year, (int) $month, (int) $period))->label()
            : '';
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id)) {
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

    private function userName($user): string
    {
        return trim((string) ($user?->fullname ?? $user?->username ?? ''));
    }

    private function dateText($value): string
    {
        if (!$value) {
            return '';
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
