<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\BenefitAdvanceRequest;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\GovernmentLoanAgency;
use App\Models\LeaveFile;
use App\Models\LeaveFilingSubmission;
use App\Models\ServiceChargeFiling;
use App\Models\TravelPass;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\BenefitAdvanceCalculationService;
use App\Services\BenefitAdvanceHistoryWriter;
use App\Services\BenefitAdvancePrintService;
use App\Services\ThirteenthMonthPayAccrualService;
use App\Services\CashAdvancePurposeService;
use App\Services\DTR\EmployeeScheduleResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Employee mobile filing API. Reads and writes are delegated to the existing
 * SFCHR JSON filing actions after the token identity, employee permission,
 * memo policy, and ownership boundary have been checked here. No web route,
 * session, redirect, or CSRF middleware is dispatched for these calls.
 */
final class EmployeeFilingApiController
{
    private const SERVICES = [
        'leave' => [
            'label' => 'Leave Request',
            'view' => ['view employee leave'],
            'create' => 'create employee leave',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class,
            'list' => 'list', 'show' => 'details', 'store' => 'store',
        ],
        'monetization' => [
            'label' => 'Leave Monetization',
            'view' => ['view employee monetization'],
            'create' => 'create employee monetization',
            'controller' => \App\Http\Controllers\Employee_Pages\MonetizationController::class,
            'list' => 'history', 'show' => 'show', 'store' => 'submit',
        ],
        'travel-pass' => [
            'label' => 'Travel Pass',
            'view' => ['employee travel pass filing'],
            'create' => 'employee travel pass filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class,
            'list' => 'list', 'store' => 'store',
        ],
        'travel-order' => [
            'label' => 'Travel Order',
            'view' => ['employee filling travel order'],
            'create' => 'employee filling travel order',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'cancel' => 'destroy',
        ],
        'overtime-claim' => [
            'label' => 'Overtime Claim',
            'view' => ['view employee overtime claim'],
            'create' => 'claim employee overtime claim',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimController::class,
            'list' => 'list', 'show' => 'showClaimModal', 'cancel' => 'destroy',
        ],
        'official-business' => [
            'label' => 'Official Business',
            'view' => ['view employee official business'],
            'create' => 'employee filling official business',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'cancel' => 'delete', 'download' => 'download',
        ],
        'overtime-request' => [
            'label' => 'Overtime Request',
            'view' => ['view employee overtime request'],
            'create' => 'employee filling overtime request',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'cancel' => 'destroy',
        ],
        'cash-advance' => [
            'label' => 'Cash Advance',
            'view' => ['view employee cash advance'],
            'create' => 'employee cash advance filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeCashAdvanceController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'download' => 'download',
        ],
        'company-loan' => [
            'label' => 'Company Loans',
            'view' => ['view employee company loans'],
            'create' => 'employee company loan filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'download' => 'download',
        ],
        'benefit-advance' => [
            'label' => '13th Month Advance',
            'view' => ['view employee benefit advance'],
            'create' => 'employee benefit advance filing',
            'list' => 'index', 'store' => 'store',
        ],
        'government-loan' => [
            'label' => 'Government Loan',
            'view' => ['employee government loan view', 'employee government loan filing'],
            'create' => 'employee government loan filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'download' => 'download',
        ],
        'retention-filing' => [
            'label' => 'Retention Filing',
            'view' => ['employee retention filing'],
            'create' => 'employee retention filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'preview' => 'preview', 'download' => 'download',
        ],
        'retention-withdrawal' => [
            'label' => 'Retention Withdrawal',
            'view' => ['employee retention withdrawal filing'],
            'create' => 'employee retention withdrawal filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class,
            'list' => 'list', 'store' => 'store', 'download' => 'download',
        ],
        'service-charge' => [
            'label' => 'Service Charge Filing',
            'view' => ['employee service charge filing view'],
            'create' => 'employee service charge filing create',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeServiceChargeFilingController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store',
        ],
        'locator-slip' => [
            'label' => 'Locator Slip',
            'view' => ['view employee locator slip'],
            'create' => 'employee filling locator slip',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeLocatorSlipController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'cancel' => 'cancel', 'download' => 'download',
        ],
    ];

    public function leaveFilingMode(Request $request): Response
    {
        try {
            // The SFCHR web Leave routes authorize this page by the assigned
            // Leave permission and the linked employee account. Do not apply
            // the mobile-wide memo restriction policy here: it is not part of
            // the web Leave workflow and can turn a valid filing setup into a
            // 503 when memo data is unavailable.
            $this->authorizeLeaveWebPermission($request, 'view employee leave');
            $this->contextResolver->requireEmployee($request);

            // The main employee page now always uses Leave Type Setup. The
            // catalog reports whether this employee's policy is ready and
            // disables submission until HR initializes the current year.
            return $this->responder->success(['workflow' => 'adopted']);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveCatalog(Request $request): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'view');
            $source = $this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'catalog',
            );
            if (! $source instanceof JsonResponse || $source->getStatusCode() >= 300) {
                return $this->adoptedLeaveJson($source);
            }

            // Keep the mobile catalog tied to the same employee-bound account
            // and permission checks as the web filing page. The app uses this
            // record for its employee banner and must not infer write access
            // from page visibility alone.
            $body = $source->getData(true);
            $data = is_array($body) ? $body : [];
            $employee = $this->contextResolver->requireEmployee($request);
            $user = $this->contextResolver->requireUser($request);
            $hasCreatePermission = $user->can('create employee leave') === true;
            $policyReady = ($data['policy_ready'] ?? false) === true;
            $canSubmit = $hasCreatePermission && $policyReady;
            $data['employee'] = [
                'id' => (int) $employee->id,
                'name' => (string) $employee->full_name,
                'code' => (string) ($employee->ecode ?? ''),
            ];
            $data['filing_date'] = now(config('app.timezone', 'Asia/Manila'))->toDateString();
            $data['can_submit'] = $canSubmit;
            $data['submission_available'] = $canSubmit;
            $data['submission_unavailable_reason'] = $canSubmit
                ? null
                : (! $policyReady
                    ? 'HR must initialize your leave credit policy for this year before you can file a new leave request.'
                    : (! $hasCreatePermission
                        ? 'Your assigned SFCHR role can view Leave but does not include permission to submit requests.'
                        : 'Leave submission is restricted for this account. Contact an administrator.'));

            return $this->responder->success($data);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeavePreview(Request $request): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'view');
            return $this->adoptedLeaveJson($this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'preview',
            ));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveSubmit(Request $request): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'create');
            return $this->adoptedLeaveJson($this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'submit',
            ));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveHistory(Request $request): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'view');
            $source = $this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'history',
            );
            if (! $source instanceof JsonResponse || $source->getStatusCode() >= 300) {
                return $this->adoptedLeaveJson($source);
            }
            $body = $source->getData(true);
            $rows = is_array($body['applications'] ?? null) ? $body['applications'] : [];
            $items = array_map(fn (array $row): array => $this->adoptedLeaveHistoryDto($row, $request), $rows);

            return $this->responder->success(['items' => $items]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveCancel(Request $request, int $submissionId): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'create');
            $submission = $this->ownedAdoptedLeaveSubmission($request, $submissionId);
            return $this->adoptedLeaveJson($this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'cancel',
                ['submission' => $submission],
            ));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveRevalidate(Request $request, int $submissionId): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'create');
            $submission = $this->ownedAdoptedLeaveSubmission($request, $submissionId);
            return $this->adoptedLeaveJson($this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'revalidate',
                ['submission' => $submission],
            ));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveDocument(Request $request, int $submissionId, int $documentId): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'view');
            $submission = $this->ownedAdoptedLeaveSubmission($request, $submissionId);
            $source = $this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'download',
                ['submission' => $submission, 'document' => $documentId],
            );
            return $this->adoptedLeaveDownload($source);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function adoptedLeaveFormDownload(Request $request, int $submissionId): Response
    {
        try {
            $this->assertAdoptedLeaveAccess($request, 'print');
            $submission = $this->ownedAdoptedLeaveSubmission($request, $submissionId);
            $source = $this->invoke(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeAdoptedLeaveFilingController::class,
                'downloadForm',
                ['submission' => $submission],
            );
            return $this->adoptedLeaveDownload($source);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    /** Source DTO keys only; model attributes and internal account IDs are omitted. */
    private const SAFE_KEYS = [
        'id', 'items', 'pagination', 'page', 'per_page', 'total', 'last_page',
        'filing_date', 'filingdate', 'filling_date', 'date_applied', 'slip_date', 'requested_at', 'created_at',
        'inclusive_from', 'inclusive_to', 'inclusive_date', 'travel_date', 'travel_from', 'travel_to',
        'date', 'purpose', 'reason', 'request_reason', 'leave_type', 'leave_type_other',
        'duration_type', 'duration_label', 'number_of_working_days', 'noworkday', 'nwd', 'leave_days',
        'paid_leave_placement', 'eligible', 'work_date', 'requested_paid_half', 'final_paid_half',
        'requested_label', 'final_label', 'first_half_classification', 'second_half_classification', 'approved_at',
        'status', 'approval_status', 'department_approval_status', 'operations_manager_status',
        'department_approver_name', 'hr_approver_name',
        'origin', 'destination', 'destination_from', 'placevisit', 'driver', 'vehicle_plate', 'time_out', 'time_in',
        'slip_type', 'time_from', 'time_to', 'department_approval_remarks',
        'am_in', 'am_out', 'pm_in', 'pm_out', 'ot_start_at', 'ot_end_at', 'segments', 'ot_segments', 'daily_schedules',
        'itineraries', 'passengers', 'target_accomplishment', 'is_payrollable', 'allowance_type',
        'allowance_rate', 'allowance_days', 'allowance_amount', 'allowance_remarks',
        'requested_amount', 'approved_amount', 'requested_principal', 'requested_term_months',
        'approved_term_months', 'payable_term_months', 'monthly_amortization', 'purpose_specify',
        'purpose_name_snapshot', 'purpose_is_priority_snapshot', 'filing_gate_status', 'filing_gate_label',
        'held_at', 'has_letter', 'letter_name', 'coverage_type', 'selected_periods', 'start_month',
        'remaining_balance', 'base_deduction', 'current_additional_deduction', 'pending_additional_deduction_request',
        'deduction_method', 'deduction_type', 'deduction_amount', 'deduction_percentage',
        'deduction_frequency', 'payroll_coverage_type', 'end_month', 'end_year', 'end_pay_period',
        'reference_no', 'withdrawal_type', 'available_balance', 'settings', 'balance', 'released', 'claimed', 'reserved', 'amount', 'accrual_data_available', 'available_periods', 'department_approver_employee_id', 'explicitly_ended',
        'can_choose_outcome', 'can_continue', 'can_end', 'balance_only', 'label', 'name', 'code',
        'employee_id', 'employee_name', 'employee_position', 'position', 'position_name', 'department', 'branch', 'branch_name',
        'designation', 'signature', 'message', 'fields', 'options',
        'required', 'type', 'max_length', 'min', 'max', 'enum', 'children', 'value', 'active', 'default',
        'application_date', 'requested_principal', 'employee_remarks', 'agency', 'loan_type',
        'requested_amount', 'withdrawal_type', 'retention_setting_id', 'effective_retention_end_date',
        'filing_status', 'filing_open', 'eligible_terms', 'maximum_term_months', 'available',
        'service_charge_amount', 'payroll_period_id', 'payroll_period', 'payroll_month', 'payroll_year',
        'schedule_type', 'period', 'payroll_period_text', 'applied_to_payroll', 'can_edit', 'can_cancel',
        'department_approver', 'department_approver_available', 'department_approver_reason',
        'can_view', 'can_submit', 'service', 'title', 'warning', 'credit_year', 'domain_version',
        'as_of_date', 'configured', 'buckets', 'vl', 'sl', 'sil', 'remaining', 'available_to_file',
        'available_vl', 'available_sl', 'available_sil', 'remaining_vl', 'remaining_sl', 'remaining_sil',
        'reserved_vl', 'reserved_sl', 'reserved_sil', 'paid', 'unpaid', 'total', 'other', 'paid_total',
        'number_of_working_days', 'funding', 'duration_type', 'duration_label', 'available_to_file',
        'display_name', 'persisted', 'reference', 'data',
        'leave_types', 'conditional_fields', 'duration_types', 'duration_restrictions', 'payable_terms',
        'purposes', 'requires_specify', 'agencies', 'loan_types', 'employees', 'preview_available',
        'leave_spent_vacation', 'leave_spent_vacation_note', 'leave_spent_sick', 'leave_spent_sick_note',
        'leave_spent_maternity_note', 'leave_spent_forced_note', 'leave_spent_other_note',
        'leave_type', 'leave_type_other', 'status', 'status_code', 'approval_status',
        'effective_status', 'dtr_effect', 'schedule_review', 'primary_funding_label',
        'approval_path', 'approval_profile', 'documents', 'documents_message', 'approval_history_message',
        'state', 'approver', 'state', 'reason', 'inclusive_from', 'inclusive_to',
        'retention_types', 'deduction_methods', 'deduction_frequencies', 'withdrawal_sources',
        'department_approver_status', 'operations_manager_status',
        'start', 'end', 'schedule', 'schedule_count', 'calculated_total', 'percentage_preview',
        'available_balance', 'default_setting_id', 'settings', 'reference_no', 'deduction_label',
        'coverage_label', 'deduction_period_label', 'deduction_start_label', 'deduction_end_label',
        'effective_end_label', 'end_period_options', 'status_label', 'balance_only', 'can_choose_outcome',
        'can_continue', 'can_end', 'explicitly_ended', 'start_year', 'start_month', 'start_pay_period',
        'end_year', 'end_month', 'end_pay_period', 'retention_type', 'payroll_coverage_type',
        'weekly_periods', 'regular_periods', 'auto_start_period', 'idempotency_key', 'filename',
        'full_name', 'position', 'sort_order',
        'editable', 'final_allowance_amount', 'approved_allowance_amount', 'allowance_rate',
        'allowance_days', 'allowance_amount', 'allowance_approval_remarks', 'allowance_approved_by',
        'allowance_approved_at', 'allowance_applied_to_payroll',
        'inclusive_date', 'inclusive_hours', 'target', 'accomplishment', 'is_claim_editable',
        'can_delete', 'filed_by', 'immediate_superior', 'hrad', 'approved_by',
        'operations_manager_name', 'department_approver_name', 'department_approved_by_name',
        'hr_approver_name', 'final_funding', 'requested_funding', 'funding_display', 'primary_funding',
        'primary_funding_label', 'authoritative_number_of_working_days', 'workday_breakdown', 'purpose',
        'employee_remarks', 'agency_name', 'loan_type_name', 'application_reference', 'application_date',
        'requested_principal', 'requested_term_months', 'approved_term_months', 'approved_at',
        'department_approved_at', 'rejected_reason', 'remarks', 'department_approval_remarks',
        'additional_deduction_requests', 'requested_effective_period', 'requested_effective_period_label',
        'employee_reason', 'approved_effective_period_label', 'rejection_reason', 'reviewer_remarks',
        'requested_at', 'action', 'description', 'actor', 'balance_source', 'current_balance',
        'filing_open', 'employee_filing_open', 'approval_gate_open', 'requires_attachment', 'max_size_mb',
        'allowed_mime_types', 'allowed_extensions', 'max_size_kb', 'can_submit', 'submission_available', 'submission_unavailable_reason',
        'item_fields', 'options_key', 'allow_manual_passenger', 'min_items', 'max_items', 'visible_when', 'required_when', 'in', 'decimals', 'max', 'min',
        'bucket', 'requested_days', 'claim_year', 'version', 'snapshot', 'actions', 'payable',
        'remaining_after_request', 'available_before_request', 'existing_claim_count', 'existing_claim_days', 'estimated_gross',
        'monthly_salary', 'expected_half_benefit', 'approved_advance_amount', 'interest_amount', 'net_amount', 'payable_status',
        'actor_name', 'acted_at', 'stage', 'payroll_period_label', 'claimed_at', 'workflow_label', 'approval_history', 'can_claim', 'can_print', 'hr_remarks',
    ];

    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly EmployeePortalAccessPolicy $accessPolicy,
        private readonly EmployeePortalJsonResponder $responder,
        private readonly DepartmentApproverResolver $approverResolver,
    ) {}

    public function catalog(Request $request): Response
    {
        try {
            $user = $this->contextResolver->requireUser($request);
            $this->contextResolver->requireEmployee($request);
            $services = [];
            
            foreach (self::SERVICES as $key => $definition) {
                $viewPermission = $this->availablePermission($user, $definition['view']);
                $canView = $viewPermission !== null && $this->policyAllows($request, $viewPermission);
                if (! $canView) {
                    continue;
                }
                $hasCreatePermission = $key !== 'travel-pass'
                    && $user->can($definition['create']) === true
                    && $this->policyAllows($request, $definition['create']);
                $infrastructureReady = $this->submissionInfrastructureReady($key);
                $canSubmit = $infrastructureReady && $hasCreatePermission;
                $services[] = [
                    'service' => $key,
                    'title' => $definition['label'],
                    'can_view' => $canView,
                    'can_submit' => $canSubmit,
                    'submission_available' => $canSubmit,
                    'submission_unavailable_reason' => $canSubmit
                        ? null
                        : ($key === 'travel-pass'
                            ? 'Travel Pass requests are filed through the authorized SFCHR transaction workflow.'
                            : $this->submissionUnavailableReason($hasCreatePermission, $infrastructureReady)),
                ];
            }

            return $this->responder->success(['items' => $services]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function history(Request $request, string $service): Response
    {
        try {
            $definition = $this->definition($service);
            $this->authorize($request, $definition['view']);
            if ($service === 'leave') {
                return app(EmployeeLeaveApiController::class)->index($request);
            }
            if ($service === 'monetization') {
                // Monetization's web controller is not part of the API app.
                // Return the same employee-owned history rows directly from
                // its existing SFCHR table rather than turning a missing
                // controller class into a service-unavailable response.
                $employee = $this->contextResolver->requireEmployee($request);
                $items = DB::table('leave_monetization_applications')
                    ->where('employee_id', (int) $employee->id)
                    ->orderByDesc('id')
                    ->get()
                    ->map(static function (object $application): array {
                        return [
                            'id' => (int) $application->id,
                            'bucket' => (string) $application->bucket,
                            'requested_days' => $application->requested_days,
                            'claim_year' => (int) $application->claim_year,
                            'remarks' => (string) ($application->remarks ?? ''),
                            'status' => (string) $application->status,
                            'stage' => $application->status === 'pending' && $application->stage === 'head'
                                ? 'prepared' : (string) $application->stage,
                            'version' => (int) $application->version,
                            'created_at' => $application->created_at,
                            'can_cancel' => $application->status === 'pending',
                        ];
                    })->all();

                return $this->responder->success(['items' => $items]);
            }
            if ($service === 'benefit-advance') {
                $user = $this->contextResolver->requireUser($request);
                $pageData = $this->benefitAdvancePageData($request, history: true);
                $paginator = $pageData['requests'] ?? null;
                if (! $paginator instanceof LengthAwarePaginator) {
                    return $this->responder->error('', 503);
                }
                $items = array_map(
                    fn (BenefitAdvanceRequest $filing): array => $this->benefitAdvanceDto($filing, $request, $user),
                    $paginator->items(),
                );

                return $this->responder->success([
                    'items' => $items,
                    'pagination' => [
                        'page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                    ],
                ]);
            }

            $action = $definition['list'] ?? null;
            if (! is_string($action)) {
                return $this->responder->error('', 404);
            }
            $source = $this->invoke($request, $definition['controller'], $action);
            return $this->sourceResponse($source);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function show(Request $request, string $service, int $id): Response
    {
        try {
            $definition = $this->definition($service);
            $this->authorize($request, $definition['view']);
            if ($id < 1) {
                return $this->responder->validation(['id' => ['invalid']]);
            }
            if ($service === 'leave') {
                return $this->sourceResponseWithDownloadAccess(
                    $request,
                    $service,
                    app(EmployeeLeaveApiController::class)->show($request, $id),
                );
            }
            if ($service === 'monetization') {
                return $this->monetizationShow($request, $id);
            }
            if ($service === 'benefit-advance') {
                $employee = $this->contextResolver->requireEmployee($request);
                $user = $this->contextResolver->requireUser($request);
                $filing = BenefitAdvanceRequest::query()
                    ->where('employee_id', (int) $employee->id)
                    ->whereKey($id)
                    ->with(['histories.actorUser'])
                    ->firstOrFail();

                return $this->responder->success($this->benefitAdvanceDto($filing, $request, $user));
            }
            if ($service === 'travel-pass') {
                $employee = $this->contextResolver->requireEmployee($request);
                $row = TravelPass::query()
                    ->where(function ($query) use ($employee): void {
                        $query->where('employee_id', (int) $employee->id)
                            ->orWhereHas('passengers', fn ($passengers) => $passengers->where('employee_id', (int) $employee->id));
                    })
                    ->whereKey($id)
                    ->with([
                        'employee.position',
                        'employee.branchDetail',
                        'employee.department',
                        'branch',
                        'departmentApprover.position',
                        'departmentApprover.branchDetail',
                        'departmentApprover.department',
                        'tripOutGuard.position',
                        'tripInGuard.position',
                        'passengers.employee.position',
                    ])
                    ->first();

                return $row
                    ? $this->responder->success($this->withDownloadAccess(
                        $request,
                        $service,
                        $this->travelPassDetail($row),
                    ))
                    : $this->responder->error('', 404);
            }
            if ($service === 'retention-withdrawal') {
                $employee = $this->contextResolver->requireEmployee($request);
                $row = EmployeeRetentionWithdrawalRequest::query()->where('employee_id', (int) $employee->id)->whereKey($id)->first();
                return $row ? $this->responder->success($this->withDownloadAccess(
                    $request,
                    $service,
                    $this->sanitizeSourceData($row->toArray()),
                )) : $this->responder->error('', 404);
            }
            if ($service === 'service-charge') {
                $employee = $this->contextResolver->requireEmployee($request);
                $filing = ServiceChargeFiling::query()
                    ->where('employee_id', (int) $employee->id)
                    ->whereKey($id)
                    ->first();
                if (! $filing) return $this->responder->error('', 404);

                return $this->sourceResponseWithDownloadAccess($request, $service, $this->invoke(
                    $request,
                    $definition['controller'],
                    $definition['show'],
                    ['serviceCharge' => $filing],
                ));
            }

            $action = $definition['show'] ?? null;
            if (! is_string($action)) {
                return $this->responder->error('', 404);
            }
            return $this->sourceResponseWithDownloadAccess(
                $request,
                $service,
                $this->invoke($request, $definition['controller'], $action, ['id' => $id]),
            );
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function download(Request $request, string $service, int $id): Response
    {
        try {
            $permission = $this->downloadPermission($service);
            if ($permission === []) return $this->responder->error('', 404);
            $this->authorize($request, $permission);
            $definition = $this->definition($service);

            if ($service === 'travel-pass') {
                // Reuse the same Blade print form as the SFCHR webpage, then
                // render that view as a PDF for mobile preview and download.
                $source = $this->invoke(
                    $request,
                    $definition['controller'],
                    'print',
                    ['id' => $id],
                );
                if ($source instanceof View) {
                    $source = app(\App\Services\PdfDownloadService::class)->download(
                        $source->name(),
                        $source->getData(),
                        \App\Support\PdfFilename::make(['SFCHR', $service, 'ID', $id]),
                    );
                }
            } elseif ($service === 'leave') {
                // The web Leave download is model-bound (`LeaveFile $leave`),
                // and must stay owner-scoped before dispatching that source action.
                $employee = $this->contextResolver->requireEmployee($request);
                $leave = LeaveFile::query()
                    ->where('emid', (int) $employee->id)
                    ->whereKey($id)
                    ->firstOrFail();
                $source = $this->invoke(
                    $request,
                    $definition['controller'],
                    'download',
                    ['leave' => $leave],
                );
            } elseif ($service === 'overtime-request') {
                $source = $this->invoke(
                    $request,
                    \App\Http\Controllers\Pages\Transactions\OvertimePrintController::class,
                    'ownRequestDownload',
                    ['id' => $id],
                );
            } else {
                $action = $definition['download'] ?? null;
                $controllerClass = $definition['controller'];
                $controller = app($controllerClass);
                if (is_string($action) && method_exists($controller, $action)) {
                    $source = $this->invoke($request, $controllerClass, $action, ['id' => $id]);
                } else {
                    $printController = $controllerClass;
                    $printAction = 'print';
                    $parameters = ['id' => $id];
                    if ($service === 'overtime-claim') {
                        $printController = \App\Http\Controllers\Pages\Transactions\OvertimePrintController::class;
                        $printAction = 'ownClaimPrint';
                    } elseif ($service === 'overtime-request') {
                        $printController = \App\Http\Controllers\Pages\Transactions\OvertimePrintController::class;
                        $printAction = 'ownRequestPrint';
                    } elseif ($service === 'leave') {
                        $employee = $this->contextResolver->requireEmployee($request);
                        $leave = LeaveFile::query()->where('emid', (int) $employee->id)->whereKey($id)->firstOrFail();
                        $parameters = ['leave' => $leave];
                    } elseif ($service === 'service-charge') {
                        $parameters = ['serviceCharge' => $id];
                    }

                    $source = $this->invoke($request, $printController, $printAction, $parameters);
                    if ($source instanceof View) {
                        $source = app(\App\Services\PdfDownloadService::class)->download(
                            $source->name(),
                            $source->getData(),
                            \App\Support\PdfFilename::make(['SFCHR', $service, 'ID', $id]),
                        );
                    }
                }
            }

            if (! $source instanceof Response || $source->getStatusCode() >= 400) {
                return $source instanceof Response
                    ? $source
                    : $this->responder->error('', 503);
            }
            $contentType = strtolower((string) $source->headers->get('Content-Type', ''));
            if (! str_contains($contentType, 'pdf')) return $this->responder->error('', 503);

            $source->headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
            $source->headers->set('Pragma', 'no-cache');
            $source->headers->set('Expires', '0');
            $source->headers->set('Vary', 'Authorization');
            $source->headers->set('X-Content-Type-Options', 'nosniff');
            return $source;
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function withDownloadAccess(Request $request, string $service, array $data): array
    {
        $permissions = $this->downloadPermission($service);
        $permission = $this->availablePermission($this->contextResolver->requireUser($request), $permissions);
        $data['can_download'] = $permission !== null && $this->policyAllows($request, $permission);

        $cancelPermission = match ($service) {
            'travel-order' => 'employee filling travel order',
            'official-business' => 'employee filling official business',
            'overtime-request' => 'employee filling overtime request',
            'overtime-claim' => 'delete employee overtime claim',
            'service-charge' => 'employee service charge filing create',
            'locator-slip' => 'employee filling locator slip',
            default => null,
        };
        $sourceAllowsCancel = match ($service) {
            'travel-order' => ($data['editable'] ?? false) === true,
            'service-charge' => ($data['can_cancel'] ?? false) === true,
            'locator-slip' => ($data['can_cancel'] ?? false) === true,
            'official-business', 'overtime-request', 'overtime-claim' => ($data['can_delete'] ?? false) === true,
            default => false,
        };
        $user = $this->contextResolver->requireUser($request);
        $data['can_cancel'] = $sourceAllowsCancel
            && $cancelPermission !== null
            && $user->can($cancelPermission) === true
            && $this->policyAllows($request, $cancelPermission);

        return $data;
    }

    private function sourceResponseWithDownloadAccess(Request $request, string $service, mixed $source): Response
    {
        if (! $source instanceof JsonResponse || $source->getStatusCode() >= 400) {
            return $this->sourceResponse($source);
        }
        $body = $source->getData(true);
        $data = $body['data'] ?? [];
        if ($service === 'overtime-request' && is_array($data)) {
            // The SFCHR web DTO uses legacy field names for filing date and
            // interval collection; expose canonical mobile form keys for edits.
            $data['filing_date'] = $data['filing_date'] ?? $data['filling_date'] ?? null;
            $data['ot_segments'] = $data['ot_segments'] ?? $data['segments'] ?? [];
        }
        return $this->responder->success(is_array($data)
            ? $this->withDownloadAccess($request, $service, $this->sanitizeSourceData($data))
            : ['value' => $data]);
    }

    /** @return list<string> */
    private function downloadPermission(string $service): array
    {
        return match ($service) {
            'leave' => ['employee leave print'],
            'travel-pass' => ['employee travel pass print'],
            'travel-order' => ['employee filling travel order'],
            'overtime-claim' => ['employee overtime claim print'],
            'official-business' => ['employee official business print'],
            'overtime-request' => ['employee overtime request print'],
            'cash-advance' => ['employee cash advance print'],
            'company-loan' => ['view employee company loans'],
            'government-loan' => ['employee government loan view', 'employee government loan filing'],
            'retention-filing' => ['employee retention filing'],
            'retention-withdrawal' => ['employee retention withdrawal filing'],
            'locator-slip' => ['employee locator slip print'],
            default => [],
        };
    }

    public function cancelServiceCharge(Request $request, int $id): Response
    {
        try {
            $definition = $this->definition('service-charge');
            $this->authorize($request, [$definition['create']]);
            $employee = $this->contextResolver->requireEmployee($request);
            $filing = ServiceChargeFiling::query()
                ->where('employee_id', (int) $employee->id)
                ->whereKey($id)
                ->firstOrFail();

            return $this->sourceResponse($this->invoke(
                $request,
                $definition['controller'],
                'cancel',
                ['serviceCharge' => $filing],
            ));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function cancel(Request $request, string $service, int $id): Response
    {
        try {
            $definition = $this->definition($service);
            $action = $definition['cancel'] ?? null;
            if (! is_string($action) || ! in_array($service, [
                'travel-order', 'official-business', 'overtime-request', 'overtime-claim', 'locator-slip',
            ], true)) {
                return $this->responder->error('', 404);
            }

            // Match each employee web route's mutation permission. The source
            // action still applies its own status and employee ownership rules.
            $permission = $service === 'overtime-claim'
                ? 'delete employee overtime claim'
                : $definition['create'];
            $this->authorize($request, [$permission]);

            return $this->sourceResponse($this->invoke(
                $request,
                $definition['controller'],
                $action,
                ['id' => $id],
            ));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function claimBenefitAdvance(Request $request, int $id): Response
    {
        try {
            $this->authorize($request, ['employee benefit advance print']);
            $employee = $this->contextResolver->requireEmployee($request);
            $user = $this->contextResolver->requireUser($request);
            $filing = DB::transaction(function () use ($employee, $user, $id): BenefitAdvanceRequest {
                $filing = BenefitAdvanceRequest::query()
                    ->where('employee_id', (int) $employee->id)
                    ->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED)
                    ->where('status', BenefitAdvanceRequest::STATUS_APPROVED)
                    ->whereNull('claimed_at')
                    ->whereNotNull('approved_advance_amount')
                    ->whereKey($id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $year = (int) ($filing->payroll_year ?: $filing->created_at?->year ?: now()->year);
                $available = $filing->requested_amount !== null
                    ? (float) $filing->requested_amount
                    : (float) (app(ThirteenthMonthPayAccrualService::class)->remainingMonthlyAccruals($year, (int) $employee->id)[(int) $filing->advance_month] ?? 0);
                if ($available <= 0 || (float) $filing->approved_advance_amount > $available) {
                    throw ValidationException::withMessages(['claim' => ['The available 13th month accrual changed. Contact HR/Payroll before claiming this request.']]);
                }
                $old = $filing->only(['payroll_year', 'requested_amount', 'claimed_at', 'approved_advance_amount']);
                $filing->update(['payroll_year' => $year, 'requested_amount' => round($available, 2), 'claimed_at' => now()]);
                app(BenefitAdvanceHistoryWriter::class)->write(
                    $filing,
                    'claimed',
                    'Employee claimed the approved 13th Month Pay advance for '.$filing->payrollPeriodLabel().'.',
                    $old,
                    $filing->only(['payroll_year', 'requested_amount', 'claimed_at', 'approved_advance_amount']),
                    (int) $user->getKey(),
                );
                return $filing->fresh('departmentApprover');
            }, 3);

            return $this->responder->success([
                'id' => (int) $filing->id,
                'claimed' => true,
                'item' => $this->benefitAdvanceDto(
                    $filing,
                    $request,
                    $this->contextResolver->requireUser($request),
                ),
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function printBenefitAdvance(Request $request, int $id, \App\Services\PdfDownloadService $pdf): Response
    {
        try {
            $this->authorize($request, ['employee benefit advance print']);
            $employee = $this->contextResolver->requireEmployee($request);
            $filing = BenefitAdvanceRequest::query()
                ->where('employee_id', (int) $employee->id)
                ->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED)
                ->where('status', BenefitAdvanceRequest::STATUS_APPROVED)
                ->whereNotNull('claimed_at')
                ->findOrFail($id);
            $settings = app(BenefitAdvancePrintService::class)->settings();
            $paper = is_object($settings) ? (string) ($settings->paper_size ?? 'letter') : 'letter';
            if (! in_array($paper, ['letter', 'legal', 'a4'], true)) $paper = 'letter';

            return $pdf->download(
                'pages.print.benefit_advance_request',
                [
                    'filing' => $filing,
                    'settings' => $settings,
                    'figures' => app(BenefitAdvanceCalculationService::class)->figuresFor($filing),
                ],
                \App\Support\PdfFilename::make(['13th_Month_Advance', 'ID_'.$id]),
                $paper.' portrait',
            );
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function reference(Request $request, string $service): Response
    {
        try {
            $definition = $this->definition($service);
            $permission = $this->availablePermission($this->contextResolver->requireUser($request), array_merge($definition['view'], [$definition['create']]));
            if ($permission === null) {
                throw new AuthorizationException();
            }
            $this->accessPolicy->assertEmployeeAccess($request, $permission);
            $employee = $this->contextResolver->requireEmployee($request);
            $user = $this->contextResolver->requireUser($request);
            $hasCreatePermission = $user->can($definition['create']) === true
                && $this->policyAllows($request, $definition['create']);
            $infrastructureReady = $this->submissionInfrastructureReady($service);
            $canSubmit = $infrastructureReady && $hasCreatePermission;

            $data = [
                'service' => $service,
                'title' => $definition['label'],
                'employee_id' => (int) $employee->id,
                'employee_name' => $employee->full_name,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'position_name' => (string) $employee->displayPositionTitle(),
                'branch_name' => (string) ($employee->branchDetail?->name ?? ''),
                'filing_date' => now(config('app.timezone', 'Asia/Manila'))->toDateString(),
                'fields' => $this->fields($service),
                'can_submit' => $canSubmit,
                'submission_available' => $canSubmit,
                'submission_unavailable_reason' => $canSubmit ? null : $this->submissionUnavailableReason($hasCreatePermission, $infrastructureReady),
            ];
            if ($service === 'locator-slip') {
                $data['department'] = (string) ($employee->department?->name ?? '');
                $data['date_applied'] = $data['filing_date'];
                $data['slip_date'] = $data['filing_date'];

                return $this->responder->success($data);
            }
            if ($service === 'monetization') {
                $data['fields'] = [];
                $data['can_submit'] = $canSubmit && Schema::hasTable('leave_monetization_applications');
                $data['submission_available'] = $data['can_submit'];
                $data['submission_unavailable_reason'] = $data['can_submit']
                    ? null
                    : ($hasCreatePermission
                        ? 'The monetization filing records are not available in this SFCHR database.'
                        : 'Your SFCHR account does not have permission to file leave monetization.');
                return $this->responder->success($data);
            }
            if ($service === 'leave') {
                $data['leave_types'] = array_map(static fn (string $name): array => ['value' => $name, 'label' => $name], [
                    'Vacation Leave', 'Sick Leave', 'Maternity/Paternity', 'Forced Leave', 'Others', 'Service Incentive Leave',
                ]);
                $data['conditional_fields'] = [
                    'Vacation Leave' => ['leave_spent_vacation' => ['Domestic', 'Abroad'], 'leave_spent_vacation_note' => ['required' => false]],
                    'Sick Leave' => ['leave_spent_sick' => ['In Patient', 'Out Patient'], 'leave_spent_sick_note' => ['required' => false]],
                    'Maternity/Paternity' => ['leave_spent_maternity_note' => ['required' => false]],
                    'Forced Leave' => ['leave_spent_forced_note' => ['required' => false]],
                    'Others' => ['leave_type_other' => ['required' => true], 'leave_spent_other_note' => ['required' => false]],
                ];
                $data['duration_types'] = [
                    ['value' => 'whole_day', 'label' => 'Whole Day'],
                    ['value' => 'first_half', 'label' => 'Half Day - First Half (AM)'],
                    ['value' => 'second_half', 'label' => 'Half Day - Second Half (PM)'],
                ];
                $data['duration_restrictions'] = 'Half-day is limited to supported leave types and one scheduled work date; the filing service validates holidays, schedules, overlap, and cross-year restrictions.';
            } elseif ($service === 'government-loan') {
                $data['agencies'] = GovernmentLoanAgency::query()->where('active', true)
                    ->with(['loanTypes' => fn ($query) => $query->where('active', true)->orderBy('display_order')])
                    ->orderBy('display_order')->get()->map(fn ($agency) => [
                        'id' => (int) $agency->id, 'name' => (string) $agency->name,
                        'loan_types' => $agency->loanTypes->map(fn ($type) => ['id' => (int) $type->id, 'name' => (string) $type->name])->values()->all(),
                    ])->values()->all();
            } elseif ($service === 'cash-advance') {
                $data['purposes'] = app(CashAdvancePurposeService::class)->active()
                    ->map(fn ($purpose) => ['id' => (int) $purpose->id, 'name' => (string) $purpose->name, 'requires_specify' => (bool) $purpose->requires_specify])->values()->all();
                if ($this->contextResolver->requireUser($request)->can($definition['create'])) {
                    $data['payable_terms'] = $this->sourceData($this->invoke($request, $definition['controller'], 'payableTermOptions'));
                }
                $data += $this->departmentApproverReference(
                    $employee,
                    'cash_advance',
                    now(config('app.timezone', 'Asia/Manila'))->toDateString(),
                );
            } elseif ($service === 'retention-withdrawal') {
                $data['withdrawal_sources'] = $this->sourceData($this->invoke($request, $definition['controller'], 'activeSetting'));
                $data += $this->departmentApproverReference(
                    $employee,
                    'retention_withdrawal',
                    now(config('app.timezone', 'Asia/Manila'))->toDateString(),
                );
            } elseif ($service === 'retention-filing') {
                $data['preview_available'] = true;
                $data['retention_types'] = ['discretionary'];
                $data['deduction_methods'] = ['fixed_amount', 'percentage'];
                $data['deduction_frequencies'] = ['semi_monthly', 'monthly_first_cutoff', 'monthly_month_end', 'weekly'];
                $data += $this->departmentApproverReference(
                    $employee,
                    'retention',
                    now(config('app.timezone', 'Asia/Manila'))->toDateString(),
                );
            } elseif ($service === 'service-charge') {
                $date = $request->validate([
                    'filing_date' => ['sometimes', 'date_format:Y-m-d'],
                ])['filing_date'] ?? $data['filing_date'];
                $resolution = $this->approverResolver->resolve($employee, 'service_charge', $date);
                $approverAvailable = $resolution->approver !== null;
                $data['department_approver_name'] = $resolution->approver?->full_name;
                $data['department_approver_available'] = $approverAvailable;
                $data['department_approver_reason'] = $approverAvailable
                    ? null
                    : 'No eligible configured Department Approver is available for this filing date. Contact an administrator.';
                $data['filing_date'] = $date;
                // Keep the form open when the current date has no approver so
                // the employee can select a date with valid routing. The form
                // blocks submission until the selected date resolves; the web
                // controller validates the approver again during store().
                $data['can_submit'] = $canSubmit;
                $data['submission_available'] = $canSubmit;
                $data['submission_unavailable_reason'] = ! $canSubmit
                    ? $this->submissionUnavailableReason($hasCreatePermission, $infrastructureReady)
                    : null;
            } elseif ($service === 'benefit-advance') {
                $pageData = $this->benefitAdvancePageData($request);
                $periods = is_array($pageData['availablePeriods'] ?? null)
                    ? $pageData['availablePeriods']
                    : [];
                $options = [];
                foreach ($periods as $periodKey => $period) {
                    if (! is_array($period)) continue;
                    $amount = (float) ($period['amount'] ?? 0);
                    $options[] = [
                        'value' => (string) $periodKey,
                        'amount' => round($amount, 2),
                        'label' => (string) ($period['label'] ?? $periodKey)
                            .' — PHP '.number_format($amount, 2),
                    ];
                }
                $approver = $pageData['departmentApprover'] ?? null;
                $approverName = is_object($approver) ? (string) ($approver->full_name ?? '') : '';
                $canSubmit = $canSubmit && $options !== [] && $approverName !== '' && $pageData['accrual_data_available'];
                $data['fields'] = $this->fields($service);
                foreach ($data['fields'] as &$field) {
                    if (($field['name'] ?? null) === 'available_periods') {
                        $field['options'] = $options;
                    }
                }
                unset($field);
                $data['available_periods'] = $options;
                $data['balance'] = $pageData['balance'];
                $data['accrual_data_available'] = $pageData['accrual_data_available'];
                $data['department_approver_name'] = $approverName;
                $data['department_approver_employee_id'] = is_object($approver) ? (int) $approver->id : null;
                $data['department_approver_available'] = $approverName !== '';
                $data['can_submit'] = $canSubmit;
                $data['submission_available'] = $canSubmit;
                $data['submission_unavailable_reason'] = $canSubmit
                    ? null
                    : (! $pageData['accrual_data_available']
                        ? 'Released payroll accrual data is temporarily unavailable.'
                        : ($approverName === ''
                        ? 'A configured Department Approver is not available for this request.'
                        : 'No unclaimed released accrual is available.'));
            } elseif ($service === 'travel-pass') {
                // Employee Travel Pass access is read-only. Creation is handled
                // by the transaction workflow in SFCHR, not employee filing.
                $data['fields'] = [];
                $data['can_submit'] = false;
                $data['submission_available'] = false;
                $data['submission_unavailable_reason'] = 'Travel Pass requests are filed through the authorized SFCHR transaction workflow.';
                return $this->responder->success($data);
            } elseif ($service === 'official-business') {
                $dates = $request->validate([
                    'travel_from' => ['sometimes', 'date_format:Y-m-d'],
                    'travel_to' => ['sometimes', 'date_format:Y-m-d'],
                ]);
                $travelFrom = $dates['travel_from'] ?? $data['filing_date'];
                $travelTo = $dates['travel_to'] ?? $travelFrom;
                $data['travel_from'] = $travelFrom;
                $data['travel_to'] = $travelTo;
                $data += $this->departmentApproverReference(
                    $employee,
                    'official_business',
                    $travelFrom,
                    $travelTo,
                );
                // Share the effective SFCHR DTR schedule with the mobile form
                // as editable defaults; the web filing controller remains the
                // authority for final request validation.
                $scheduleResolver = app(EmployeeScheduleResolver::class);
                $scheduleDefaults = [];
                $scheduleFrom = new \DateTimeImmutable($data['travel_from']);
                $scheduleTo = new \DateTimeImmutable($data['travel_to']);
                for ($date = $scheduleFrom; $date <= $scheduleTo; $date = $date->modify('+1 day')) {
                    $dateKey = $date->format('Y-m-d');
                    $resolvedSchedule = $scheduleResolver->resolve($employee, $dateKey);
                    $scheduleDefaults[$dateKey] = [
                        'date' => $dateKey,
                        'day_type' => $resolvedSchedule['day_type'] ?? 'rest',
                        'am_in' => $resolvedSchedule['am_in'] ?? null,
                        'am_out' => $resolvedSchedule['am_out'] ?? null,
                        'pm_in' => $resolvedSchedule['pm_in'] ?? null,
                        'pm_out' => $resolvedSchedule['pm_out'] ?? null,
                    ];
                }
                $data['daily_schedule_defaults'] = $scheduleDefaults;
            } elseif ($service === 'overtime-request') {
                $dates = $request->validate([
                    'inclusive_from' => ['sometimes', 'date_format:Y-m-d'],
                    'inclusive_to' => ['sometimes', 'date_format:Y-m-d'],
                ]);
                $data['inclusive_from'] = $dates['inclusive_from'] ?? $data['filing_date'];
                $data['inclusive_to'] = $dates['inclusive_to'] ?? $data['inclusive_from'];
                $data += $this->departmentApproverReference(
                    $employee,
                    'overtime_request',
                    $data['inclusive_from'],
                    $data['inclusive_to'],
                );
            } elseif ($service === 'company-loan') {
                $data += $this->departmentApproverReference(
                    $employee,
                    'company_loan',
                    now(config('app.timezone', 'Asia/Manila'))->toDateString(),
                );
            }

            return $this->responder->success($this->sanitizeReference($data));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function monetizationPreview(Request $request): Response
    {
        try {
            $this->authorize($request, [self::SERVICES['monetization']['create']]);
            $request->validate([
                'bucket' => ['required', 'in:vl,sl'],
                'days' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            ]);
            $source = $this->invoke(
                $request,
                self::SERVICES['monetization']['controller'],
                'preview',
            );
            if (! $source instanceof JsonResponse) return $this->responder->error('', 503);
            $body = $source->getData(true);
            if ($source->getStatusCode() >= 400) {
                return $source->getStatusCode() === 422
                    ? $this->responder->validation(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']])
                    : $this->responder->error('', $source->getStatusCode());
            }
            return $this->responder->success($this->sanitizeSourceData(is_array($body) ? $body : []));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function monetizationSubmit(Request $request): Response
    {
        try {
            $this->authorize($request, [self::SERVICES['monetization']['create']]);
            $employee = $this->contextResolver->requireEmployee($request);
            if (! Schema::hasTable('leave_monetization_applications')) return $this->responder->error('', 503);
            $source = $this->invoke(
                $request,
                self::SERVICES['monetization']['controller'],
                'submit',
            );
            if (! $source instanceof JsonResponse) return $this->responder->error('', 503);
            $body = $source->getData(true);
            if ($source->getStatusCode() >= 400) {
                return $source->getStatusCode() === 422
                    ? $this->responder->validation(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']])
                    : $this->responder->error('', $source->getStatusCode());
            }
            $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || $id === null || ! DB::table('leave_monetization_applications')
                ->where('employee_id', (int) $employee->id)->where('id', (int) $id)->exists()) {
                return $this->responder->error('', 503);
            }
            return $this->responder->success([
                'id' => (int) $id,
                'persisted' => true,
                'message' => is_string($body['message'] ?? null) ? $body['message'] : 'Monetization request submitted.',
            ], 201);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function monetizationShow(Request $request, int $id): Response
    {
        try {
            $this->authorize($request, self::SERVICES['monetization']['view']);
            if ($id < 1) return $this->responder->validation(['id' => ['invalid']]);
            $employee = $this->contextResolver->requireEmployee($request);
            $application = DB::table('leave_monetization_applications')
                ->where('employee_id', (int) $employee->id)
                ->where('id', $id)
                ->first();
            if (! $application) return $this->responder->error('', 404);
            $user = $this->contextResolver->requireUser($request);
            $safe = [
                'id' => (int) $application->id,
                'bucket' => (string) $application->bucket,
                'requested_days' => $application->requested_days,
                'claim_year' => (int) $application->claim_year,
                'remarks' => (string) ($application->remarks ?? ''),
                'status' => (string) $application->status,
                'stage' => $application->status === 'pending' && $application->stage === 'head'
                    ? 'prepared' : (string) $application->stage,
                'version' => (int) $application->version,
                'created_at' => $application->created_at,
                'employee_name' => (string) $employee->full_name,
                'employee_code' => (string) ($employee->ecode ?? ''),
                'can_download' => true,
                'actions' => DB::table('leave_monetization_actions')
                    ->where('application_id', $id)
                    ->orderBy('sequence')
                    ->get(['stage', 'action', 'actor_name', 'acted_at', 'reason'])
                    ->map(static fn (object $action): array => [
                        'stage' => (string) $action->stage,
                        'action' => (string) $action->action,
                        'actor_name' => (string) ($action->actor_name ?? ''),
                        'acted_at' => $action->acted_at,
                        'reason' => (string) ($action->reason ?? ''),
                    ])->all(),
            ];
            $safe['can_cancel'] = $application->status === 'pending'
                && $user->can(self::SERVICES['monetization']['create']) === true;
            return $this->responder->success($safe);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function monetizationCancel(Request $request, int $id): Response
    {
        try {
            $this->authorize($request, [self::SERVICES['monetization']['create']]);
            $source = $this->invoke(
                $request,
                self::SERVICES['monetization']['controller'],
                'cancel',
                ['id' => $id],
            );
            if (! $source instanceof JsonResponse) return $this->responder->error('', 503);
            if ($source->getStatusCode() >= 400) {
                $body = $source->getData(true);
                return $source->getStatusCode() === 422
                    ? $this->responder->validation(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']])
                    : $this->responder->error('', $source->getStatusCode());
            }
            $body = $source->getData(true);
            return $this->responder->success([
                'message' => is_string($body['message'] ?? null) ? $body['message'] : 'Monetization request cancelled.',
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function monetizationPrint(Request $request, int $id): Response
    {
        try {
            $this->authorize($request, self::SERVICES['monetization']['view']);
            // The web MonetizationController is not mounted in the API app.
            // Keep this endpoint on the same read-only form service and Blade
            // templates as SFCHR, while enforcing the employee ownership
            // boundary before loading any form data.
            $employee = $this->contextResolver->requireEmployee($request);
            $application = DB::table('leave_monetization_applications')
                ->where('employee_id', (int) $employee->id)
                ->where('id', $id)
                ->first();
            if (! $application) return $this->responder->error('', 404);
            $view = app(\App\Services\Leave\MonetizationFormService::class)->render($application);
            return app(\App\Services\PdfDownloadService::class)->download(
                $view->name(),
                $view->getData(),
                \App\Support\PdfFilename::make(['Leave_Monetization', 'ID_'.$id]),
                'letter portrait',
            );
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function leaveCredits(Request $request): Response
    {
        try {
            $this->authorizeLeaveWebPermission($request, 'view employee leave');
            $source = $this->invoke($request, self::SERVICES['leave']['controller'], 'balance');
            $raw = $this->sourceData($source);
            if (! is_array($raw)) {
                return $this->responder->error('', 503);
            }
            // The employee web action intentionally returns a compact filing
            // summary. The mobile credit breakdown needs the same underlying
            // authoritative calculator result, including posted and reserved
            // amounts, so serialize that result after the web permission check.
            $employee = $this->contextResolver->requireEmployee($request);
            $asOf = \Carbon\CarbonImmutable::parse($raw['balance_as_of'] ?? now()->toDateString());
            $raw = app(\App\Services\Leave\LeaveCreditBalanceService::class)->calculate(
                $employee,
                (int) $asOf->year,
                $asOf,
            );
            $configured = ($raw['configured'] ?? false) === true && ($raw['integrity_error'] ?? true) === false;
            $number = static function (mixed $value) use ($configured): ?float {
                if (! $configured || ! is_numeric($value) || ! is_finite((float) $value)) return null;
                return round((float) $value, 3);
            };
            $additionalDue = [];
            $postedEarnings = [];
            if ($configured && class_exists(\App\Services\Leave\LeaveCreditEntitlementProcessor::class)) {
                try {
                    // Reuse SFCHR's frozen-policy entitlement preview. It is a
                    // read-only preview; awards are not posted or included in
                    // the available balance returned below.
                    $preview = app(\App\Services\Leave\LeaveCreditEntitlementProcessor::class)
                        ->preview((int) $employee->id, (int) ($raw['credit_year'] ?? now()->year),
                            (string) ($raw['as_of_date'] ?? now()->toDateString()));
                    foreach (['vl', 'sl', 'sil', 'birthday'] as $code) {
                        $units = $preview['summary'][$code]['proposed_units'] ?? null;
                        if (is_numeric($units)) $additionalDue[$code] = round((float) $units / 1000, 3);
                        $posted = $preview['summary'][$code]['posted_earnings'] ?? null;
                        if (is_numeric($posted)) $postedEarnings[$code] = round((float) $posted, 3);
                    }
                } catch (Throwable) {
                    // A preview can require policy review. The authoritative
                    // posted balance remains available and due stays unknown.
                }
            }
            // Keep the mobile presentation a serialization of SFCHR's
            // authoritative balance result. In particular, projected or due
            // awards are informational and never added to available credits.
            $bucket = static function (string $code) use ($raw, $number, $additionalDue, $postedEarnings): ?array {
                $keys = [
                    'opening' => ["opening_{$code}"],
                    'carryover' => ["posted_carryover_{$code}"],
                    'posted_earnings' => $code === 'birthday'
                        ? ["earned_{$code}"]
                        : ["accrued_{$code}", "posted_earnings_{$code}"],
                    'adjustments' => ["adjustment_{$code}"],
                    'additional_due' => ["additional_due_{$code}", "proposed_due_{$code}"],
                    'used' => ["funded_{$code}", "consumed_{$code}"],
                    'reserved' => ["reserved_{$code}"],
                    'remaining' => ["remaining_{$code}", "display_remaining_{$code}"],
                    'available_to_file' => ["display_available_{$code}", "available_{$code}"],
                    'projected_earnings' => ["projected_year_{$code}"],
                ];
                $values = [];
                $present = false;
                foreach ($keys as $measure => $candidates) {
                    $rawValue = null;
                    foreach ($candidates as $candidate) {
                        if (array_key_exists($candidate, $raw)) {
                            $rawValue = $raw[$candidate];
                            $present = true;
                            break;
                        }
                    }
                    $values[$measure] = $number($rawValue);
                }
                if (array_key_exists($code, $additionalDue)) {
                    $values['additional_due'] = $additionalDue[$code];
                }
                if ($values['posted_earnings'] === null && array_key_exists($code, $postedEarnings)) {
                    $values['posted_earnings'] = $postedEarnings[$code];
                }
                if ($code === 'birthday') {
                    $present = $present || array_key_exists('birthday_filing_available', $raw);
                    $birthdayAvailable = $number($raw['available_birthday'] ?? null);
                    $values['available_to_file'] = $birthdayAvailable === null
                        ? null
                        : max(0, $birthdayAvailable);
                    $values['filing_available'] = $number($raw['birthday_filing_available'] ?? null);
                    $values['carryover'] = $number($raw['posted_carryover_birthday'] ?? null);
                }
                return $present ? $values : null;
            };
            // Surface eligible leave categories that do not have their own
            // standard annual credit bucket. For example, Emergency Leave
            // draws from VL while Health Shield uses its independent benefit
            // policy. The mobile summary consumes these values for display;
            // the filing and balance rules remain in the existing services.
            $additionalTypes = [];
            if (class_exists(\App\Services\Leave\AdoptedLeaveFilingService::class)) {
                try {
                    $benefits = app(\App\Services\Leave\IndependentLeaveBenefitService::class);
                    $balanceService = app(\App\Services\Leave\LeaveCreditBalanceService::class);
                    $asOfDate = (string) ($raw['as_of_date'] ?? $asOf->toDateString());
                    foreach (app(\App\Services\Leave\AdoptedLeaveFilingService::class)
                        ->availableTypes($employee) as $type) {
                        if (! is_array($type)
                            || in_array($type['code'] ?? null, [
                                'vacation_leave', 'sick_leave', 'service_incentive_leave', 'birthday_leave',
                            ], true)) {
                            continue;
                        }
                        $source = (string) ($type['primary_bucket'] ?? '');
                        if (! in_array($source, ['vl', 'sl', 'sil', 'birthday', 'benefit'], true)) continue;

                        $credit = null;
                        $basis = null;
                        if ($source !== 'benefit') {
                            $credit = $bucket($source);
                            $basis = match ($source) {
                                'vl' => 'Uses Vacation Leave credits',
                                'sl' => 'Uses Sick Leave credits',
                                'sil' => 'Uses Service Incentive Leave credits',
                                'birthday' => 'Uses Birthday Leave credits',
                                default => null,
                            };
                        } else {
                            $policy = is_array($type['benefit_policy'] ?? null)
                                ? $type['benefit_policy'] : [];
                            $period = (string) ($policy['period'] ?? '');
                            $rawLimit = $policy['paid_days'] ?? null;
                            $limit = is_numeric($rawLimit) && is_finite((float) $rawLimit)
                                ? round((float) $rawLimit, 3) : null;
                            $basis = match ($period) {
                                'calendar_year' => 'Annual benefit entitlement',
                                'qualifying_event' => 'Entitlement is based on a qualifying event',
                                'per_application' => 'Entitlement applies per application',
                                default => 'Independent benefit entitlement',
                            };
                            if ($limit !== null && $limit >= 0 && in_array($period, [
                                'calendar_year', 'per_application',
                            ], true)) {
                                $used = 0.0;
                                $reserved = 0.0;
                                $available = $limit;
                                if ($period === 'calendar_year') {
                                    if (! Schema::hasTable('leave_independent_benefit_reservations')) {
                                        $available = null;
                                    } else {
                                        $periodKey = $benefits->periodKey(
                                            (int) ($type['id'] ?? 0), $policy, $asOfDate, null, null,
                                        );
                                        $limitUnits = $balanceService->toUnits($limit);
                                        $usage = $benefits->usageUnits(
                                            (int) $employee->id, (int) ($type['id'] ?? 0), $periodKey,
                                        );
                                        $available = $benefits->availableUnits(
                                            (int) $employee->id, (int) ($type['id'] ?? 0), $periodKey, $limitUnits,
                                        ) / 1000;
                                        $used = (int) ($usage['consumed'] ?? 0) / 1000;
                                        $reserved = (int) ($usage['pending'] ?? 0) / 1000;
                                    }
                                }
                                if ($available !== null) {
                                    $credit = [
                                        'available_to_file' => round($available, 3),
                                        'reserved' => round($reserved, 3),
                                        'used' => round($used, 3),
                                        'remaining' => round($available + $reserved, 3),
                                    ];
                                }
                            }
                        }
                        $additionalTypes[] = [
                            'code' => (string) ($type['code'] ?? ''),
                            'name' => (string) ($type['name'] ?? 'Leave'),
                            'source' => $source,
                            'basis' => $basis,
                            'balance' => $credit,
                        ];
                    }
                } catch (Throwable) {
                    // A leave type or benefit may be unavailable while the
                    // standard authoritative bucket balances remain readable.
                }
            }
            return $this->responder->success([
                'available' => $configured,
                'configured' => $configured,
                'credit_year' => $raw['credit_year'] ?? null,
                'as_of_date' => $configured ? ($raw['as_of_date'] ?? $raw['balance_as_of'] ?? null) : null,
                'domain_version' => $raw['domain_version'] ?? null,
                'buckets' => [
                    'vl' => $bucket('vl'),
                    'sl' => $bucket('sl'),
                    'sil' => ($raw['is_sil_aware'] ?? false) ? $bucket('sil') : null,
                    'birthday' => $bucket('birthday'),
                ],
                'additional_types' => $additionalTypes,
                'warning' => $configured ? (string) ($raw['warning'] ?? '') : ((string) ($raw['warning'] ?? '') ?: 'Authoritative Leave Credits are unavailable for this employee.'),
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function leavePreview(Request $request): Response
    {
        try {
            $this->authorizeLeaveWebPermission($request, 'view employee leave');
            $source = $this->invoke($request, self::SERVICES['leave']['controller'], 'proposal');
            $raw = $this->sourceData($source);
            if (! is_array($raw)) return $this->responder->error('', 503);
            $balance = is_array($raw['balance'] ?? null) ? $raw['balance'] : [];
            $configured = ($balance['configured'] ?? false) === true && ($balance['integrity_error'] ?? true) === false;
            $funding = is_array($raw['funding'] ?? null) ? $raw['funding'] : [];
            $placement = is_array($raw['paid_leave_placement'] ?? null) ? $raw['paid_leave_placement'] : [];
            $placementEligible = ($placement['eligible'] ?? false) === true;
            $placementStorageAvailable = \Illuminate\Support\Facades\Schema::hasTable('leave_paid_placement_revisions');
            $paid = isset($funding['paid_total']) && is_numeric($funding['paid_total']) ? (float) $funding['paid_total'] : null;
            $unpaid = isset($funding['unpaid']) && is_numeric($funding['unpaid']) ? (float) $funding['unpaid'] : null;
            $nwd = isset($raw['number_of_working_days']) && is_numeric($raw['number_of_working_days']) ? (float) $raw['number_of_working_days'] : null;
            $validFunding = $configured && $paid !== null && $unpaid !== null && $nwd !== null
                && abs(($paid + $unpaid) - $nwd) <= 0.0005;
            return $this->responder->success([
                'available' => $validFunding,
                'number_of_working_days' => $nwd,
                'duration_type' => $raw['duration_type'] ?? null,
                'duration_label' => $raw['duration_label'] ?? null,
                'paid_leave_placement' => [
                    'eligible' => $placementEligible,
                    'available' => ! $placementEligible || $placementStorageAvailable,
                    'work_date' => $placementEligible ? ($placement['work_date'] ?? null) : null,
                    'options' => $placementEligible ? [
                        ['value' => 'first_half', 'label' => 'First Half of Scheduled Shift'],
                        ['value' => 'second_half', 'label' => 'Second Half of Scheduled Shift'],
                    ] : [],
                ],
                'funding' => [
                    'available' => $validFunding,
                    'configured' => $configured,
                    'remaining' => isset($balance['remaining_total']) && $configured ? (float) $balance['remaining_total'] : null,
                    'available_to_file' => isset($balance['available_total']) && $configured ? (float) $balance['available_total'] : null,
                    'paid' => $validFunding ? round($paid, 3) : null,
                    'unpaid' => $validFunding ? round($unpaid, 3) : null,
                    'total' => $validFunding ? round($nwd, 3) : null,
                    'warning' => $validFunding ? null : ((string) ($balance['warning'] ?? '') ?: 'Authoritative Leave funding is unavailable.'),
                ],
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function leaveApprover(Request $request): Response
    {
        try {
            $this->authorizeLeaveWebPermission($request, 'view employee leave');
            $validated = $request->validate([
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ]);
            $employee = $this->contextResolver->requireEmployee($request);
            $resolution = $this->approverResolver->resolve($employee, 'leave', $validated['from'], $validated['to']);
            return $this->responder->success([
                'available' => $resolution->approver !== null,
                'display_name' => $resolution->approver?->full_name,
                'message' => $resolution->approver ? null : 'No eligible configured Department Approver is available for these dates.',
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function preview(Request $request, string $service): Response
    {
        try {
            $definition = $this->definition($service);
            $this->authorize($request, [$definition['create']]);
            if (! isset($definition['preview'])) return $this->responder->error('', 404);
            return $this->sourceResponse($this->invoke($request, $definition['controller'], $definition['preview']));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function submit(Request $request, string $service, ?int $id = null): Response
    {
        try {
            if ($service === 'travel-pass') {
                return $this->responder->error('', 403);
            }
            $definition = $this->definition($service);
            $this->authorize($request, [$definition['create']]);
            if (in_array($service, ['official-business', 'overtime-request'], true) && $request->filled('id')) {
                return $this->responder->validation(['id' => ['Mobile filing only creates a new request.']]);
            }
            if (! $this->submissionInfrastructureReady($service)) return $this->responder->error('', 503);
            if ($service === 'benefit-advance') {
                return $this->submitBenefitAdvance($request);
            }
            if ($service === 'overtime-claim') {
                $claimId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($claimId === false || $claimId === null) {
                    return $this->responder->validation(['id' => ['invalid']]);
                }
                $source = $this->invoke($request, $definition['controller'], 'claimOvertime', ['id' => (int) $claimId]);
            } else {
                $source = $this->invoke($request, $definition['controller'], $definition['store']);
            }
            if (! $source instanceof JsonResponse) return $this->responder->error('', 503);
            if ($source->getStatusCode() >= 400) {
                $body = $source->getData(true);
                return $source->getStatusCode() === 422
                    ? $this->responder->validation(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']])
                    : $this->responder->error('', $source->getStatusCode());
            }

            $raw = $source->getData(true);
            if (($raw['ok'] ?? null) === false || ($raw['status'] ?? true) === false || ($raw['success'] ?? true) === false) {
                $status = $source->getStatusCode() >= 400 ? $source->getStatusCode() : 422;
                return $status === 422 && is_array($raw['errors'] ?? null)
                    ? $this->responder->validation($raw['errors'])
                    : $this->responder->error('', $status);
            }

            $data = $this->sanitizeSourceData(is_array($raw['data'] ?? null) ? $raw['data'] : []);
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || $id === null) throw new \RuntimeException('Filing action did not return a persisted request identifier.');
            if (! $this->verifyPersistedRecord($request, $service, (int) $id)) {
                throw new \RuntimeException('Filing action did not persist an employee-owned request record.');
            }

            return $this->responder->success([
                'id' => (int) $id,
                'persisted' => true,
                'service' => $service,
                'status' => $data['status'] ?? 'pending',
            ], 201);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    private function invoke(Request $request, string $controllerClass, string $action, array $parameters = []): mixed
    {
        $user = $this->contextResolver->requireUser($request);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $previousResolver = $request->getUserResolver();
        $guard->setUser($user);
        $request->setUserResolver(static fn () => $user);
        try {
            $controller = app($controllerClass);
            return app()->call([$controller, $action], array_merge(['request' => $request], $parameters));
        } finally {
            $request->setUserResolver($previousResolver);
            if ($previousUser) $guard->setUser($previousUser);
            elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
        }
    }

    private function sourceResponse(mixed $source): Response
    {
        if (! $source instanceof JsonResponse) return $this->responder->error('', 503);
        if ($source->getStatusCode() >= 400) {
            $body = $source->getData(true);
            return $source->getStatusCode() === 422
                ? $this->responder->validation(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']])
                : $this->responder->error('', $source->getStatusCode());
        }
        $body = $source->getData(true);
        $data = $body['data'] ?? [];
        return $this->responder->success($this->sanitizeSourceData($data));
    }

    private function sourceData(mixed $source): mixed
    {
        if (! $source instanceof JsonResponse || $source->getStatusCode() >= 400) return null;
        $body = $source->getData(true);
        return $body['data'] ?? null;
    }

    private function authorize(Request $request, array $permissions): void
    {
        $permission = $this->availablePermission($this->contextResolver->requireUser($request), $permissions);
        if ($permission === null) throw new AuthorizationException();
        if ($this->isWebLeavePermission($permission)) {
            $this->authorizeLeaveWebPermission($request, $permission);
            return;
        }
        $this->accessPolicy->assertEmployeeAccess($request, $permission);
    }

    private function policyAllows(Request $request, string $permission): bool
    {
        if ($this->isWebLeavePermission($permission)) {
            try {
                $user = $this->contextResolver->requireUser($request);
                $this->contextResolver->requireEmployee($request);
                $this->contextResolver->tokenId($request);
                return $user->can($permission) === true;
            } catch (Throwable) {
                return false;
            }
        }
        try { $this->accessPolicy->assertEmployeeAccess($request, $permission); return true; }
        catch (AuthorizationException) { return false; }
    }

    private function isWebLeavePermission(string $permission): bool
    {
        return in_array($permission, [
            'view employee leave',
            'create employee leave',
            'edit employee leave',
            'employee leave print',
        ], true);
    }

    private function availablePermission(object $user, array $permissions): ?string
    {
        foreach ($permissions as $permission) if ($user->can($permission) === true) return $permission;
        return null;
    }

    private function definition(string $service): array
    {
        if (! isset(self::SERVICES[$service])) throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
        return self::SERVICES[$service];
    }

    /** @param array<string, mixed> $files */
    private function fileFingerprints(array $files): array
    {
        $fingerprints = [];
        $walk = function (mixed $value, string $path) use (&$walk, &$fingerprints): void {
            if ($value instanceof UploadedFile) {
                if (! $value->isValid()) {
                    throw ValidationException::withMessages([$path => ['Choose a valid supporting document.']]);
                }
                $realPath = $value->getRealPath();
                $sha256 = is_string($realPath) && is_file($realPath) ? hash_file('sha256', $realPath) : false;
                if (! is_string($sha256) || $sha256 === '') {
                    throw ValidationException::withMessages([$path => ['The supporting document could not be read.']]);
                }
                $fingerprints[$path] = [
                    'sha256' => $sha256,
                    'size_bytes' => (int) ($value->getSize() ?: 0),
                    'original_name' => $value->getClientOriginalName(),
                ];
                return;
            }
            if (is_array($value)) {
                foreach ($value as $key => $child) {
                    $walk($child, $path === '' ? (string) $key : $path.'['.$key.']');
                }
            }
        };
        $walk($files, '');
        ksort($fingerprints, SORT_STRING);
        return $fingerprints;
    }

    private function verifyPersistedRecord(Request $request, string $service, int $id): bool
    {
        if ($service === 'leave') {
            $response = app(EmployeeLeaveApiController::class)->show($request, $id);
            return $response instanceof \Symfony\Component\HttpFoundation\JsonResponse && $response->getStatusCode() < 400;
        }

        if (in_array($service, ['travel-pass', 'retention-withdrawal'], true)) {
            $employee = $this->contextResolver->requireEmployee($request);
            if ($service === 'travel-pass') {
                return TravelPass::query()->where('employee_id', (int) $employee->id)->whereKey($id)->exists();
            }
            return EmployeeRetentionWithdrawalRequest::query()
                ->where('employee_id', (int) $employee->id)->whereKey($id)->exists();
        }
        if ($service === 'locator-slip') {
            $employee = $this->contextResolver->requireEmployee($request);

            return \App\Models\EmployeeLocatorSlip::query()
                ->where('employee_id', (int) $employee->id)
                ->whereKey($id)
                ->exists();
        }
        if ($service === 'service-charge') {
            $employee = $this->contextResolver->requireEmployee($request);

            return ServiceChargeFiling::query()
                ->where('employee_id', (int) $employee->id)
                ->whereKey($id)
                ->exists();
        }

        $show = self::SERVICES[$service]['show'] ?? null;
        if (! is_string($show)) return false;
        $response = $this->invoke($request, self::SERVICES[$service]['controller'], $show, ['id' => $id]);
        return $response instanceof JsonResponse && $response->getStatusCode() < 400;
    }

    /** Return false when the SFCHR database lacks the service's existing filing table. */
    private function submissionInfrastructureReady(string $service): bool
    {
        $filingTable = [
            'leave' => 'leavefile',
            'monetization' => 'leave_monetization_applications',
            'travel-pass' => 'travel_passes',
            'travel-order' => 'obtime',
            'overtime-claim' => 'ovtimereq',
            'official-business' => 'obtime',
            'overtime-request' => 'ovtimereq',
            'cash-advance' => 'cash_advances',
            'company-loan' => 'company_loan_requests',
            'benefit-advance' => 'benefit_advance_requests',
            'government-loan' => 'government_loans',
            'retention-filing' => 'employee_retention_requests',
            'retention-withdrawal' => 'employee_retention_withdrawal_requests',
            'service-charge' => 'service_charge_filings',
            'locator-slip' => 'employee_locator_slips',
        ][$service] ?? null;

        return $filingTable !== null && Schema::hasTable($filingTable);
    }
    private function submissionUnavailableReason(bool $hasCreatePermission, bool $infrastructureReady): string
    {
        if (! $hasCreatePermission) {
            return 'Your account is not permitted to submit this request.';
        }
        if (! $infrastructureReady) {
            return 'Filing is temporarily unavailable in SFCHR.';
        }

        return 'Filing is temporarily unavailable in SFCHR.';
    }

    private function assertAdoptedLeaveAccess(Request $request, string $mode): void
    {
        $permission = match ($mode) {
            'create' => 'create employee leave',
            'print' => 'employee leave print',
            default => 'view employee leave',
        };
        $this->authorizeLeaveWebPermission($request, $permission);
        $employee = $this->contextResolver->requireEmployee($request);
        $active = app(\App\Services\Leave\LeaveCreditAdoptedCapabilityGuard::class)
            ->isAdopted((int) $employee->id, (int) now()->year);
        if (! $active) throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException();
    }

    /** Match the permission and employee-link checks used by SFCHR web Leave routes. */
    private function authorizeLeaveWebPermission(Request $request, string $permission): void
    {
        $user = $this->contextResolver->requireUser($request);
        $this->contextResolver->requireEmployee($request);
        $this->contextResolver->tokenId($request);
        if ($user->can($permission) !== true) {
            throw new AuthorizationException('Employee Leave access is not authorized.');
        }
    }

    private function ownedAdoptedLeaveSubmission(Request $request, int $submissionId): LeaveFilingSubmission
    {
        if ($submissionId < 1) throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
        $employee = $this->contextResolver->requireEmployee($request);

        return LeaveFilingSubmission::query()
            ->where('employee_id', (int) $employee->id)
            ->whereKey($submissionId)
            ->firstOrFail();
    }

    private function adoptedLeaveJson(mixed $source): Response
    {
        if (! $source instanceof JsonResponse) return $this->responder->error('', 503);
        $status = $source->getStatusCode();
        $body = $source->getData(true);
        if ($status >= 400) {
            if ($status === 422) {
                return $this->responder->validation(
                    is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']],
                );
            }

            return $this->responder->error('', $status);
        }
        if (! is_array($body) || $status < 200 || $status > 299) {
            return $this->responder->error('', 503);
        }

        return $this->responder->success($body, $status === 201 ? 201 : 200);
    }

    private function adoptedLeaveDownload(mixed $source): Response
    {
        if (! $source instanceof Response) return $this->responder->error('', 503);
        if ($source->getStatusCode() >= 300) return $this->responder->error('', $source->getStatusCode());
        $source->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $source->headers->set('Pragma', 'no-cache');
        $source->headers->set('Vary', 'Authorization');
        $source->headers->set('X-Content-Type-Options', 'nosniff');

        return $source;
    }

    private function adoptedLeaveHistoryDto(array $row, Request $request): array
    {
        $snapshot = is_array($row['snapshot'] ?? null) ? $row['snapshot'] : [];
        $type = is_array($snapshot['type'] ?? null) ? $snapshot['type'] : [];
        $documents = [];
        foreach (is_array($row['documents'] ?? null) ? $row['documents'] : [] as $document) {
            if (! is_array($document)) continue;
            $path = parse_url((string) ($document['url'] ?? ''), PHP_URL_PATH);
            $documentId = is_string($path) && preg_match('~/documents/(\d+)$~', $path, $matches) === 1
                ? (int) $matches[1]
                : null;
            if ($documentId === null) continue;
            $documents[] = [
                'id' => $documentId,
                'kind' => (string) ($document['kind'] ?? ''),
                'name' => (string) ($document['name'] ?? ''),
            ];
        }
        $history = [];
        foreach (is_array($row['approval_history'] ?? null) ? $row['approval_history'] : [] as $action) {
            if (! is_array($action)) continue;
            $history[] = [
                'stage' => $action['stage'] ?? null,
                'action' => $action['action'] ?? null,
                'actor_name' => $action['actor_name'] ?? null,
                'reason' => $action['reason'] ?? null,
                'acted_at' => $action['acted_at'] ?? null,
                'acted_at_display' => $action['acted_at_display'] ?? null,
            ];
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'state' => (string) ($row['state'] ?? ''),
            'version' => (int) ($row['version'] ?? 0),
            'created_at' => $row['created_at'] ?? null,
            'cancelled_at' => $row['cancelled_at'] ?? null,
            'approval_stage' => $row['approval_stage'] ?? null,
            'approval_path' => is_array($row['approval_path'] ?? null) ? $row['approval_path'] : [],
            'snapshot' => [
                'leave_type' => $type['leave_type_name'] ?? null,
                'from' => $snapshot['from'] ?? null,
                'to' => $snapshot['to'] ?? null,
                'duration_type' => $snapshot['duration_type'] ?? null,
                'days' => $snapshot['days'] ?? null,
                'number_of_working_days' => $snapshot['days'] ?? null,
                'duration_label' => $snapshot['duration_label'] ?? null,
                'filing_date' => $row['created_at'] ?? null,
                'reason' => $snapshot['reason'] ?? null,
                'approval_profile' => $snapshot['approval_profile'] ?? null,
                'claimed_return_date' => $snapshot['claimed_return_date'] ?? null,
                'emergency' => (bool) ($snapshot['emergency'] ?? false),
                'approval_deadline' => $snapshot['approval_deadline'] ?? null,
                'required_documents' => array_values(array_filter(
                    (array) ($snapshot['required_documents'] ?? []),
                    'is_string',
                )),
            ],
            'funding' => is_array($row['funding'] ?? null) ? $row['funding'] : [],
            'documents' => $documents,
            'approval_history' => $history,
            'can_cancel' => in_array(($row['state'] ?? null), ['pending', 'provisional'], true),
            'can_revalidate' => ($row['state'] ?? null) === 'provisional',
            'can_print' => $this->contextResolver->requireUser($request)->can('employee leave print') === true
                && $this->policyAllows($request, 'employee leave print'),
        ];
    }

    private function errorFrom(Throwable $exception): Response
    {
        // Keep API responses generic, but retain enough server-side detail to
        // identify a failing Leave route. Previously this adapter swallowed
        // every exception, so the attached Laravel request log showed timing
        // only and could not distinguish a permission error from a schema or
        // controller failure.
        try {
            Log::error('Employee mobile filing endpoint failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        } catch (Throwable) {
            // Never let logging failures alter the API response.
        }
        if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
        if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
        if ($exception instanceof ValidationException) return $this->responder->validation($exception->errors());
        if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) return $this->responder->error('', 404);
        if ($exception instanceof QueryException && ($exception->getCode() === '42S02' || (isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1146))) return $this->responder->error('', 503);
        if ($exception instanceof HttpExceptionInterface) return $this->responder->error('', $exception->getStatusCode());
        return $this->responder->error('', 500);
    }

    private function departmentApproverReference(EmployeeModel $employee, string $workflow, string $from, ?string $to = null): array
    {
        $resolution = $this->approverResolver->resolve($employee, $workflow, $from, $to);
        $available = $resolution->approver !== null;

        return [
            'department_approver_name' => $resolution->approver?->full_name,
            'department_approver_available' => $available,
            'department_approver_reason' => $available
                ? null
                : 'No eligible configured Department Approver is available for this filing date. Contact an administrator.',
        ];
    }

    private function fields(string $service): array
    {
        $common = static fn (string $name, string $label, string $type, bool $required, array $extra = []): array => ['name' => $name, 'label' => $label, 'type' => $type, 'required' => $required] + $extra;
        return match ($service) {
            'leave' => [
                $common('leave_type', 'Type of Leave', 'select', true),
                $common('inclusive_from', 'Inclusive From', 'date', true),
                $common('inclusive_to', 'Inclusive To', 'date', true),
                $common('duration_type', 'Leave Duration', 'select', true),
                $common('purpose', 'Purpose', 'text', false),
            ],
            'travel-pass' => [
                $common('driver_employee_id', 'Driver', 'employee', true), $common('vehicle_plate', 'Vehicle Plate', 'text', true, ['max_length' => 255]),
                $common('travel_date', 'Travel Date', 'date', true), $common('time_out', 'Time Out', 'time', true), $common('time_in', 'Time In', 'time', true),
                $common('purpose', 'Purpose', 'text', true, ['max_length' => 2000]),
                $common('passengers', 'Passengers', 'object_list', true, [
                    'max_items' => 20,
                    'options_key' => 'employees',
                    'item_fields' => [
                        $common('employee_id', 'Employee', 'select', false, ['options_key' => 'employees', 'allow_manual_passenger' => true]),
                        $common('name', 'Passenger Name (if not an employee)', 'text', false, ['max_length' => 255]),
                        $common('position', 'Position', 'text', false, ['max_length' => 255]),
                        $common('signature', 'Signature name', 'text', false, ['max_length' => 255]),
                    ],
                ]),
            ],
            'official-business' => [
                $common('filing_date', 'Filing Date', 'date', true), $common('employee_name', 'Employee', 'display', false),
                $common('department_approver_name', 'Approved By', 'display', false),
                $common('purpose', 'Purpose', 'text', true, ['max_length' => 1000]),
                $common('travel_from', 'Date From', 'date', true), $common('travel_to', 'Date To', 'date', true),
                $common('daily_schedules', 'Hour Schedule', 'object_list', true, [
                    'min_items' => 1,
                    'item_fields' => [
                        $common('date', 'Date', 'date', true),
                        $common('am_in', 'AM IN', 'time', false), $common('am_out', 'AM OUT', 'time', false),
                        $common('pm_in', 'PM IN', 'time', false), $common('pm_out', 'PM OUT', 'time', false),
                    ],
                ]),
                $common('itineraries', 'Daily destinations', 'object_list', true, [
                    'min_items' => 1,
                    'item_fields' => [
                        $common('date', 'Date', 'date', true),
                        $common('origin', 'From', 'text', true, ['max_length' => 500]),
                        $common('destination', 'To', 'text', true, ['max_length' => 500]),
                    ],
                ]),
            ],
            'travel-order' => [
                $common('filing_date', 'Filing Date', 'date', true),
                $common('purpose', 'Purpose', 'text', true, ['max_length' => 1000]),
                $common('travel_from', 'Travel From', 'date', true),
                $common('travel_to', 'Travel To', 'date', true),
                $common('am_in', 'AM In', 'time', true),
                $common('am_out', 'AM Out', 'time', true),
                $common('pm_in', 'PM In', 'time', true),
                $common('pm_out', 'PM Out', 'time', true),
                $common('is_payrollable', 'Per diem allowance?', 'select', false, [
                    'options' => [
                        ['value' => '0', 'label' => 'No'],
                        ['value' => '1', 'label' => 'Yes'],
                    ],
                    'default' => '0',
                ]),
                $common('allowance_type', 'Allowance Type', 'select', false, [
                    'options' => [
                        ['value' => 'none', 'label' => 'None'],
                        ['value' => 'fixed', 'label' => 'Fixed'],
                        ['value' => 'per_day', 'label' => 'Per day'],
                        ['value' => 'per_travel_order', 'label' => 'Per travel order'],
                        ['value' => 'custom', 'label' => 'Custom'],
                    ],
                    'default' => 'none',
                    'visible_when' => ['field' => 'is_payrollable', 'equals' => '1'],
                ]),
                $common('allowance_rate', 'Allowance Rate', 'number', false, [
                    'min' => 0,
                    'decimals' => 2,
                    'default' => 0,
                    'visible_when' => ['field' => 'is_payrollable', 'equals' => '1'],
                ]),
                $common('allowance_days', 'Allowance Days', 'number', false, [
                    'min' => 0,
                    'decimals' => 2,
                    'visible_when' => ['field' => 'is_payrollable', 'equals' => '1'],
                ]),
                $common('allowance_amount', 'Allowance Amount (PHP)', 'number', false, [
                    'min' => 0,
                    'decimals' => 2,
                    'default' => 0,
                    'visible_when' => ['field' => 'is_payrollable', 'equals' => '1'],
                ]),
                $common('allowance_remarks', 'Allowance Remarks', 'text', false, [
                    'max_length' => 1000,
                    'visible_when' => ['field' => 'is_payrollable', 'equals' => '1'],
                ]),
            ],
            'locator-slip' => [
                $common('slip_type', 'Locator Slip Type', 'select', true, [
                    'options' => [
                        ['value' => 'personal', 'label' => 'Personal (up to 2 hours)'],
                        ['value' => 'official', 'label' => 'Official'],
                    ],
                ]),
                $common('slip_date', 'Date', 'date', true),
                $common('time_from', 'Time From', 'time', true),
                $common('time_to', 'Time To', 'time', true),
                $common('destination', 'Place of Destination', 'text', true, ['max_length' => 255]),
                $common('purpose', 'Purpose', 'text', true, ['max_length' => 1000]),
            ],
            'overtime-claim' => [
                $common('filing_date', 'Filing Date', 'date', true),
                $common('accomplishment', 'Accomplishment', 'text', true, ['max_length' => 4000]),
            ],
            'overtime-request' => [
                $common('filing_date', 'Filing Date', 'date', true), $common('employee_name', 'Employee Name', 'display', false),
                $common('purpose', 'Purpose', 'text', true, ['max_length' => 1000]),
                $common('inclusive_from', 'Inclusive From', 'date', true), $common('inclusive_to', 'Inclusive To', 'date', true),
                $common('ot_segments', 'OT time range(s)', 'object_list', true, [
                    'min_items' => 1,
                    'item_fields' => [
                        $common('start', 'OT Start Date/Time', 'datetime', true),
                        $common('end', 'OT End Date/Time', 'datetime', true),
                    ],
                ]), $common('target_accomplishment', 'Target Accomplishment', 'text', false, ['max_length' => 2000]),
            ],
            'cash-advance' => [
                $common('requested_amount', 'Requested Amount', 'number', true, ['min' => 1]), $common('purpose_id', 'Purpose', 'select', true),
                $common('purpose_specify', 'Specify Purpose', 'text', false, ['max_length' => 4000, 'visible_when' => ['field' => 'purpose_id', 'option_requires_specify' => true], 'required_when' => ['field' => 'purpose_id', 'option_requires_specify' => true]]), $common('payable_term_months', 'Payable Term', 'select', true),
                $common('authorization_confirmed', 'Authorize Salary Deduction', 'boolean', true), $common('cash_advance_letter', 'Supporting Letter', 'file', true, self::attachmentOptions()),
            ],
            'company-loan' => [
                $common('requested_amount', 'Requested Amount (PHP)', 'number', true, ['min' => 1, 'max' => 9999999999.99, 'decimals' => 2]), $common('requested_term_months', 'Term in Months', 'number', true, ['min' => 1]),
                $common('reason', 'Reason', 'text', true, ['max_length' => 4000]), $common('authorization_confirmed', 'Authorize Payroll Deduction', 'boolean', true),
                $common('company_loan_letter', 'Supporting Letter', 'file', true, self::attachmentOptions()),
            ],
            'benefit-advance' => [
                $common('selection_mode', 'Accrual Selection', 'select', true, [
                    'default' => 'all',
                    'options' => [
                        ['value' => 'all', 'label' => 'Request all available months'],
                        ['value' => 'selected', 'label' => 'Select specific months'],
                    ],
                ]),
                $common('available_periods', 'Available 13th Month Accruals', 'multiselect', false, [
                    'options' => [],
                    'visible_when' => ['field' => 'selection_mode', 'equals' => 'selected'],
                    'required_when' => ['field' => 'selection_mode', 'equals' => 'selected'],
                ]),
                $common(
                    'authorization_confirmed',
                    'I authorize St. Ferdinand College to release the approved amount for the selected months to SFCEA, Inc. on my behalf.',
                    'boolean',
                    true,
                ),
            ],
            'government-loan' => [
                $common('government_loan_agency_id', 'Agency', 'select', true), $common('government_loan_type_id', 'Loan Type', 'select', true),
                $common('application_date', 'Application Date', 'date', true), $common('requested_principal', 'Requested Principal', 'number', true, ['min' => 0.01]),
                $common('attachment', 'Supporting Document', 'file', true, self::attachmentOptions()),
            ],
            'retention-filing' => [
                $common('deduction_method', 'Deduction Method', 'select', true, ['options' => ['fixed_amount', 'percentage']]),
                $common('deduction_amount', 'Deduction Amount (PHP)', 'number', false, ['visible_when' => ['field' => 'deduction_method', 'equals' => 'fixed_amount'], 'required_when' => ['field' => 'deduction_method', 'equals' => 'fixed_amount'], 'min' => 0.01, 'decimals' => 2]), $common('deduction_percentage', 'Deduction Percentage', 'number', false, ['max' => 100, 'min' => 0.01, 'visible_when' => ['field' => 'deduction_method', 'equals' => 'percentage'], 'required_when' => ['field' => 'deduction_method', 'equals' => 'percentage'], 'decimals' => 2]),
                $common('retention_type', 'Retention Type', 'select', true, ['options' => ['discretionary']]),
                $common('payroll_coverage_type', 'Payroll Coverage', 'select', false, ['options' => ['cutoff', 'weekly']]),
                $common('deduction_frequency', 'Frequency', 'select', true, ['options' => ['semi_monthly', 'monthly_first_cutoff', 'monthly_month_end', 'weekly']]),
                $common('weekly_periods', 'Weekly Periods', 'multiselect', false, ['options' => [['value' => 1, 'label' => 'Week 1'], ['value' => 2, 'label' => 'Week 2'], ['value' => 3, 'label' => 'Week 3'], ['value' => 4, 'label' => 'Week 4']], 'visible_when' => ['field' => 'deduction_frequency', 'equals' => 'weekly'], 'required_when' => ['field' => 'deduction_frequency', 'equals' => 'weekly']]),
                $common('regular_periods', 'Regular Cutoff Periods', 'multiselect', false, ['options' => [['value' => 1, 'label' => 'First Cutoff'], ['value' => 2, 'label' => 'Second Cutoff']], 'visible_when' => ['field' => 'deduction_frequency', 'not_equals' => 'weekly'], 'required_when' => ['field' => 'deduction_frequency', 'not_equals' => 'weekly']]),
                $common('auto_start_period', 'Start at the next eligible payroll period', 'boolean', false, ['default' => true]),
                $common('start_month', 'Manual Start Month (YYYY-MM)', 'text', false, ['visible_when' => ['field' => 'auto_start_period', 'equals' => false], 'required_when' => ['field' => 'auto_start_period', 'equals' => false]]),
                $common('start_pay_period', 'Manual Start Pay Period', 'number', false, ['min' => 1, 'max' => 4, 'visible_when' => ['field' => 'auto_start_period', 'equals' => false], 'required_when' => ['field' => 'auto_start_period', 'equals' => false]]),
                $common('end_month', 'End Month', 'number', true, ['min' => 1, 'max' => 12]), $common('end_year', 'End Year', 'number', true, ['min' => 2000, 'max' => 2100]),
                $common('end_pay_period', 'End Pay Period', 'number', true, ['min' => 1, 'max' => 4]),
            ],
            'retention-withdrawal' => [
                $common('retention_setting_id', 'Retention Source', 'select', true), $common('requested_amount', 'Requested Amount', 'number', true, ['min' => 0.01]),
                $common('withdrawal_type', 'Withdrawal Type', 'select', true, ['options' => ['continue_retention', 'end_retention', 'balance_only']]),
                $common('effective_retention_end_date', 'Effective End Date', 'date', false, ['visible_when' => ['field' => 'withdrawal_type', 'equals' => 'end_retention'], 'required_when' => ['field' => 'withdrawal_type', 'equals' => 'end_retention']]), $common('request_reason', 'Reason', 'text', false, ['max_length' => 2000]),
            ],
            'service-charge' => [
                $common('employee_name', 'Employee', 'display', false),
                $common('filing_date', 'Filing Date', 'date', true),
                $common('service_charge_amount', 'Amount', 'number', true, ['min' => 0.01, 'decimals' => 2]),
                $common('department_approver_name', 'Department Approver', 'display', false),
                $common('reason', 'Reason', 'textarea', false, ['max_length' => 1000]),
            ],
            default => [],
        };
    }

    private static function attachmentOptions(): array
    {
        return [
            'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
            'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
            'max_size_kb' => 10240,
            'max_size_mb' => 10,
        ];
    }

    /** Resolve benefit-advance options directly from SFCHR's released payroll source. */
    private function benefitAdvancePageData(Request $request, bool $history = false): array
    {
        $employee = $this->contextResolver->requireEmployee($request)->loadMissing(['branchDetail', 'department']);
        $employeeId = (int) $employee->id;
        $accrualService = app(ThirteenthMonthPayAccrualService::class);
        $periods = $this->availableBenefitAdvancePeriods($employeeId, $accrualService);
        $released = 0.0;
        $claimed = 0.0;
        $accrualReady = Schema::hasTable('payrelease')
            && Schema::hasColumn('payrelease', 'emid')
            && Schema::hasColumn('payrelease', 'lyr')
            && Schema::hasColumn('payrelease', 'paytype')
            && Schema::hasColumn('payrelease', 'lmnth')
            && Schema::hasColumn('payrelease', 'payprd')
            && Schema::hasColumn('payrelease', 'eeamt');
        if ($accrualReady) {
            foreach ($accrualService->releasedYearsForEmployee($employeeId) as $year) {
                $yearData = $accrualService->forYear($year, employeeId: $employeeId);
                $row = collect($yearData['data'] ?? [])->firstWhere('employee_id', $employeeId);
                if (! is_array($row)) continue;
                $claimed += (float) ($row['claimed_thirteenth_month'] ?? 0);
                foreach ((array) ($row['breakdown'] ?? []) as $cutoff) {
                    $released += (float) ($cutoff['accrued'] ?? 0) + (float) ($cutoff['claimed'] ?? 0);
                }
            }
        }

        $reserved = (float) BenefitAdvanceRequest::query()
            ->where('employee_id', $employeeId)
            ->where('benefit_type', 'thirteenth_month')
            ->whereNull('claimed_at')
            ->whereIn('status', [BenefitAdvanceRequest::STATUS_PENDING, BenefitAdvanceRequest::STATUS_APPROVED])
            ->sum('requested_amount');
        $available = array_sum(array_map(static fn (array $period): float => (float) $period['amount'], $periods));
        $approverResolution = $this->approverResolver->resolve($employee, 'benefit_advance', now(), now());

        $requests = null;
        if ($history) {
            $filters = $request->validate([
                'status' => ['nullable', Rule::in(['all', 'pending_department', 'pending_hr', 'ready', 'claimed', 'rejected'])],
                'search' => ['nullable', 'string', 'max:100'],
                'q' => ['nullable', 'string', 'max:100'],
                'per_page' => ['nullable', Rule::in([10, 25, 50, 100])],
                'page' => ['nullable', 'integer', 'min:1'],
            ]);
            $status = $filters['status'] ?? 'all';
            $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
            $perPage = (int) ($filters['per_page'] ?? 100);
            $searchText = mb_strtolower($search);
            $amountSearch = preg_replace('/[^0-9.]/', '', $search);
            $monthSearch = null;
            foreach (BenefitAdvanceRequest::MONTHS as $monthNumber => $monthName) {
                if ($searchText === mb_strtolower($monthName) || $searchText === mb_strtolower(substr($monthName, 0, 3))) {
                    $monthSearch = $monthNumber;
                    break;
                }
            }
            $query = BenefitAdvanceRequest::query()->where('employee_id', $employeeId)->with(['departmentApprover', 'histories.actorUser'])
                ->when($status === 'pending_department', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_PENDING)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_PENDING))
                ->when($status === 'pending_hr', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_PENDING)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED))
                ->when($status === 'ready', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_APPROVED)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED)->whereNull('claimed_at'))
                ->when($status === 'claimed', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_APPROVED)->whereNotNull('claimed_at'))
                ->when($status === 'rejected', fn ($q) => $q->where('status', BenefitAdvanceRequest::STATUS_REJECTED))
                ->when($search !== '', function ($q) use ($search, $searchText, $amountSearch, $monthSearch): void {
                    $q->where(function ($matches) use ($search, $searchText, $amountSearch, $monthSearch): void {
                        if ($amountSearch !== '') $matches->where('requested_amount', 'like', '%'.$amountSearch.'%')->orWhere('approved_advance_amount', 'like', '%'.$amountSearch.'%')->orWhere('net_amount', 'like', '%'.$amountSearch.'%');
                        if ($monthSearch !== null) $matches->orWhere('advance_month', $monthSearch);
                        if (ctype_digit($search)) $matches->orWhere('id', (int) $search);
                        $matches->orWhere('status', 'like', '%'.$search.'%')->orWhere('department_approval_status', 'like', '%'.$search.'%');
                        if (str_contains($searchText, 'claim') || str_contains($searchText, 'ready') || $searchText === 'approved') $matches->orWhere(fn ($ready) => $ready->where('status', BenefitAdvanceRequest::STATUS_APPROVED)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED));
                        if (str_contains($searchText, 'hr')) $matches->orWhere(fn ($pending) => $pending->where('status', BenefitAdvanceRequest::STATUS_PENDING)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_APPROVED));
                        if (str_contains($searchText, 'department') || $searchText === 'pending') $matches->orWhere(fn ($pending) => $pending->where('status', BenefitAdvanceRequest::STATUS_PENDING)->where('department_approval_status', BenefitAdvanceRequest::DEPARTMENT_PENDING));
                        if (str_contains($searchText, 'disapprov') || str_contains($searchText, 'reject')) $matches->orWhere('status', BenefitAdvanceRequest::STATUS_REJECTED);
                    });
                });
            $requests = $query->latest('id')->paginate($perPage)->withQueryString();
        }

        return [
            'employee' => $employee,
            'availablePeriods' => $periods,
            'departmentApprover' => $approverResolution->approver,
            'requests' => $requests,
            'accrual_data_available' => $accrualReady,
            'balance' => [
                'released' => round($released, 2),
                'claimed' => round($claimed, 2),
                'reserved' => round($reserved, 2),
                'available' => round($available, 2),
            ],
        ];
    }

    private function submitBenefitAdvance(Request $request): Response
    {
        $employee = $this->contextResolver->requireEmployee($request);
        $user = $this->contextResolver->requireUser($request);
        $available = $this->availableBenefitAdvancePeriods((int) $employee->id, app(ThirteenthMonthPayAccrualService::class));
        $validated = $request->validate([
            'selection_mode' => ['required', Rule::in(['all', 'selected'])],
            'available_periods' => ['nullable', 'array', 'required_if:selection_mode,selected', 'min:1', 'max:120'],
            'available_periods.*' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'distinct', Rule::in(array_keys($available))],
            'authorization_confirmed' => ['accepted'],
        ]);
        $resolution = $this->approverResolver->resolveOrFail($employee, 'benefit_advance');
        $employee->loadMissing(['branchDetail', 'department']);
        $filings = DB::transaction(function () use ($employee, $user, $resolution, $validated): array {
            EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $current = $this->availableBenefitAdvancePeriods((int) $employee->id, app(ThirteenthMonthPayAccrualService::class));
            $keys = $validated['selection_mode'] === 'all' ? array_keys($current) : $validated['available_periods'];
            if ($keys === []) throw ValidationException::withMessages(['available_periods' => ['There are no unclaimed released accruals available. Refresh the page before submitting.']]);
            $created = [];
            foreach ($keys as $periodKey) {
                $period = $current[$periodKey] ?? null;
                if (! $period) throw ValidationException::withMessages(['available_periods' => ['An accrual is no longer available. Refresh the page and choose available months.']]);
                $filing = BenefitAdvanceRequest::query()->create([
                    'employee_id' => (int) $employee->id,
                    'employee_code_snapshot' => (string) ($employee->ecode ?? ''),
                    'employee_name_snapshot' => (string) $employee->full_name,
                    'branch_id_at_filing' => $employee->branch ? (int) $employee->branch : null,
                    'branch_name_snapshot' => $employee->branchDetail?->name,
                    'department_id_at_filing' => $employee->dept ? (int) $employee->dept : null,
                    'department_name_snapshot' => $employee->department?->name,
                    'benefit_type' => 'thirteenth_month',
                    'payroll_year' => (int) $period['year'],
                    'advance_month' => (int) $period['month'],
                    'requested_amount' => (float) $period['amount'],
                    'employee_authorized' => true,
                    'authorized_at' => now(),
                    'department_approver_employee_id' => (int) $resolution->approver->id,
                    'department_approver_assignment_id' => $resolution->assignment?->id,
                    'department_approver_source' => $resolution->approverType,
                    'department_approval_status' => BenefitAdvanceRequest::DEPARTMENT_PENDING,
                    'status' => BenefitAdvanceRequest::STATUS_PENDING,
                ]);
                $filing->update(app(BenefitAdvanceCalculationService::class)->figuresFor($filing, (float) $period['amount']));
                app(BenefitAdvanceHistoryWriter::class)->write(
                    $filing,
                    'submitted',
                    'Employee submitted a 13th Month Pay advance request for '.$filing->payrollPeriodLabel().' with an available accrual of PHP '.number_format((float) $period['amount'], 2).'.',
                    null,
                    $filing->only(['benefit_type', 'payroll_year', 'advance_month', 'requested_amount', 'monthly_salary', 'expected_half_benefit', 'interest_amount', 'net_amount', 'department_approver_employee_id', 'status', 'department_approval_status']),
                    (int) $user->getKey(),
                );
                $created[] = $filing->fresh('departmentApprover');
            }
            return $created;
        }, 3);

        $user = $this->contextResolver->requireUser($request);
        $items = array_map(fn (BenefitAdvanceRequest $filing): array => $this->benefitAdvanceDto($filing, $request, $user), $filings);

        return $this->responder->success([
            'id' => (int) $filings[0]->id,
            'ids' => array_map(static fn (BenefitAdvanceRequest $filing): int => (int) $filing->id, $filings),
            'count' => count($filings),
            'persisted' => true,
            'service' => 'benefit-advance',
            'items' => $items,
        ], 201);
    }

    /** @return array<string, array{year:int,month:int,amount:float,label:string}> */
    private function availableBenefitAdvancePeriods(int $employeeId, ThirteenthMonthPayAccrualService $accrualService): array
    {
        $reserved = BenefitAdvanceRequest::query()
            ->where('employee_id', $employeeId)
            ->where('benefit_type', 'thirteenth_month')
            ->whereNull('claimed_at')
            ->whereIn('status', [BenefitAdvanceRequest::STATUS_PENDING, BenefitAdvanceRequest::STATUS_APPROVED])
            ->get(['payroll_year', 'advance_month', 'created_at'])
            ->mapWithKeys(function (BenefitAdvanceRequest $filing): array {
                $year = (int) ($filing->payroll_year ?: $filing->created_at?->year ?: 0);
                if ($year < 2000 || $year > 2100) return [];
                return [sprintf('%04d-%02d', $year, (int) $filing->advance_month) => true];
            })->all();
        $periods = [];
        foreach ($accrualService->releasedYearsForEmployee($employeeId) as $year) {
            foreach ($accrualService->remainingMonthlyAccruals($year, $employeeId) as $month => $amount) {
                $key = sprintf('%04d-%02d', $year, $month);
                if ($amount <= 0 || isset($reserved[$key])) continue;
                $periods[$key] = [
                    'year' => (int) $year,
                    'month' => (int) $month,
                    'amount' => (float) $amount,
                    'label' => BenefitAdvanceRequest::MONTHS[(int) $month].' '.$year,
                ];
            }
        }
        uksort($periods, static fn (string $left, string $right): int => strcmp($right, $left));
        return $periods;
    }

    private function benefitAdvanceDto(BenefitAdvanceRequest $filing, Request $request, object $user): array
    {
        $filing->loadMissing(['departmentApprover', 'histories.actorUser']);
        $canPrint = $user->can('employee benefit advance print') === true
            && $this->policyAllows($request, 'employee benefit advance print');
        $canClaim = $canPrint
            && $filing->status === BenefitAdvanceRequest::STATUS_APPROVED
            && $filing->department_approval_status === BenefitAdvanceRequest::DEPARTMENT_APPROVED
            && $filing->claimed_at === null
            && $filing->approved_advance_amount !== null;
        $canOpenPrint = $canPrint
            && $filing->status === BenefitAdvanceRequest::STATUS_APPROVED
            && $filing->department_approval_status === BenefitAdvanceRequest::DEPARTMENT_APPROVED
            && $filing->claimed_at !== null;

        return [
            'id' => (int) $filing->id,
            'benefit_type' => (string) $filing->benefit_type,
            'employee_name' => (string) ($filing->employee_name_snapshot ?? ''),
            'employee_code' => (string) ($filing->employee_code_snapshot ?? ''),
            'branch_name' => (string) ($filing->branch_name_snapshot ?? ''),
            'filing_date' => $filing->created_at?->toDateString(),
            'payroll_year' => $filing->payroll_year,
            'advance_month' => $filing->advance_month,
            'payroll_period_label' => $filing->payrollPeriodLabel(),
            'requested_amount' => $filing->requested_amount,
            'approved_advance_amount' => $filing->approved_advance_amount,
            'monthly_salary' => $filing->monthly_salary,
            'expected_half_benefit' => $filing->expected_half_benefit,
            'interest_amount' => $filing->interest_amount,
            'net_amount' => $filing->net_amount,
            'status' => (string) $filing->status,
            'department_approval_status' => (string) $filing->department_approval_status,
            'department_approval_remarks' => $filing->department_approval_remarks,
            'hr_remarks' => $filing->hr_remarks,
            'rejection_reason' => $filing->rejection_reason,
            'department_approver_name' => $filing->departmentApprover?->full_name,
            'workflow_label' => $filing->workflowLabel(),
            'claimed_at' => $filing->claimed_at,
            'created_at' => $filing->created_at,
            'can_claim' => $canClaim,
            'can_print' => $canOpenPrint,
            'approval_history' => $filing->histories->map(static fn ($history): array => [
                'action' => (string) $history->action,
                'description' => (string) $history->description,
                'actor' => (string) ($history->actorUser?->name ?? $history->actorUser?->username ?? $history->actorUser?->uname ?? ''),
                'created_at' => $history->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** Reference options need their scoped option identifiers at nested levels. */
    private function sanitizeReference(mixed $value): mixed
    {
        return $this->sanitize($value, allowIds: true, allowNestedIds: true);
    }

    /** Keep each request's root id while omitting nested employee/approver ids. */
    private function sanitizeSourceData(mixed $value): mixed
    {
        if (is_array($value) && array_is_list($value)) {
            return array_map(fn ($row) => $this->sanitize($row, allowIds: true, allowNestedIds: false), $value);
        }

        return $this->sanitize($value, allowIds: true, allowNestedIds: false);
    }

    /** Return employee-facing Travel Pass details with readable related records. */
    private function travelPassDetail(TravelPass $pass): array
    {
        $approver = $pass->departmentApprover;
        $employee = $pass->employee;

        return [
            'id' => (int) $pass->getKey(),
            'employee_name' => $employee?->full_name,
            'employee_code' => $employee?->ecode,
            'employee_position' => $employee?->displayPositionTitle(),
            'branch' => $pass->branch?->name,
            'travel_date' => $pass->travel_date?->format('Y-m-d'),
            'time_of_travel' => $pass->time_of_travel,
            'destination_from' => $pass->destination_from,
            'destination' => $pass->destination,
            'driver' => $pass->driver,
            'vehicle_plate' => $pass->vehicle_plate,
            'time_out' => $pass->time_out,
            'time_in' => $pass->time_in,
            'purpose' => $pass->purpose,
            'allowance_type' => $pass->allowance_type,
            'allowance_rate' => $pass->allowance_rate,
            'allowance_days' => $pass->allowance_days,
            'allowance_amount' => $pass->allowance_amount,
            'allowance_remarks' => $pass->allowance_remarks,
            'is_payrollable' => (bool) $pass->is_payrollable,
            'approved_allowance_amount' => $pass->approved_allowance_amount,
            'status' => $pass->status,
            'guard_log_status' => $pass->guard_log_status,
            'trip_out_date' => $pass->trip_out_date?->format('Y-m-d'),
            'trip_out_time' => $pass->trip_out_time,
            'trip_out_meter_reading' => $pass->trip_out_meter_reading,
            'trip_out_fuel_amount' => $pass->trip_out_fuel_amount,
            'trip_out_guard_name' => $pass->tripOutGuard?->full_name,
            'trip_in_date' => $pass->trip_in_date?->format('Y-m-d'),
            'trip_in_time' => $pass->trip_in_time,
            'trip_in_meter_reading' => $pass->trip_in_meter_reading,
            'trip_in_fuel_amount' => $pass->trip_in_fuel_amount,
            'trip_in_guard_name' => $pass->tripInGuard?->full_name,
            'guard_log_remarks' => $pass->guard_log_remarks,
            'two_stage_approval' => (bool) $pass->two_stage_approval,
            'approval_stage' => $pass->approvalStageLabel(),
            'recommended_at' => $pass->recommended_at?->toIso8601String(),
            'rejection_reason' => $pass->rejection_reason,
            'created_at' => $pass->created_at?->toIso8601String(),
            'approved_at' => $pass->approved_at?->toIso8601String(),
            'passengers' => $pass->passengers->map(static function ($passenger): array {
                $position = trim((string) $passenger->position);
                if ($position === '' || is_numeric($position)) {
                    $position = $passenger->employee?->displayPositionTitle() ?? '—';
                }

                return [
                    'sort_order' => (int) $passenger->sort_order,
                    'name' => $passenger->name ?: $passenger->employee?->full_name,
                    'position' => $position,
                    'signature' => $passenger->signature,
                ];
            })->values()->all(),
            'department_approver' => $approver ? [
                'full_name' => $approver->full_name,
                'designation' => $approver->displayPositionTitle(),
                'branch' => $approver->branchDetail?->name ?? '—',
                'department' => $approver->department?->name ?? '—',
            ] : null,
        ];
    }

    private function sanitize(mixed $value, bool $allowIds, bool $allowNestedIds, bool $allowConditionalKeys = false): mixed
    {
        if (is_object($value)) $value = method_exists($value, 'toArray') ? $value->toArray() : (array) $value;
        if (! is_array($value)) return is_scalar($value) || $value === null ? $value : null;
        if (array_is_list($value)) return array_map(fn ($item) => $this->sanitize($item, $allowNestedIds, $allowNestedIds, $allowConditionalKeys), $value);
        $safe = [];
        $conditionalKeys = ['field', 'equals', 'not_equals', 'option_requires_specify'];
        foreach ($value as $key => $item) {
            $isAllowlisted = is_string($key) && in_array($key, self::SAFE_KEYS, true);
            $isConditional = $allowConditionalKeys && is_string($key) && in_array($key, $conditionalKeys, true);
            if (! is_string($key) || (! $isAllowlisted && ! $isConditional)) continue;
            if ($key === 'employee_id' && ! $allowIds) continue;
            if ($key === 'id' && ! $allowIds) continue;
            if ($key === 'id' && ! is_numeric($item)) continue;
            $insideCondition = in_array($key, ['visible_when', 'required_when'], true);
            $safe[$key] = $this->sanitize($item, $allowNestedIds, $allowNestedIds, $insideCondition);
        }
        return $safe;
    }

    private function canonicalize(mixed $value): mixed
    {
        if ($value instanceof \Illuminate\Http\UploadedFile) {
            return ['file_sha256' => hash_file('sha256', $value->getRealPath()), 'size' => $value->getSize(), 'mime' => $value->getMimeType()];
        }
        if (! is_array($value)) return $value;
        ksort($value);
        foreach ($value as $key => $item) $value[$key] = $this->canonicalize($item);
        return $value;
    }
}
