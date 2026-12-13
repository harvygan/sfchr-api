<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\BenefitAdvanceRequest;
use App\Models\EmployeeModel;
use App\Models\LeaveFilingSubmission;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverVisibility;
use App\Services\BenefitAdvanceHistoryWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Mobile adapters for the existing employee approval workflows. */
final class EmployeeApprovalsApiController
{
    /** @var array<string, array<string, mixed>> */
    private const MODULES = [
        'leave' => [
            'title' => 'Leave',
            'view' => 'employee approval leave',
            'approve' => 'employee approval leave',
            'reject' => 'employee approval leave',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeLeaveApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'disapprove',
            'model' => \App\Models\LeaveFile::class, 'model_parameter' => 'leave',
        ],
        'locator-slip' => [
            'title' => 'Locator Slip Approvals',
            'view' => 'employee approval locator slip',
            'approve' => 'employee locator slip approvals approve',
            'reject' => 'employee locator slip approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeLocatorSlipApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'travel-pass' => [
            'title' => 'Travel Pass',
            'view' => 'employee travel pass approvals view',
            'approve' => 'employee travel pass approvals approve',
            'reject' => 'employee travel pass approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeTravelPassApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'travel-order' => [
            'title' => 'Travel Order',
            'view' => 'employee approval travel order',
            'approve' => 'employee approval travel order',
            'reject' => 'employee approval travel order',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeTravelOrderApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'disapprove',
        ],
        'official-business' => [
            'title' => 'Official Business',
            'view' => 'employee approval official business',
            'approve' => 'employee approval official business',
            'reject' => 'employee approval official business',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'note', 'reject_action' => 'disapprove',
        ],
        'overtime-request' => [
            'title' => 'Overtime Request',
            'view' => 'employee approval overtime request',
            'approve' => 'employee approval overtime request',
            'reject' => 'employee approval overtime request',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'disapprove',
        ],
        'overtime-claim' => [
            'title' => 'Overtime Claim',
            'view' => 'employee approval overtime claim',
            'approve' => 'employee approval overtime claim',
            'reject' => 'employee approval overtime claim',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'disapprove',
        ],
        'retention-requests' => [
            'title' => 'Employee Retention Requests',
            'view' => 'operations manager retention approvals view',
            'approve' => 'operations manager retention approvals approve',
            'reject' => 'operations manager retention approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\OperationsManagerRetentionApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'account-charge' => [
            'title' => 'Account Charge Approvals',
            'view' => 'employee general charge approvals view',
            'approve' => 'employee general charge approvals approve',
            'reject' => 'employee general charge approvals reject',
            'controller' => \App\Http\Controllers\Pages\Transactions\GeneralChargeAuthorizationController::class,
            'list' => 'departmentList', 'show' => 'departmentShow', 'approve_action' => 'departmentApprove', 'reject_action' => 'departmentReject',
        ],
        'retention-withdrawals' => [
            'title' => 'Retention Withdrawals',
            'view' => 'operations manager retention withdrawal approvals view',
            'approve' => 'operations manager retention withdrawal approvals approve',
            'reject' => 'operations manager retention withdrawal approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\OperationsManagerRetentionWithdrawalApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'cash-advance' => [
            'title' => 'Cash Advance Request',
            'view' => 'operations manager cash advance approvals view',
            'approve' => 'operations manager cash advance approvals approve',
            'reject' => 'operations manager cash advance approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\OperationsManagerCashAdvanceApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'benefit-advance' => [
            'title' => '13th Month Advance Approvals',
            'view' => 'employee benefit advance approvals view',
            'approve' => 'employee benefit advance approvals approve',
            'reject' => 'employee benefit advance approvals reject',
            'list' => 'index', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'company-loan' => [
            'title' => 'Company Loan Request',
            'view' => 'employee company loan approvals view',
            'approve' => 'employee company loan approvals approve',
            'reject' => 'employee company loan approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanApprovalController::class,
            'list' => 'list', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'government-loans' => [
            'title' => 'Government Loan Approvals',
            'view' => 'employee government loan approvals view',
            'approve' => 'employee government loan approvals approve',
            'reject' => 'employee government loan approvals reject',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'reject',
        ],
        'service-charge' => [
            'title' => 'Service Charge',
            'view' => 'employee service charge approval view',
            'approve' => 'employee service charge approval approve',
            'reject' => 'employee service charge approval disapprove',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeServiceChargeApprovalController::class,
            'list' => 'list', 'show' => 'show', 'approve_action' => 'approve', 'reject_action' => 'disapprove',
            'model' => \App\Models\ServiceChargeFiling::class, 'model_parameter' => 'serviceCharge',
        ],
    ];

    /** @var list<string> */
    private const SAFE_FIELDS = [
        'id', 'title', 'employee_name', 'employee_code', 'department', 'branch', 'designation',
        'filing_date', 'filling_date', 'date_applied', 'slip_date', 'requested_at', 'created_at', 'date', 'date_from', 'date_to',
        'inclusive_date', 'inclusive_from', 'inclusive_to', 'travel_date', 'travel_from', 'travel_to',
        'destination', 'destination_from', 'placevisit', 'purpose', 'description', 'leave_type', 'slip_type', 'time_from', 'time_to',
        'nwd', 'leave_day', 'number_of_working_days', 'requested_funding', 'funding_at_filing', 'funding_display',
        'current_projection', 'current_projected_funding', 'final_funding', 'final_approved_funding',
        'paid_leave_placement', 'workday_breakdown', 'schedule_review', 'dtr_effect',
        'approval_timeline', 'approval_path', 'filing_requirements', 'approval_history', 'actions',
        'approval_deadline', 'approval_target', 'approval_stage', 'two_stage_approval', 'recommended_at', 'recommended_by_user_id',
        'president_approver_employee_id', 'guard_log_status', 'trip_out_date', 'trip_out_time', 'trip_out_meter_reading',
        'trip_out_fuel_amount', 'trip_in_date', 'trip_in_time', 'trip_in_meter_reading', 'trip_in_fuel_amount', 'guard_log_remarks',
        'original_approval', 'other_funding', 'apply_sl', 'apply_vl', 'apply_sil', 'requested_unpaid',
        'apply_total', 'spentname', 'status', 'status_code', 'effective_status', 'request_status', 'recommendation_status',
        'recommended_by', 'superior_remark', 'available_vl', 'available_sl', 'available_sil',
        'available_total', 'reserved_vl', 'reserved_sl', 'reserved_sil', 'reserved_total',
        'duration', 'duration_type', 'duration_label', 'duration_type_label',
        'am_in', 'am_out', 'pm_in', 'pm_out', 'tinam', 'toutam', 'tinpm', 'toutpm',
        'daily_schedules', 'itineraries', 'noted_by', 'is_payrollable', 'allowance_type',
        'allowance_rate', 'allowance_days', 'allowance_amount', 'allowance_remarks', 'reason',
        'disapproval_reason', 'rejected_reason', 'rejection_reason', 'remarks', 'department_approval_remarks',
        'requested_amount', 'approved_advance_amount', 'monthly_salary', 'expected_half_benefit',
        'interest_amount', 'net_amount', 'benefit_type', 'payroll_year', 'advance_month', 'payroll_period_label',
        'claimed_at', 'employee_name_snapshot', 'employee_code_snapshot', 'department_name_snapshot', 'branch_name_snapshot',
        'department_approver_employee_id', 'full_name', 'actor_user',
        'current_balance_at_request', 'selected_retention_balance',
        'requested_term_months', 'authorized_for_deduction', 'authorized_at', 'department_approval_status',
        'service_charge_amount', 'payroll_month', 'payroll_year', 'schedule_type', 'period',
        'payroll_period_text', 'filed_by', 'department_approver', 'action_label', 'can_approve',
        'can_reject', 'can_disapprove', 'segments', 'ot_start_at', 'ot_end_at',
        'accomplishment', 'inclusive_hours',
        'approved_payable_start_at', 'approved_payable_end_at', 'manual_adjustment_reason',
        'target_accomplishment', 'immediate_superior', 'hrad', 'approved_by', 'disapprove_reason',
        'reference_no', 'source_type', 'source_label', 'deduction_display', 'category', 'category_label',
        'number_of_installments', 'frequency_label', 'installment_amount', 'frequency', 'start_period',
        'incident_date', 'total_amount', 'employee_remarks', 'employee_decided_at', 'department_decided_at',
        'authorization_statement', 'paid_amount', 'remaining_balance', 'schedule', 'histories',
        'department_approved_by_employee_id', 'department_approved_at',
        'department_rejected_by_employee_id', 'department_rejected_at',
        'department_approver_name', 'hr_remarks', 'claimed_at', 'workflow_label',
        'actor_name', 'actor_user_id', 'actor', 'description', 'old_values', 'new_values',
        'requested_by', 'filed_at', 'approval_status', 'workflow_stage', 'requested_funding_version',
        'pass_type', 'vehicle', 'travel_purpose', 'departure_time', 'return_time', 'time_of_travel', 'time_from', 'time_to',
        'passengers', 'name', 'signature', 'file_name', 'original_filename', 'mime_type', 'size_bytes',
        'uploaded_at', 'display', 'acted_at_display', 'name', 'label', 'value', 'start', 'end', 'hours', 'minutes', 'day', 'date_label',
        'type', 'rate', 'days', 'amount', 'is_approved', 'document_name', 'supporting_document_name',
        'retention_reference', 'stop_reason',
        'requested_version', 'final_version', 'requested_active', 'final_active', 'funding_kind',
        'bucket', 'bucket_key', 'stage', 'installment', 'old_status', 'new_status', 'old_stage',
        'new_stage', 'event', 'actor', 'posted_at', 'reversed_at', 'year', 'month', 'payroll_period',
        'deduction_amount', 'deduction_percentage', 'deduction_method', 'retention_type',
        'deduction_start_date', 'deduction_start_label', 'deduction_frequency', 'operations_manager_status',
        'deduction_end_date', 'deduction_end_label', 'request_origin', 'position', 'coverage_type',
        'coverage_label', 'deduction_frequency_label', 'selected_period_labels', 'deduction_weeks',
        'deduction_period_label', 'balance_after_approval', 'withdrawal_type', 'request_reason',
        'effective_retention_end_date', 'retention', 'reference', 'deduction', 'coverage', 'periods',
        'deduction_start', 'deduction_end', 'effective_end', 'purpose_name_snapshot', 'purpose_specify',
        'purpose_is_priority_snapshot', 'payable_term_months', 'filing_gate_status', 'preferred_terms',
        'signature_provided', 'has_cash_advance_letter', 'cash_advance_letter_original_name',
        'checked_by_name', 'department_approver_name', 'approved_by_employee_name', 'driver',
        'vehicle_plate', 'time_out', 'time_in', 'approved_allowance_amount',
        'has_supporting_document', 'supporting_document_name',
        'has_company_loan_letter', 'company_loan_letter_name',
        'agency', 'agency_code', 'loan_type', 'application_reference', 'application_date',
        'requested_principal', 'approved_principal', 'agency_status', 'department_approver',
        'department_approver_source', 'department_approved_at', 'planned_end_mode',
        'selected_periods', 'selected_period_labels', 'official_term_months',
        'official_total_payable', 'official_monthly_amortization', 'amount_paid',
        'outstanding_balance', 'original_month_count', 'original_cutoff_count',
        'official_loan_reference', 'certification_reference', 'certification_remarks',
        'employer_certifier', 'employer_certified_at', 'activated_by_user', 'agency_approved_at',
        'activated_at', 'interest_rate_percent', 'fees', 'penalties', 'prior_balance',
        'schedules', 'schedule_summary', 'deductions', 'attachments', 'mime_type', 'size_bytes',
        'original_filename', 'address', 'application_status', 'status_label', 'interest_rate',
        'planned_end', 'filed_at', 'effective_date', 'rejection_reason', 'submitted_at',
        'allowance_approval_remarks', 'allowance_approved_by', 'allowance_approved_at',
        'allowance_applied_to_payroll', 'approved_allowance_amount', 'final_allowance_amount',
        'meanstransport', 'transportation', 'datetravel', 'departime', 'arrivaltime', 'totalamnt',
        'version', 'bucket', 'requested_days', 'can_act', 'employee_number',
        'code', 'label', 'approval_code', 'approval_label', 'status_label', 'voided_units',
        'refunded_units', 'remaining_effective_units', 'affected_dates', 'reconciliation_date',
        'action', 'acted_at', 'stage', 'reason', 'actor_name',
        'created_at', 'status',
        'preliminary_gross', 'available_at_filing',
    ];

    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly EmployeePortalJsonResponder $responder,
    ) {}

    public function pages(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $user = $this->requireApproverContext($request);
            $items = [];
            foreach (self::MODULES as $module => $definition) {
                    $canView = $this->can($user, $definition['view']);
                    $canViewStopRequests = $module === 'retention-requests'
                        && $this->can($user, 'operations manager retention stop approvals view');
                    if (! $canView && ! $canViewStopRequests) continue;
                    $items[] = [
                        'module' => $module,
                        'title' => $definition['title'],
                        'can_view' => $canView,
                        'can_view_stop_requests' => $canViewStopRequests,
                        'can_approve_stop_requests' => $module === 'retention-requests'
                            && $this->can($user, 'operations manager retention stop approvals approve'),
                        'can_reject_stop_requests' => $module === 'retention-requests'
                            && $this->can($user, 'operations manager retention stop approvals reject'),
                        'can_approve' => $this->can($user, $definition['approve']),
                        'can_reject' => $this->can($user, $definition['reject']),
                        'actions_enabled' => true,
                    ];
            }
            if (app(\App\Services\Approval\DepartmentApproverResolver::class)
                ->accountHasApprovalGroupPermission($user)) {
                $items[] = [
                    'module' => 'adopted-leave',
                    'title' => 'Adopted Leave Review',
                    'can_view' => true,
                    'can_approve' => true,
                    'can_reject' => true,
                    'actions_enabled' => true,
                ];
            }
            if ($this->can($user, 'view monetization approval')) {
                $items[] = [
                    'module' => 'monetization',
                    'title' => 'Monetization',
                    'can_view' => true,
                    'can_approve' => true,
                    'can_reject' => true,
                    'actions_enabled' => true,
                ];
            }
            return [
                'menu_access' => $items !== [],
                'items' => $items,
            ];
        });
    }

    public function adoptedLeaveQueue(Request $request): Response
    {
        $this->normalizeApprovalSearch($request);
        return $this->run($request, function () use ($request): array {
            $this->assertAdoptedLeaveReviewer($request);
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\AdoptedLeaveReviewController::class,
                'queue',
            );
            $rows = array_map(
                fn (array $row): array => $this->adoptedLeaveApprovalDto($row),
                is_array($body['requests'] ?? null) ? $body['requests'] : [],
            );
            $status = (string) ($request->validate(['status' => ['nullable', 'in:pending,all']])['status'] ?? 'pending');
            if ($status === 'pending') {
                $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['can_approve']));
            }
            $filters = $request->validate([
                'q' => ['nullable', 'string', 'max:120'],
            ]);
            $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
            if ($search !== '') {
                $rows = array_values(array_filter($rows, static function (array $row) use ($search): bool {
                    $encoded = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    return is_string($encoded) && str_contains(mb_strtolower($encoded), $search);
                }));
            }
            [$items, $pagination] = $this->paginate($rows, $request);
            return ['module' => 'adopted-leave', 'items' => $items, 'pagination' => $pagination];
        });
    }

    public function monetizationQueue(Request $request): Response
    {
        $this->normalizeApprovalSearch($request);
        return $this->run($request, function () use ($request): array {
            $user = $this->assertPermission($request, 'view monetization approval');
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\MonetizationController::class,
                'queue',
            );
            $rows = array_map(function (array $row): array {
                $safe = $this->pickRecursive($row);
                $safe['employee_name'] = (string) ($row['employee_name'] ?? '');
                $safe['employee_code'] = (string) ($row['employee_number'] ?? '');
                $safe['can_approve'] = (bool) ($row['can_act'] ?? false);
                $safe['can_reject'] = (bool) ($row['can_act'] ?? false);
                return $safe;
            }, $this->rows($body));
            $filters = $request->validate([
                'status' => ['nullable', 'in:all,pending,history'],
                'q' => ['nullable', 'string', 'max:120'],
            ]);
            $status = (string) ($filters['status'] ?? 'all');
            if ($status === 'pending') {
                $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['can_act']));
            } elseif ($status === 'history') {
                $rows = array_values(array_filter($rows, static fn (array $row): bool => ! $row['can_act']));
            }
            $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
            if ($search !== '') {
                $rows = array_values(array_filter($rows, static function (array $row) use ($search): bool {
                    $encoded = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    return is_string($encoded) && str_contains(mb_strtolower($encoded), $search);
                }));
            }
            [$items, $pagination] = $this->paginate($rows, $request);

            return ['module' => 'monetization', 'items' => $items, 'pagination' => $pagination];
        });
    }

    public function monetizationShow(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermission($request, 'view monetization approval');
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\MonetizationController::class,
                'show',
                ['id' => $id],
            );
            $application = is_array($body['application'] ?? null) ? $body['application'] : [];
            $user = $this->contextResolver->requireUser($request);
            $canAct = app(\App\Services\Leave\MonetizationWorkflowService::class)
                ->canAct((object) $application, $user);
            $snapshot = json_decode((string) ($application['snapshot'] ?? ''), true);
            $snapshot = is_array($snapshot) ? $snapshot : [];
            $actions = is_array($body['actions'] ?? null) ? $body['actions'] : [];
            $actions = array_map(static fn (array $action): array => array_intersect_key(
                $action,
                array_flip(['stage', 'action', 'actor_name', 'acted_at', 'reason']),
            ), array_values(array_filter($actions, 'is_array')));
            return [
                'module' => 'monetization',
                'item' => [
                    'id' => $application['id'] ?? $id,
                    'employee_name' => $body['employee']['name'] ?? null,
                    'employee_code' => $body['employee']['number'] ?? null,
                    'status' => $application['status'] ?? null,
                    'stage' => $application['stage'] ?? null,
                    'version' => $application['version'] ?? null,
                    'bucket' => $application['bucket'] ?? null,
                    'requested_days' => $application['requested_days'] ?? null,
                    'remarks' => $application['remarks'] ?? null,
                    'preliminary_gross' => $snapshot['preliminary_salary']['gross'] ?? null,
                    'available_at_filing' => $snapshot['balance_at_filing']['available'] ?? null,
                    'can_approve' => $canAct,
                    'can_reject' => $canAct,
                    'can_act' => $canAct,
                    'actions' => $actions,
                ],
            ];
        });
    }

    public function monetizationAct(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermission($request, 'view monetization approval');
            $validated = $request->validate([
                'version' => ['required', 'integer', 'min:1'],
                'action' => ['required', 'in:complete,reject,return'],
                'reason' => ['nullable', 'string', 'max:3000'],
            ]);
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\MonetizationController::class,
                'act',
                ['id' => $id],
            );
            return [
                'module' => 'monetization',
                'id' => $id,
                'action' => $validated['action'],
                'message' => is_string($body['message'] ?? null) ? $body['message'] : 'Decision recorded.',
            ];
        });
    }

    public function adoptedLeaveShow(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertAdoptedLeaveReviewer($request);
            $submission = LeaveFilingSubmission::query()->findOrFail($id);
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\AdoptedLeaveReviewController::class,
                'show',
                ['submission' => $submission],
            );
            $row = $body['request'] ?? null;
            if (! is_array($row)) throw new ModelNotFoundException();
            return ['module' => 'adopted-leave', 'item' => $this->adoptedLeaveApprovalDto($row, true)];
        });
    }

    public function adoptedLeaveAct(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertAdoptedLeaveReviewer($request);
            $submission = LeaveFilingSubmission::query()->findOrFail($id);
            $input = $request->validate([
                'action' => ['required', 'in:review,approve,reject'],
                'version' => ['required', 'integer', 'min:1'],
                'reason' => ['nullable', 'string', 'max:2000'],
            ]);
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\AdoptedLeaveReviewController::class,
                'act',
                ['submission' => $submission],
            );
            return [
                'module' => 'adopted-leave',
                'id' => $id,
                'action' => $input['action'],
                'message' => is_string($body['message'] ?? null) ? $body['message'] : 'Decision saved.',
            ];
        });
    }

    public function adoptedLeavePrint(Request $request, int $id): Response
    {
        try {
            $this->assertAdoptedLeaveReviewer($request);
            $submission = LeaveFilingSubmission::query()->findOrFail($id);
            // Reuse the source controller's current reviewer scope before
            // producing the same printable form available on the web page.
            $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\AdoptedLeaveReviewController::class,
                'show',
                ['submission' => $submission],
            );
            $forms = app(\App\Services\Leave\AdoptedLeaveFormService::class);
            $view = $forms->view($submission);
            $data = $forms->data($submission);
            if ($view === 'pages.employee_page.filling.leave.leave_request_print') {
                $data['pdf_stylesheet'] = file_get_contents(public_path('css/print/leave-request-form.css'));
            }
            $response = app(\App\Services\PdfDownloadService::class)->download(
                $view,
                $data,
                'SFC-Leave-Review-'.$submission->id.'.pdf',
            );
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Vary', 'Authorization');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            return $response;
        } catch (Throwable $exception) {
            if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
            if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
            if ($exception instanceof ValidationException) return $this->responder->validation($exception->errors());
            if ($exception instanceof ModelNotFoundException) return $this->responder->error('', 404);
            if ($exception instanceof QueryException) {
                report($exception);
                return $this->responder->error('', 503);
            }
            if ($exception instanceof HttpExceptionInterface) return $this->responder->error('', $exception->getStatusCode());
            report($exception);
            return $this->responder->error('', 500);
        }
    }

    private function assertAdoptedLeaveReviewer(Request $request): UserModel
    {
        $user = $this->requireApproverContext($request);
        if (! app(\App\Services\Approval\DepartmentApproverResolver::class)
            ->accountHasApprovalGroupPermission($user)) {
            throw new AuthorizationException();
        }
        return $user;
    }

    private function adoptedLeaveApprovalDto(array $row, bool $details = false): array
    {
        $id = (int) ($row['id'] ?? 0);
        $stage = (string) ($row['stage'] ?? '');
        $canAct = ($row['can_act'] ?? false) === true;
        $dto = [
            'id' => $id,
            'version' => isset($row['version']) ? (int) $row['version'] : null,
            'employee_name' => $row['employee'] ?? null,
            'employee_code' => $row['employee_code'] ?? null,
            'department' => $row['department'] ?? null,
            'designation' => $row['designation'] ?? null,
            'branch' => $row['branch'] ?? null,
            'leave_type' => $row['leave_type'] ?? null,
            'inclusive_from' => $row['from'] ?? null,
            'inclusive_to' => $row['to'] ?? null,
            'nwd' => $row['days'] ?? null,
            'duration' => $row['duration_type'] ?? null,
            'filing_date' => $row['filing_date'] ?? null,
            'status' => $row['state'] ?? null,
            'workflow_stage' => $stage,
            'stage' => $stage,
            'funding' => is_array($row['funding'] ?? null) ? $row['funding'] : [],
            'funding_display' => is_array($row['funding'] ?? null) ? json_encode($row['funding']) : null,
            'can_approve' => $canAct,
            'can_reject' => $canAct,
        ];
        if ($details) {
            $dto['reason'] = $row['reason'] ?? null;
            $dto['claimed_return_date'] = $row['claimed_return_date'] ?? null;
            $dto['emergency'] = $row['emergency'] ?? false;
            $dto['approval_deadline'] = $row['approval_deadline'] ?? null;
            $dto['filing_requirements'] = $row['filing_requirements'] ?? [];
            $dto['approval_timeline'] = implode("\n", array_map(
                static function (array $action): string {
                    return implode(' · ', array_filter([
                        $action['stage'] ?? null,
                        $action['action'] ?? null,
                        $action['actor_name'] ?? null,
                        $action['acted_at_display'] ?? null,
                        $action['reason'] ?? null,
                    ], static fn ($part): bool => is_string($part) && trim($part) !== ''));
                },
                array_values(array_filter($row['actions'] ?? [], 'is_array')),
            ));
            $dto['documents'] = $row['documents'] ?? [];
            $dto['actions'] = array_map(static function (array $action): array {
                return array_intersect_key($action, array_flip([
                    'stage', 'action', 'actor_name', 'acted_at', 'acted_at_display', 'reason',
                ]));
            }, array_values(array_filter($row['actions'] ?? [], 'is_array')));
        }
        return $dto;
    }

    public function retentionStopIndex(Request $request): Response
    {
        $this->normalizeApprovalSearch($request);
        return $this->run($request, function () use ($request): array {
            $user = $this->assertPermission($request, 'operations manager retention stop approvals view');
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\OperationsManagerRetentionApprovalController::class,
                'stopList'
            );
            $rows = array_map(
                fn (array $row): array => $this->retentionStopDto($row, $user),
                $this->rows($body)
            );
            $filters = $request->validate([
                'q' => ['nullable', 'string', 'max:120'],
            ]);
            $search = trim((string) ($filters['q'] ?? ''));
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $rows = array_values(array_filter($rows, static function (array $row) use ($needle): bool {
                    $encoded = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    return is_string($encoded) && str_contains(mb_strtolower($encoded), $needle);
                }));
            }
            [$items, $pagination] = $this->paginate($rows, $request);

            return [
                'module' => 'retention-requests',
                'items' => $items,
                'pagination' => $pagination,
            ];
        });
    }

    public function retentionStopShow(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $user = $this->assertPermission($request, 'operations manager retention stop approvals view');
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\OperationsManagerRetentionApprovalController::class,
                'stopShow',
                ['id' => $id]
            );
            $row = $body['data'] ?? $body['item'] ?? $body;
            if (! is_array($row)) throw new ModelNotFoundException();

            return [
                'module' => 'retention-requests',
                'item' => $this->retentionStopDto($row, $user),
            ];
        });
    }

    public function retentionStopAct(Request $request, int $id, string $action): Response
    {
        return $this->run($request, function () use ($request, $id, $action): array {
            if (! in_array($action, ['approve', 'reject'], true)) throw new ModelNotFoundException();
            $permission = $action === 'approve'
                ? 'operations manager retention stop approvals approve'
                : 'operations manager retention stop approvals reject';
            $this->assertPermission($request, $permission);
            $method = $action === 'approve' ? 'stopApprove' : 'stopReject';
            $body = $this->invokeSource(
                $request,
                \App\Http\Controllers\Employee_Pages\OperationsManagerRetentionApprovalController::class,
                $method,
                ['id' => $id]
            );

            return [
                'module' => 'retention-requests',
                'id' => $id,
                'action' => $action,
                'message' => is_string($body['message'] ?? null) ? $body['message'] : 'Decision saved.',
            ];
        });
    }

    public function index(Request $request, string $module): Response
    {
        $this->normalizeApprovalSearch($request);
        return $this->run($request, function () use ($request, $module): array {
            $definition = $this->definition($module);
            $user = $this->assertModulePermission($request, $definition, 'view');
            if ($module === 'benefit-advance') {
                $pageData = $this->benefitAdvanceApprovalPageData($request);
                $paginator = $pageData['requests'] ?? null;
                if (! $paginator instanceof LengthAwarePaginator) {
                    throw new \Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException();
                }
                $items = array_map(
                    fn (BenefitAdvanceRequest $filing): array => $this->approvalDto($filing->toArray(), $definition, $user),
                    $paginator->items(),
                );

                return [
                    'module' => $module,
                    'items' => $items,
                    'pagination' => [
                        'page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                    ],
                ];
            }
            $body = $this->invokeSource($request, $definition['controller'], $definition['list']);
            $rows = $this->rows($body);
            $filters = $request->validate([
                'q' => ['nullable', 'string', 'max:120'],
            ]);
            $search = trim((string) ($filters['q'] ?? ''));
            $rows = array_map(fn (array $row): array => $this->approvalDto($row, $definition, $user), $rows);
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $rows = array_values(array_filter($rows, static function (array $row) use ($needle): bool {
                    $encoded = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    return is_string($encoded) && str_contains(mb_strtolower($encoded), $needle);
                }));
            }
            [$items, $pagination] = $this->paginate($rows, $request);

            return [
                'module' => $module,
                'items' => $items,
                'pagination' => $pagination,
            ];
        });
    }

    public function show(Request $request, string $module, int $id): Response
    {
        return $this->run($request, function () use ($request, $module, $id): array {
            $definition = $this->definition($module);
            $user = $this->assertModulePermission($request, $definition, 'view');

            if ($module === 'benefit-advance') {
                $filing = $this->benefitAdvanceApprovalRecord($request, $id);

                return ['module' => $module, 'item' => $this->approvalDto($filing->toArray(), $definition, $user)];
            }

            if ($module === 'company-loan') {
                $request->query->set('status', 'all');
                $body = $this->invokeSource($request, $definition['controller'], $definition['list']);
                $row = collect($this->rows($body))->first(fn (array $candidate): bool => (int) ($candidate['id'] ?? 0) === $id);
                if (! is_array($row)) throw new ModelNotFoundException();
            } else {
                $parameters = ['id' => $id];
                if (isset($definition['model'])) {
                    /** @var Model $model */
                    $model = app($definition['model'])->newQuery()->findOrFail($id);
                    $parameters = [$definition['model_parameter'] => $model];
                }
                $body = $this->invokeSource($request, $definition['controller'], $definition['show'], $parameters);
                $row = $body['data'] ?? $body['item'] ?? $body;
                if (! is_array($row)) throw new ModelNotFoundException();
            }

            return ['module' => $module, 'item' => $this->approvalDto($row, $definition, $user)];
        });
    }

    public function attachment(Request $request, string $module, int $id): Response
    {
        $definition = $this->definition($module);
        $this->assertModulePermission($request, $definition, 'view');
        [$controller, $action] = match ($module) {
            'cash-advance' => [
                \App\Http\Controllers\Employee_Pages\OperationsManagerCashAdvanceApprovalController::class,
                'letter',
            ],
            'company-loan' => [
                \App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanApprovalController::class,
                'letter',
            ],
            'account-charge' => [
                \App\Http\Controllers\Pages\Transactions\GeneralChargeAuthorizationController::class,
                'departmentAttachment',
            ],
            default => throw new ModelNotFoundException(),
        };

        return $this->invokeSourceResponse($request, $controller, $action, ['id' => $id]);
    }

    public function travelPassDownload(Request $request, int $id): Response
    {
        try {
            $definition = $this->definition('travel-pass');
            $this->assertModulePermission($request, $definition, 'view');
            $response = $this->invokeSourceResponse(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeTravelPassApprovalController::class,
                'download',
                ['id' => $id],
            );
            $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
            if ($response->getStatusCode() >= 400 || ! str_contains($contentType, 'pdf')) {
                return $response->getStatusCode() >= 400
                    ? $response
                    : $this->responder->error('', 503);
            }

            $response->headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
            $response->headers->set('Vary', 'Authorization');
            $response->headers->set('X-Content-Type-Options', 'nosniff');

            return $response;
        } catch (Throwable $exception) {
            if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
            if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
            if ($exception instanceof ModelNotFoundException) return $this->responder->error('', 404);
            if ($exception instanceof QueryException) {
                report($exception);

                return $this->responder->error('', 503);
            }
            if ($exception instanceof HttpExceptionInterface) return $this->responder->error('', $exception->getStatusCode());

            report($exception);

            return $this->responder->error('', 500);
        }
    }

    public function governmentLoanAttachment(Request $request, int $loanId, int $attachmentId): Response
    {
        $definition = $this->definition('government-loans');
        $this->assertModulePermission($request, $definition, 'view');

        return $this->invokeSourceResponse(
            $request,
            $definition['controller'],
            'attachment',
            ['loanId' => $loanId, 'attachmentId' => $attachmentId],
        );
    }

    public function act(Request $request, string $module, int $id, string $action): Response
    {
        return $this->run($request, function () use ($request, $module, $id, $action): array {
            if (! in_array($action, ['approve', 'reject'], true)) throw new ModelNotFoundException();
            $definition = $this->definition($module);
            $this->assertModulePermission($request, $definition, $action);
            $method = $action === 'approve' ? $definition['approve_action'] : $definition['reject_action'];
            if ($module === 'benefit-advance') {
                $approver = $this->contextResolver->requireEmployee($request);
                $user = $this->contextResolver->requireUser($request);
                $validated = $action === 'approve'
                    ? $request->validate(['remarks' => ['nullable', 'string', 'max:2000']])
                    : $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:2000']]);
                $filing = \Illuminate\Support\Facades\DB::transaction(function () use ($id, $approver, $user, $validated, $action): BenefitAdvanceRequest {
                    $filing = $this->assignedPendingBenefitAdvance($id, $approver, true);
                    if ($action === 'approve') {
                        $remarks = trim((string) ($validated['remarks'] ?? '')) ?: null;
                        $filing->update([
                            'department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_APPROVED,
                            'department_approved_by_employee_id' => (int) $approver->id,
                            'department_approved_at' => now(),
                            'department_approval_remarks' => $remarks,
                        ]);
                        app(BenefitAdvanceHistoryWriter::class)->write(
                            $filing,
                            'department_approved',
                            'Department approver approved the request and forwarded it to HR/Payroll.',
                            ['department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_PENDING],
                            ['department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_APPROVED, 'department_approval_remarks' => $remarks],
                            (int) $user->getKey(),
                        );
                    } else {
                        $reason = trim((string) $validated['rejection_reason']);
                        $filing->update([
                            'status' => BenefitAdvanceRequest::STATUS_REJECTED,
                            'department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_REJECTED,
                            'department_rejected_by_employee_id' => (int) $approver->id,
                            'department_rejected_at' => now(),
                            'department_approval_remarks' => $reason,
                            'rejection_reason' => $reason,
                        ]);
                        app(BenefitAdvanceHistoryWriter::class)->write(
                            $filing,
                            'department_rejected',
                            'Department approver disapproved the request: '.$reason,
                            ['status' => BenefitAdvanceRequest::STATUS_PENDING, 'department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_PENDING],
                            [
                                'status' => BenefitAdvanceRequest::STATUS_REJECTED,
                                'department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_REJECTED,
                                'department_rejected_by_employee_id' => (int) $approver->id,
                                'department_rejected_at' => now()->toDateTimeString(),
                                'rejection_reason' => $reason,
                            ],
                            (int) $user->getKey(),
                        );
                    }
                    return $filing->fresh([
                        'employee.department',
                        'employee.branchDetail',
                        'employee.position',
                        'departmentApprover.position',
                        'histories.actorUser',
                    ]);
                }, 3);

                return [
                    'module' => $module,
                    'id' => $id,
                    'action' => $action,
                    'message' => $action === 'approve'
                        ? 'Request approved and forwarded to HR/Payroll.'
                        : 'Request disapproved.',
                    'item' => $this->approvalDto(
                        $filing->toArray(),
                        $definition,
                        $user,
                    ),
                ];
            }
            $parameters = ['id' => $id];
            if (isset($definition['model'])) {
                /** @var Model $model */
                $model = app($definition['model'])->newQuery()->findOrFail($id);
                $parameters = [$definition['model_parameter'] => $model];
            }
            $body = $this->invokeSource($request, $definition['controller'], $method, $parameters);
            $message = is_string($body['message'] ?? null) ? $body['message'] : 'Approval decision saved.';

            return ['module' => $module, 'id' => $id, 'action' => $action, 'message' => $message];
        });
    }

    private function requireApproverContext(Request $request): UserModel
    {
        $user = $this->contextResolver->requireUser($request);
        $this->contextResolver->requireEmployee($request);

        return $user;
    }

    private function assertPermission(Request $request, string $permission): UserModel
    {
        $user = $this->requireApproverContext($request);
        if (! $this->can($user, $permission)) throw new AuthorizationException();

        return $user;
    }

    private function assertModulePermission(Request $request, array $definition, string $key): UserModel
    {
        $user = $this->requireApproverContext($request);
        if (! $this->can($user, $definition[$key])) throw new AuthorizationException();

        return $user;
    }

    private function can(UserModel $user, string $permission): bool
    {
        return $user->can($permission) === true;
    }

    private function definition(string $module): array
    {
        if (! isset(self::MODULES[$module])) throw new ModelNotFoundException();

        return self::MODULES[$module];
    }

    private function invokeSource(Request $request, string $controllerClass, string $action, array $parameters = []): array
    {
        $user = $this->contextResolver->requireUser($request);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $previousResolver = $request->getUserResolver();
        $guard->setUser($user);
        $request->setUserResolver(static fn () => $user);
        try {
            $source = app()->call([app($controllerClass), $action], array_merge(['request' => $request], $parameters));
        } finally {
            $request->setUserResolver($previousResolver);
            if ($previousUser) $guard->setUser($previousUser);
            elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
        }

        if (! $source instanceof JsonResponse) throw new \Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException();
        $body = $source->getData(true);
        if ($source->getStatusCode() >= 400) {
            if ($source->getStatusCode() === 422) {
                throw ValidationException::withMessages(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']]);
            }
            throw new \Symfony\Component\HttpKernel\Exception\HttpException($source->getStatusCode());
        }
        if (($body['status'] ?? true) === false || ($body['success'] ?? true) === false) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403);
        }

        return is_array($body) ? $body : [];
    }

    /** Apply the same SFCHR filters and assignment visibility as the web approval page. */
    private function benefitAdvanceApprovalPageData(Request $request): array
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'forwarded', 'rejected', 'all'])],
            'q' => ['nullable', 'string', 'max:120'],
            'payroll_year' => ['nullable', 'integer', 'between:2000,2100'],
            'advance_month' => ['nullable', 'integer', 'between:1,12'],
            // The mobile approvals list uses 20 rows per page by default.
            'per_page' => ['nullable', Rule::in([10, 20, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $approver = $this->contextResolver->requireEmployee($request);
        $status = $filters['status'] ?? 'pending';
        $query = BenefitAdvanceRequest::query()->with([
            'employee.department',
            'employee.branchDetail',
            'employee.position',
            'departmentApprover.position',
            'histories.actorUser',
        ]);
        DepartmentApproverVisibility::constrain(
            $query,
            $approver,
            'employee_id',
            'id',
            'benefit_advance_requests.created_at',
            ['department_approver_employee_id'],
        );
        $search = trim((string) ($filters['q'] ?? ''));
        $query
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($matches) use ($search): void {
                    $like = '%'.$search.'%';
                    $matches->where('employee_name_snapshot', 'like', $like)
                        ->orWhere('employee_code_snapshot', 'like', $like)
                        ->orWhere('department_name_snapshot', 'like', $like)
                        ->orWhere('branch_name_snapshot', 'like', $like);
                    $requestNumber = ltrim($search, '#');
                    if ($requestNumber !== '' && ctype_digit($requestNumber)) {
                        $matches->orWhere('benefit_advance_requests.id', (int) $requestNumber);
                    }
                });
            })
            ->when(isset($filters['payroll_year']), function ($q) use ($filters): void {
                $year = (int) $filters['payroll_year'];
                $q->where(function ($yearQuery) use ($year): void {
                    $yearQuery->where('payroll_year', $year)
                        ->orWhere(function ($legacy) use ($year): void {
                            $legacy->whereNull('payroll_year')->whereYear('benefit_advance_requests.created_at', $year);
                        });
                });
            })
            ->when(isset($filters['advance_month']), fn ($q) => $q->where('advance_month', (int) $filters['advance_month']))
            ->when($status === 'pending', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_PENDING)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_PENDING))
            ->when($status === 'forwarded', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_PENDING)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED))
            ->when($status === 'rejected', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_REJECTED));
        $perPage = (int) ($filters['per_page'] ?? 10);
        $requests = $query->latest('id')->paginate($perPage, ['*'], 'page', (int) ($filters['page'] ?? 1));
        return ['requests' => $requests];
    }

    private function benefitAdvanceApprovalRecord(Request $request, int $id): BenefitAdvanceRequest
    {
        $approver = $this->contextResolver->requireEmployee($request);
        $query = BenefitAdvanceRequest::query()->with([
            'employee.department',
            'employee.branchDetail',
            'employee.position',
            'departmentApprover.position',
            'histories.actorUser',
        ])->whereKey($id);
        DepartmentApproverVisibility::constrain(
            $query,
            $approver,
            'employee_id',
            'id',
            'benefit_advance_requests.created_at',
            ['department_approver_employee_id'],
        );

        return $query->firstOrFail();
    }

    private function assignedPendingBenefitAdvance(int $id, EmployeeModel $approver, bool $lock): BenefitAdvanceRequest
    {
        $query = BenefitAdvanceRequest::query()
            ->where('status', BenefitAdvanceRequest::STATUS_PENDING)
            ->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_PENDING)
            ->whereKey($id);
        DepartmentApproverVisibility::constrain(
            $query,
            $approver,
            'employee_id',
            'id',
            'benefit_advance_requests.created_at',
            ['department_approver_employee_id'],
        );
        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    private function invokeWebAction(Request $request, string $controllerClass, string $action, array $parameters = []): mixed
    {
        $user = $this->contextResolver->requireUser($request);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $previousResolver = $request->getUserResolver();
        $guard->setUser($user);
        $request->setUserResolver(static fn () => $user);
        try {
            return app()->call(
                [app($controllerClass), $action],
                array_merge(['request' => $request], $parameters),
            );
        } finally {
            $request->setUserResolver($previousResolver);
            if ($previousUser) $guard->setUser($previousUser);
            elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
        }
    }

    private function invokeSourceResponse(Request $request, string $controllerClass, string $action, array $parameters = []): Response
    {
        $user = $this->contextResolver->requireUser($request);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $previousResolver = $request->getUserResolver();
        $guard->setUser($user);
        $request->setUserResolver(static fn () => $user);
        try {
            $source = app()->call([app($controllerClass), $action], $parameters);
        } finally {
            $request->setUserResolver($previousResolver);
            if ($previousUser) $guard->setUser($previousUser);
            elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
        }

        if (! $source instanceof Response) throw new \Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException();

        return $source;
    }

    private function rows(array $body): array
    {
        $rows = $body['data'] ?? $body['items'] ?? $body['results'] ?? [];
        if (! is_array($rows)) return [];
        if (! array_is_list($rows)) return [$rows];

        return array_values(array_filter($rows, 'is_array'));
    }

    private function approvalDto(array $row, array $definition, UserModel $user): array
    {
        $safe = $this->pickRecursive($row);
        if (is_array($row['supporting_document'] ?? null)) {
            $originalName = $row['supporting_document']['original_filename'] ?? null;
            $safe['has_supporting_document'] = is_string($originalName) && $originalName !== '';
            if ($safe['has_supporting_document']) $safe['supporting_document_name'] = $originalName;
        }
        if (is_string($row['letter_name'] ?? null) && $row['letter_name'] !== '') {
            $safe['has_company_loan_letter'] = true;
            $safe['company_loan_letter_name'] = $row['letter_name'];
        }
        if (is_array($row['employee'] ?? null)) {
            $employee = $row['employee'];
            if (! isset($safe['employee_name'])) {
                $safe['employee_name'] = trim(implode(' ', array_filter([
                    $employee['fname'] ?? null,
                    $employee['mname'] ?? null,
                    $employee['lname'] ?? null,
                ], static fn ($part): bool => is_string($part) && trim($part) !== '')));
                if ($safe['employee_name'] === '' && is_string($employee['full_name'] ?? null)) $safe['employee_name'] = $employee['full_name'];
            }
            if (! isset($safe['employee_code']) && is_string($employee['ecode'] ?? null)) $safe['employee_code'] = $employee['ecode'];
            $departmentName = $employee['department']['name'] ?? null;
            if (is_string($departmentName) && $departmentName !== ''
                && (! isset($safe['department']) || is_numeric((string) $safe['department']))) {
                $safe['department'] = $departmentName;
            }
            $branchName = $employee['branch_detail']['name'] ?? null;
            if (is_string($branchName) && $branchName !== ''
                && (! isset($safe['branch']) || is_numeric((string) $safe['branch']))) {
                $safe['branch'] = $branchName;
            }
            $positionTitle = $employee['position']['title'] ?? null;
            if (is_string($positionTitle) && $positionTitle !== ''
                && (! isset($safe['designation']) || is_numeric((string) $safe['designation']))) {
                $safe['designation'] = $positionTitle;
            }
        }
        if (! isset($safe['employee_name']) && is_string($row['employee'] ?? null)) {
            $safe['employee_name'] = $row['employee'];
        }
        // A numeric foreign key is not a human-readable branch, department, or position.
        foreach (['branch', 'department', 'designation'] as $referenceField) {
            if (isset($safe[$referenceField]) && is_numeric((string) $safe[$referenceField])) {
                unset($safe[$referenceField]);
            }
        }
        $safe['status'] = $safe['status']
            ?? $safe['request_status']
            ?? $safe['operations_manager_status']
            ?? $safe['department_approval_status']
            ?? 'pending';
        $status = strtolower((string) ($safe['status'] ?? $safe['request_status'] ?? ''));
        $departmentStatus = strtolower((string) ($safe['department_approval_status'] ?? ''));
        $sourceCanApprove = (bool) ($safe['can_approve'] ?? $safe['can_act'] ?? match ($definition['title']) {
            'Travel Pass' => $status === 'pending',
            'Locator Slip Approvals' => $status === 'pending',
            'Government Loan Approvals' => $status === \App\Models\GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
            'Account Charge Approvals' => $departmentStatus === 'pending',
            'Company Loan Request' => $status === 'pending' && $departmentStatus === 'pending',
            '13th Month Advance Approvals' => $status === 'pending' && $departmentStatus === 'pending',
            default => false,
        });
        $sourceCanReject = (bool) ($safe['can_reject'] ?? $safe['can_disapprove'] ?? $safe['can_act'] ?? match ($definition['title']) {
            'Travel Pass' => $status === 'pending',
            'Locator Slip Approvals' => $status === 'pending',
            'Government Loan Approvals' => $status === \App\Models\GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
            'Account Charge Approvals' => $departmentStatus === 'pending',
            'Company Loan Request' => $status === 'pending' && $departmentStatus === 'pending',
            '13th Month Advance Approvals' => $status === 'pending' && $departmentStatus === 'pending',
            default => false,
        });
        $safe['can_approve'] = $sourceCanApprove && $user->can($definition['approve']) === true;
        $safe['can_reject'] = $sourceCanReject && $user->can($definition['reject']) === true;

        return $safe;
    }

    private function retentionStopDto(array $row, UserModel $user): array
    {
        $safe = $this->pickRecursive($row);
        if (! isset($safe['employee_name']) && is_string($row['employee'] ?? null)) {
            $safe['employee_name'] = $row['employee'];
        }
        $pending = ($safe['status'] ?? null) === \App\Models\EmployeeRetentionStopRequest::STATUS_PENDING_MANAGER;
        $safe['can_approve'] = $pending && $this->can($user, 'operations manager retention stop approvals approve');
        $safe['can_reject'] = $pending && $this->can($user, 'operations manager retention stop approvals reject');

        return $safe;
    }

    private function pickRecursive(array $row): array
    {
        $safe = [];
        foreach ($row as $key => $value) {
            if (! is_string($key) || ! in_array($key, self::SAFE_FIELDS, true)) continue;
            if (is_array($value)) {
                if (array_is_list($value)) {
                    $safe[$key] = array_map(fn ($item) => is_array($item) ? $this->pickRecursive($item) : (is_scalar($item) || $item === null ? $item : null), $value);
                } else {
                    $safe[$key] = $this->pickRecursive($value);
                }
            } elseif (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }

    /**
     * Several existing web approval list controllers read the q filter directly.
     * Normalize an omitted mobile search filter before invoking those controllers,
     * while leaving supplied values intact for normal validation.
     */
    private function normalizeApprovalSearch(Request $request): void
    {
        if (! array_key_exists('q', $request->query->all())) {
            $request->query->set('q', '');
        }
    }

    private function paginate(array $rows, Request $request): array
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 20);
        $total = count($rows);

        return [array_slice($rows, ($page - 1) * $perPage, $perPage), [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]];
    }

    private function run(Request $request, callable $action): Response
    {
        try {
            return $this->responder->success($action());
        } catch (Throwable $exception) {
            if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
            if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
            if ($exception instanceof ValidationException) return $this->responder->validation($exception->errors());
            if ($exception instanceof ModelNotFoundException) return $this->responder->error('', 404);
            if ($exception instanceof QueryException) {
                report($exception);

                return $this->responder->error('', 503);
            }
            if ($exception instanceof HttpExceptionInterface) return $this->responder->error('', $exception->getStatusCode());

            report($exception);

            return $this->responder->error('', 500);
        }
    }
}
