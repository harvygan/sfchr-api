<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Models\EmployeeRetentionWithdrawalRequest;
use App\Models\GovernmentLoanAgency;
use App\Models\LeaveFile;
use App\Models\TravelPass;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\CashAdvancePurposeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Employee mobile filing API. Reads and writes are delegated to the existing
 * HRMIS JSON filing actions after the token identity, employee permission,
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
        'travel-pass' => [
            'label' => 'Travel Pass',
            'view' => ['employee travel pass filing'],
            'create' => 'employee travel pass filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class,
            'list' => 'list', 'store' => 'store',
        ],
        'official-business' => [
            'label' => 'Official Business',
            'view' => ['view employee official business'],
            'create' => 'employee filling official business',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store',
        ],
        'overtime-request' => [
            'label' => 'Overtime Request',
            'view' => ['view employee overtime request'],
            'create' => 'employee filling overtime request',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store',
        ],
        'cash-advance' => [
            'label' => 'Cash Advance',
            'view' => ['view employee cash advance'],
            'create' => 'employee cash advance filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeCashAdvanceController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store',
        ],
        'company-loan' => [
            'label' => 'Company Loans',
            'view' => ['view employee company loans'],
            'create' => 'employee company loan filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store',
        ],
        'government-loan' => [
            'label' => 'Government Loan',
            'view' => ['employee government loan view', 'employee government loan filing'],
            'create' => 'employee government loan filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store',
        ],
        'retention-filing' => [
            'label' => 'Retention Filing',
            'view' => ['employee retention filing'],
            'create' => 'employee retention filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class,
            'list' => 'list', 'show' => 'show', 'store' => 'store', 'preview' => 'preview',
        ],
        'retention-withdrawal' => [
            'label' => 'Retention Withdrawal',
            'view' => ['employee retention withdrawal filing'],
            'create' => 'employee retention withdrawal filing',
            'controller' => \App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class,
            'list' => 'list', 'store' => 'store',
        ],
    ];

    /** Source DTO keys only; model attributes and internal account IDs are omitted. */
    private const SAFE_KEYS = [
        'id', 'items', 'pagination', 'page', 'per_page', 'total', 'last_page',
        'filing_date', 'filingdate', 'filling_date', 'requested_at', 'created_at',
        'inclusive_from', 'inclusive_to', 'inclusive_date', 'travel_date', 'travel_from', 'travel_to',
        'date', 'purpose', 'reason', 'request_reason', 'leave_type', 'leave_type_other',
        'duration_type', 'duration_label', 'number_of_working_days', 'noworkday', 'nwd', 'leave_days',
        'status', 'approval_status', 'department_approval_status', 'operations_manager_status',
        'department_approver_name', 'hr_approver_name',
        'origin', 'destination', 'destination_from', 'placevisit', 'driver', 'vehicle_plate', 'time_out', 'time_in',
        'am_in', 'am_out', 'pm_in', 'pm_out', 'ot_start_at', 'ot_end_at', 'segments', 'daily_schedules',
        'itineraries', 'passengers', 'target_accomplishment', 'is_payrollable', 'allowance_type',
        'allowance_rate', 'allowance_days', 'allowance_amount', 'allowance_remarks',
        'requested_amount', 'approved_amount', 'requested_principal', 'requested_term_months',
        'approved_term_months', 'payable_term_months', 'monthly_amortization', 'purpose_specify',
        'purpose_name_snapshot', 'purpose_is_priority_snapshot', 'filing_gate_status', 'filing_gate_label',
        'held_at', 'has_letter', 'letter_name', 'coverage_type', 'selected_periods', 'start_month',
        'remaining_balance', 'base_deduction', 'current_additional_deduction', 'pending_additional_deduction_request',
        'deduction_method', 'deduction_type', 'deduction_amount', 'deduction_percentage',
        'deduction_frequency', 'payroll_coverage_type', 'end_month', 'end_year', 'end_pay_period',
        'reference_no', 'withdrawal_type', 'available_balance', 'settings', 'balance', 'explicitly_ended',
        'can_choose_outcome', 'can_continue', 'can_end', 'balance_only', 'label', 'name', 'code',
        'employee_name', 'department', 'branch', 'designation', 'message', 'fields', 'options',
        'required', 'type', 'max_length', 'min', 'max', 'enum', 'children', 'value', 'active', 'default',
        'application_date', 'requested_principal', 'employee_remarks', 'agency', 'loan_type',
        'requested_amount', 'withdrawal_type', 'retention_setting_id', 'effective_retention_end_date',
        'filing_status', 'filing_open', 'eligible_terms', 'maximum_term_months', 'available',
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
        'item_fields', 'options_key', 'min_items', 'max_items', 'visible_when', 'required_when', 'in', 'decimals', 'max', 'min',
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
                $hasCreatePermission = $user->can($definition['create']) === true
                    && $this->policyAllows($request, $definition['create']);
                $infrastructureReady = $this->submissionInfrastructureReady($key);
                $writesEnabled = config('employee_mobile_filing.writes_enabled') === true;
                $canSubmit = $writesEnabled && $infrastructureReady && $hasCreatePermission;
                $services[] = [
                    'service' => $key,
                    'title' => $definition['label'],
                    'can_view' => $canView,
                    'can_submit' => $canSubmit,
                    'submission_available' => $canSubmit,
                    'submission_unavailable_reason' => $canSubmit ? null : $this->submissionUnavailableReason($writesEnabled, $hasCreatePermission, $infrastructureReady),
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
                return app(EmployeeLeaveApiController::class)->show($request, $id);
            }
            if ($service === 'travel-pass') {
                $employee = $this->contextResolver->requireEmployee($request);
                $row = TravelPass::query()
                    ->where(function ($query) use ($employee): void {
                        $query->where('employee_id', (int) $employee->id)
                            ->orWhereHas('passengers', fn ($passengers) => $passengers->where('employee_id', (int) $employee->id));
                    })
                    ->whereKey($id)->with(['passengers', 'departmentApprover'])->first();
                return $row ? $this->responder->success($this->sanitizeSourceData($row->toArray())) : $this->responder->error('', 404);
            }
            if ($service === 'retention-withdrawal') {
                $employee = $this->contextResolver->requireEmployee($request);
                $row = EmployeeRetentionWithdrawalRequest::query()->where('employee_id', (int) $employee->id)->whereKey($id)->first();
                return $row ? $this->responder->success($this->sanitizeSourceData($row->toArray())) : $this->responder->error('', 404);
            }

            $action = $definition['show'] ?? null;
            if (! is_string($action)) {
                return $this->responder->error('', 404);
            }
            return $this->sourceResponse($this->invoke($request, $definition['controller'], $action, ['id' => $id]));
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
            $writesEnabled = config('employee_mobile_filing.writes_enabled') === true;
            $canSubmit = $writesEnabled && $infrastructureReady && $hasCreatePermission;

            $data = [
                'service' => $service,
                'title' => $definition['label'],
                'employee_name' => $employee->full_name,
                'filing_date' => now(config('app.timezone', 'Asia/Manila'))->toDateString(),
                'fields' => $this->fields($service),
                'can_submit' => $canSubmit,
                'submission_available' => $canSubmit,
                'submission_unavailable_reason' => $canSubmit ? null : $this->submissionUnavailableReason($writesEnabled, $hasCreatePermission, $infrastructureReady),
            ];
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
            } elseif ($service === 'retention-withdrawal') {
                $data['withdrawal_sources'] = $this->sourceData($this->invoke($request, $definition['controller'], 'activeSetting'));
            } elseif ($service === 'retention-filing') {
                $data['preview_available'] = true;
                $data['retention_types'] = ['discretionary'];
                $data['deduction_methods'] = ['fixed_amount', 'percentage'];
                $data['deduction_frequencies'] = ['semi_monthly', 'monthly_first_cutoff', 'monthly_month_end', 'weekly'];
            } elseif ($service === 'travel-pass') {
                $data['employees'] = EmployeeModel::query()->with('position')->orderBy('lname')->orderBy('fname')
                    ->limit(100)->get(['id', 'ecode', 'fname', 'mname', 'lname', 'empos'])->map(fn (EmployeeModel $candidate) => [
                        'id' => (int) $candidate->id, 'name' => (string) $candidate->full_name,
                        'position' => (string) ($candidate->position?->title ?? ''),
                    ])->values()->all();
            }

            return $this->responder->success($this->sanitizeReference($data));
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function leaveCredits(Request $request): Response
    {
        try {
            $this->accessPolicy->assertEmployeeAccess($request, 'view employee leave');
            $source = $this->invoke($request, self::SERVICES['leave']['controller'], 'balance');
            $raw = $this->sourceData($source);
            if (! is_array($raw)) {
                return $this->responder->error('', 503);
            }
            $configured = ($raw['configured'] ?? false) === true && ($raw['integrity_error'] ?? true) === false;
            $number = static function (mixed $value) use ($configured): ?float {
                if (! $configured || ! is_numeric($value) || ! is_finite((float) $value)) return null;
                return round((float) $value, 3);
            };
            return $this->responder->success([
                'available' => $configured,
                'configured' => $configured,
                'credit_year' => $raw['credit_year'] ?? null,
                'as_of_date' => $configured ? ($raw['balance_as_of'] ?? null) : null,
                'domain_version' => $raw['domain_version'] ?? null,
                'buckets' => [
                    'vl' => ['remaining' => $number($raw['remaining_vl'] ?? null), 'available_to_file' => $number($raw['available_vl'] ?? null)],
                    'sl' => ['remaining' => $number($raw['remaining_sl'] ?? null), 'available_to_file' => $number($raw['available_sl'] ?? null)],
                    'sil' => ($raw['is_sil_aware'] ?? false) ? ['remaining' => $number($raw['remaining_sil'] ?? null), 'available_to_file' => $number($raw['available_sil'] ?? null)] : null,
                ],
                'warning' => $configured ? (string) ($raw['warning'] ?? '') : ((string) ($raw['warning'] ?? '') ?: 'Authoritative Leave Credits are unavailable for this employee.'),
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    public function leavePreview(Request $request): Response
    {
        try {
            $this->accessPolicy->assertEmployeeAccess($request, 'view employee leave');
            $source = $this->invoke($request, self::SERVICES['leave']['controller'], 'proposal');
            $raw = $this->sourceData($source);
            if (! is_array($raw)) return $this->responder->error('', 503);
            $balance = is_array($raw['balance'] ?? null) ? $raw['balance'] : [];
            $configured = ($balance['configured'] ?? false) === true && ($balance['integrity_error'] ?? true) === false;
            $funding = is_array($raw['funding'] ?? null) ? $raw['funding'] : [];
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
            $this->accessPolicy->assertEmployeeAccess($request, 'view employee leave');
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

    public function submit(Request $request, string $service): Response
    {
        try {
            $definition = $this->definition($service);
            $this->authorize($request, [$definition['create']]);
            if (in_array($service, ['official-business', 'overtime-request'], true) && $request->filled('id')) {
                return $this->responder->validation(['id' => ['Mobile filing only creates a new request.']]);
            }
            if (! $this->submissionInfrastructureReady($service)) return $this->responder->error('', 503);
            $key = trim((string) $request->header('Idempotency-Key', ''));
            if (strlen($key) < 16 || strlen($key) > 128 || preg_match('/\A[A-Za-z0-9._:-]+\z/D', $key) !== 1) {
                return $this->responder->validation(['idempotency_key' => ['A valid idempotency key is required.']]);
            }

            $user = $this->contextResolver->requireUser($request);
            $payloadHash = hash('sha256', json_encode([
                'fields' => $this->canonicalize($request->except(array_keys($request->allFiles()))),
                'files' => $this->fileFingerprints($request->allFiles()),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            try {
                $result = DB::transaction(function () use ($request, $service, $definition, $key, $payloadHash, $user): array {
                    $existing = DB::table('mobile_filing_idempotency')
                        ->where('user_id', (int) $user->id)
                        ->where('service', $service)
                        ->where('idempotency_key', $key)
                        ->lockForUpdate()->first();
                    if ($existing) {
                        if (! hash_equals((string) $existing->payload_hash, $payloadHash)) return ['conflict' => true];
                        if ($existing->response_payload === null || (int) $existing->response_status !== 201) return ['conflict' => true];
                        $replayed = json_decode($existing->response_payload, true, 512, JSON_THROW_ON_ERROR);
                        $replayedId = filter_var($existing->record_id ?? ($replayed['id'] ?? null), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($replayedId === false || $replayedId === null || ! $this->verifyPersistedRecord($request, $service, (int) $replayedId)) {
                            return ['conflict' => true];
                        }
                        return ['replayed' => true, 'data' => $replayed];
                    }

                    DB::table('mobile_filing_idempotency')->insert([
                        'user_id' => (int) $user->id, 'service' => $service, 'idempotency_key' => $key,
                        'payload_hash' => $payloadHash, 'response_status' => null, 'response_payload' => null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $source = $this->invoke($request, $definition['controller'], $definition['store']);
                    if (! $source instanceof JsonResponse || $source->getStatusCode() >= 300) {
                        $status = $source instanceof Response ? $source->getStatusCode() : 500;
                        DB::table('mobile_filing_idempotency')->where('user_id', (int) $user->id)->where('service', $service)->where('idempotency_key', $key)->delete();
                        return ['rejected' => $status];
                    }
                    $raw = $source->getData(true);
                    if (($raw['ok'] ?? null) === false || ($raw['status'] ?? true) === false || ($raw['success'] ?? true) === false) {
                        $status = $source->getStatusCode() >= 400 ? $source->getStatusCode() : 422;
                        DB::table('mobile_filing_idempotency')->where('user_id', (int) $user->id)->where('service', $service)->where('idempotency_key', $key)->delete();
                        return ['rejected' => $status];
                    }
                    $data = $this->sanitizeSourceData(is_array($raw['data'] ?? null) ? $raw['data'] : []);
                    $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($id === false || $id === null) throw new \RuntimeException('Filing action did not return a persisted request identifier.');
                    if (! $this->verifyPersistedRecord($request, $service, (int) $id)) {
                        throw new \RuntimeException('Filing action did not persist an employee-owned request record.');
                    }
                    $confirmed = ['id' => (int) $id, 'persisted' => true, 'service' => $service, 'status' => $data['status'] ?? 'pending'];
                    $json = json_encode($confirmed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    DB::table('mobile_filing_idempotency')->where('user_id', (int) $user->id)->where('service', $service)->where('idempotency_key', $key)
                        ->update(['record_id' => (int) $id, 'response_status' => 201, 'response_payload' => $json, 'updated_at' => now()]);
                    return ['replayed' => false, 'data' => $confirmed];
                }, 3);
            } catch (QueryException $exception) {
                $existing = DB::table('mobile_filing_idempotency')->where('user_id', (int) $user->id)->where('service', $service)->where('idempotency_key', $key)->first();
                if ($existing && hash_equals((string) $existing->payload_hash, $payloadHash) && $existing->response_payload !== null) {
                    return $this->responder->success(json_decode($existing->response_payload, true, 512, JSON_THROW_ON_ERROR), 200);
                }
                throw $exception;
            }
            if ($result['conflict'] ?? false) return $this->responder->error('', 409);
            if (isset($result['rejected'])) return $this->responder->error('', (int) $result['rejected']);
            return $this->responder->success($result['data'], ($result['replayed'] ?? false) ? 200 : 201);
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
        $this->accessPolicy->assertEmployeeAccess($request, $permission);
    }

    private function policyAllows(Request $request, string $permission): bool
    {
        try { $this->accessPolicy->assertEmployeeAccess($request, $permission); return true; }
        catch (AuthorizationException) { return false; }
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

        $show = self::SERVICES[$service]['show'] ?? null;
        if (! is_string($show)) return false;
        $response = $this->invoke($request, self::SERVICES[$service]['controller'], $show, ['id' => $id]);
        return $response instanceof JsonResponse && $response->getStatusCode() < 400;
    }

    /** Return false when the local database lacks the service's primary filing table or the shared idempotency ledger. */
    private function submissionInfrastructureReady(string $service): bool
    {
        $filingTable = [
            'leave' => 'leavefile',
            'travel-pass' => 'travel_passes',
            'official-business' => 'obtime',
            'overtime-request' => 'ovtimereq',
            'cash-advance' => 'cash_advances',
            'company-loan' => 'company_loan_requests',
            'government-loan' => 'government_loans',
            'retention-filing' => 'employee_retention_requests',
            'retention-withdrawal' => 'employee_retention_withdrawal_requests',
        ][$service] ?? null;

        return $filingTable !== null
            && Schema::hasTable('mobile_filing_idempotency')
            && Schema::hasTable($filingTable);
    }
    private function submissionUnavailableReason(bool $writesEnabled, bool $hasCreatePermission, bool $infrastructureReady): string
    {
        if (! $hasCreatePermission) {
            return 'Your account is not permitted to submit this request.';
        }
        if (! $writesEnabled) {
            return 'Mobile filing submissions are temporarily unavailable.';
        }
        if (! $infrastructureReady) {
            return 'Filing is temporarily unavailable in HRMIS.';
        }

        return 'Filing is temporarily unavailable in HRMIS.';
    }
    private function errorFrom(Throwable $exception): Response
    {
        if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
        if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
        if ($exception instanceof ValidationException) return $this->responder->validation($exception->errors());
        if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) return $this->responder->error('', 404);
        if ($exception instanceof QueryException && ($exception->getCode() === '42S02' || (isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1146))) return $this->responder->error('', 503);
        if ($exception instanceof HttpExceptionInterface) return $this->responder->error('', $exception->getStatusCode());
        return $this->responder->error('', 500);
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
                        $common('employee_id', 'HRMIS Employee', 'select', false, ['options_key' => 'employees']),
                        $common('name', 'Passenger Name (if not an employee)', 'text', false, ['max_length' => 255]),
                        $common('position', 'Position', 'text', false, ['max_length' => 255]),
                    ],
                ]),
                $common('is_payrollable', 'Payrollable Allowance', 'boolean', false, ['default' => false]),
                $common('allowance_type', 'Allowance Type', 'select', false, ['options' => ['none', 'fixed', 'per_day', 'per_travel_order', 'custom'], 'visible_when' => ['field' => 'is_payrollable', 'equals' => true]]),
                $common('allowance_rate', 'Allowance Rate (PHP)', 'number', false, ['min' => 0, 'decimals' => 2, 'visible_when' => ['field' => 'allowance_type', 'in' => ['fixed', 'per_day', 'per_travel_order']]]),
                $common('allowance_days', 'Allowance Days', 'number', false, ['min' => 0, 'decimals' => 2, 'visible_when' => ['field' => 'allowance_type', 'equals' => 'per_day']]),
                $common('allowance_amount', 'Custom Allowance Amount (PHP)', 'number', false, ['min' => 0, 'decimals' => 2, 'visible_when' => ['field' => 'allowance_type', 'equals' => 'custom']]),
                $common('allowance_remarks', 'Allowance Remarks', 'text', false, ['max_length' => 1000, 'visible_when' => ['field' => 'is_payrollable', 'equals' => true]]),
            ],
            'official-business' => [
                $common('filing_date', 'Filing Date', 'date', true), $common('purpose', 'Purpose', 'text', true, ['max_length' => 1000]),
                $common('travel_from', 'Travel From', 'date', true), $common('travel_to', 'Travel To', 'date', true),
                $common('daily_schedules', 'Daily Schedules', 'object_list', true, [
                    'min_items' => 1,
                    'item_fields' => [
                        $common('date', 'Date', 'date', true),
                        $common('am_in', 'AM In', 'time', false), $common('am_out', 'AM Out', 'time', false),
                        $common('pm_in', 'PM In', 'time', false), $common('pm_out', 'PM Out', 'time', false),
                    ],
                ]),
                $common('itineraries', 'Itinerary', 'object_list', true, [
                    'min_items' => 1,
                    'item_fields' => [
                        $common('date', 'Travel Date', 'date', true),
                        $common('origin', 'Origin', 'text', true, ['max_length' => 500]),
                        $common('destination', 'Destination', 'text', true, ['max_length' => 500]),
                    ],
                ]),
            ],
            'overtime-request' => [
                $common('filing_date', 'Filing Date', 'date', true), $common('purpose', 'Purpose', 'text', true, ['max_length' => 1000]),
                $common('inclusive_from', 'Inclusive From', 'date', true), $common('inclusive_to', 'Inclusive To', 'date', true),
                $common('ot_segments', 'Overtime Segments', 'object_list', true, [
                    'min_items' => 1,
                    'item_fields' => [
                        $common('start', 'Start Date and Time', 'datetime', true),
                        $common('end', 'End Date and Time', 'datetime', true),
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
