<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmSched;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryModel;
use App\Models\LeaveFile;
use App\Models\Leavesuperapp;
use App\Models\OBTime;
use App\Services\DTR\EmployeeScheduleResolver;
use App\Services\Approval\ApprovalFlowResolver;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Leave\LeaveWorkdayCalculator;
use App\Services\Leave\LeaveScheduleReviewService;
use App\Services\Leave\LeaveDtrEffectService;
use App\Services\Leave\LeaveDurationService;
use App\Services\Leave\LeaveEffectiveStatusResolver;
use App\Services\Leave\LeavePaidPlacementService;
use App\Services\LeavePrintService;
use App\Services\PdfDownloadService;
use App\Services\Leave\LeaveFilingLegacyGuard;
use App\Support\PdfFilename;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeLeaveController extends Controller
{
    private const MODULE_KEY = 'filling_leave';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeavePrintService $printService,
        private readonly ApprovalFlowResolver $approvalFlowResolver,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
        private readonly LeaveCreditBalanceService $leaveCreditBalanceService,
        private readonly LeaveFundingProposalService $leaveFundingProposalService,
        private readonly LeaveWorkdayCalculator $leaveWorkdayCalculator,
        private readonly LeaveDtrEffectService $leaveDtrEffectService,
        private readonly LeaveScheduleReviewService $leaveScheduleReviewService,
        private readonly EmployeeScheduleResolver $scheduleResolver,
        private readonly LeaveDurationService $leaveDurationService,
        private readonly LeaveEffectiveStatusResolver $leaveEffectiveStatusResolver,
        private readonly LeavePaidPlacementService $leavePaidPlacementService
    )
    {
    }

    public function index(): View
    {
        $employee = $this->currentEmployee();
        $employee->loadMissing(['department', 'position', 'branchDetail']);

        $designation = trim((string) ($employee->position?->title ?? $employee->designation ?? ''));
        if ($designation === '' || is_numeric($designation)) {
            $designation = '';
        }
        $employeeBranchPosition = implode(' - ', array_values(array_filter([
            trim((string) ($employee->branchDetail?->name ?? '')),
            $designation,
        ], static fn (string $value): bool => $value !== '')));

        $this->writeActivityLog(
            activity: 'Viewed employee leave filing page: employee=' . $this->formatEmployeeReference($employee) . '.',
            employeeId: (int) $employee->id
        );

        return view('pages.employee_page.filling.leave.index', [
            'employeeId' => (int) $employee->id,
            'employeeName' => $this->employeeFullName($employee),
            'employeeCode' => $employee->ecode ?? '',
            'employeeDepartment' => $employee->department?->name ?? '',
            'employeeBranchPosition' => $employeeBranchPosition,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee leave'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = LeaveFile::with([
            'headApprover',
            'hrApprover',
            'supervisorApprovalRecord',
            'hrApprovalRecord',
        ])
            ->where('emid', $employee->id);

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $leaves = $query->orderByDesc('id')->get();
        $effectiveStatuses = $this->leaveEffectiveStatusResolver->resolveMany($leaves);
        $rows = $leaves->map(function (LeaveFile $leave) use ($effectiveStatuses) {
                $effectiveStatus = $effectiveStatuses[(int) $leave->id]
                    ?? $this->leaveEffectiveStatusResolver->resolve($leave);
                $dtrEffectStatus = $this->leaveScheduleReviewService->effectStatus($leave);
                $fundingSummary = $this->leaveFundingProposalService->summary((int) $leave->id);
                $fundingDisplay = $this->leaveFundingProposalService->displaySummary($leave, $fundingSummary);
                $isApproved = (int) ($leave->hrrev ?? 0) === 1;

                return [
                    'id'             => $leave->id,
                    'filing_date'    => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                    'inclusive_date' => $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate),
                    'nwd'            => (float) $leave->noworkday,
                    'leave_day'      => (float) $leave->leavenoday,
                    ...$this->durationPayload($leave),
                    'status'         => $effectiveStatus['status_label'],
                    'status_code'    => $effectiveStatus['status_code'],
                    'approval_status' => $effectiveStatus['approval_label'],
                    'effective_status' => $effectiveStatus,
                    'editable'       => (int) ($leave->apprec ?? 0) === 0,
                    'deletable'      => (int) ($leave->apprec ?? 0) === 0,
                    'can_set_dtr'    => auth()->user()?->can('set leave dtr')
                        && $this->isFinalApproved($leave)
                        && $dtrEffectStatus === 'Pending Legacy Recovery',
                    'dtr_effect_status' => $dtrEffectStatus,
                    'viewable'       => true,
                    'funding'        => $fundingSummary,
                    'funding_display' => $fundingDisplay,
                    'primary_funding' => $isApproved
                        ? ($fundingDisplay['final'] ?? $fundingDisplay['requested'])
                        : $fundingDisplay['requested'],
                    'primary_funding_label' => $isApproved ? 'Final Approved Funding' : 'Funding at Filing',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(
            auth()->user()?->can('create employee leave') || auth()->user()?->can('edit employee leave'),
            403
        );

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $employee = $this->currentEmployee();

        $rows = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->selectRaw("
                e.id,
                e.ecode as code,
                TRIM(CONCAT(COALESCE(e.lname,''), ', ', COALESCE(e.fname,''), IFNULL(CONCAT(' ', e.mname), ''))) as employee_name,
                p.title as designation,
                d.name as department_name,
                b.name as branch_name
            ")
            ->where('e.id', '!=', $employee->id)
            ->when(!empty($validated['branch_id']), fn ($query) => $query->where('e.branch', $validated['branch_id']))
            ->when(!empty($validated['department_id']), fn ($query) => $query->where('e.dept', $validated['department_id']))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->limit(2000)
            ->get()
            ->map(function ($row) {
                return [
                    'id'              => $row->id,
                    'employee_id'     => $row->id,
                    'code'            => $row->code ?? '',
                    'name'            => $row->employee_name ?? '',
                    'employee_name'   => $row->employee_name ?? '',
                    'designation'     => $row->designation ?? '',
                    'department'      => $row->department_name ?? '',
                    'department_name' => $row->department_name ?? '',
                    'branch'          => $row->branch_name ?? '',
                    'branch_name'     => $row->branch_name ?? '',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function balance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee leave'), 403);

        $employee = $this->currentEmployee();

        $validated = $request->validate([
            'filing_date' => ['nullable', 'date'],
            'leave_id'    => ['nullable', 'integer'],
        ]);

        $filingDate = !empty($validated['filing_date'])
            ? Carbon::parse($validated['filing_date'])->toDateString()
            : now()->toDateString();

        $balance = $this->leaveCreditBalanceService->calculate(
            $employee,
            Carbon::parse($filingDate)->year,
            $filingDate,
            !empty($validated['leave_id']) ? (int) $validated['leave_id'] : null
        );

        return response()->json([
            'success' => true,
            'data'    => $this->filingBalancePayload($balance, $filingDate),
        ]);
    }

    public function proposal(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee leave'), 403);

        $employee = $this->currentEmployee();
        $validated = $request->validate([
            'filing_date' => ['required', 'date'],
            'leave_type' => ['required', 'string', 'in:Vacation Leave,Sick Leave,Maternity/Paternity,Forced Leave,Others,Service Incentive Leave'],
            'inclusive_from' => ['required', 'date'],
            'inclusive_to' => ['required', 'date', 'after_or_equal:inclusive_from'],
            'duration_type' => ['nullable', 'string', 'in:whole_day,first_half,second_half,am,pm'],
            'leave_id' => ['nullable', 'integer'],
        ]);

        if (! empty($validated['leave_id'])) {
            $existing = LeaveFile::query()->findOrFail((int) $validated['leave_id']);
            abort_if((int) $existing->emid !== (int) $employee->id, 403);
            abort_if((int) ($existing->apprec ?? 0) !== 0, 422, 'Only pending leave records may be previewed for editing.');
        }

        $durationType = $this->leaveDurationService->validate(
            $validated['leave_type'],
            $validated['duration_type'] ?? LeaveDurationService::WHOLE_DAY,
            $validated['inclusive_from'],
            $validated['inclusive_to'],
        );

        $proposal = $this->leaveFundingProposalService->buildProposal(
            $employee,
            $validated['leave_type'],
            $validated['inclusive_from'],
            $validated['inclusive_to'],
            $validated['filing_date'],
            ! empty($validated['leave_id']) ? (int) $validated['leave_id'] : null,
            $durationType,
        );
        $paidPlacement = $this->leavePaidPlacementService->eligibility(
            $employee,
            $validated['inclusive_from'],
            $validated['inclusive_to'],
            $durationType,
            $proposal['workdays'],
            $proposal['funding'],
        );

        return response()->json(['success' => true, 'data' => [
            'number_of_working_days' => $proposal['number_of_working_days'],
            'days' => $proposal['workdays']['days'],
            'funding' => $proposal['funding'],
            'funding_version' => $proposal['version'],
            'balance' => $this->filingBalancePayload($proposal['balance'], $validated['filing_date']),
            'duration_type' => $durationType,
            'duration_label' => $this->leaveDurationService->label($durationType),
            'paid_leave_placement' => $paidPlacement,
        ]]);
    }

    public function details(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        $leave->load(['headApprover', 'hrApprover', 'hrApprovalRecord', 'supervisorApprovalRecord']);

        $typeInfo = $this->decodeLeaveType($leave->modleave, $leave->modname);
        $fundingSummary = $this->leaveFundingProposalService->summary((int) $leave->id);
        $requestedFunding = collect($fundingSummary['requested_active'] ?? [])
            ->keyBy(fn ($row) => $row->bucket ?: $row->funding_kind);
        $durationType = $this->leaveDurationService->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY);
        $workdays = $this->leaveWorkdayCalculator->calculate($employee, (string) $leave->dincfdate, (string) $leave->dinctdate, $durationType);
        $scheduleReview = $this->leaveScheduleReviewService->review($leave);
        $fundingDisplay = $this->leaveFundingProposalService->displaySummary($leave, $fundingSummary);
        $currentProjection = null;
        if ((int) ($leave->hrrev ?? 0) !== 1) {
            try {
                $balance = $this->leaveCreditBalanceService->calculate(
                    $employee,
                    Carbon::parse($leave->filingdate)->year,
                    Carbon::parse($leave->filingdate)->toDateString(),
                    (int) $leave->id,
                    true,
                );
                $currentProjection = $this->leaveFundingProposalService->validateRequestedFunding(
                    $typeInfo['leave_type'],
                    (float) $leave->noworkday,
                    [],
                    $balance,
                );
            } catch (\Throwable) {
                // Keep historical filing details available even when a
                // pending request cannot currently be repriced.
                $currentProjection = null;
            }
        }
        $isApproved = (int) ($leave->hrrev ?? 0) === 1;
        $primaryFunding = $isApproved
            ? ($fundingDisplay['final'] ?? $fundingDisplay['requested'])
            : ($currentProjection ?? $fundingDisplay['requested']);
        $primaryFundingLabel = $isApproved ? 'Final Approved Funding' : 'Current Projected Funding';
        $effectiveStatus = $this->leaveEffectiveStatusResolver->resolve($leave);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $leave->id,
                'filing_date' => optional($leave->filingdate)->format('Y-m-d'),
                'leave_type' => $typeInfo['leave_type'],
                'leave_type_other' => $typeInfo['leave_type_other'],
                'inclusive_from' => optional($leave->dincfdate)->format('Y-m-d'),
                'inclusive_to' => optional($leave->dinctdate)->format('Y-m-d'),
                'number_of_working_days' => (float) $leave->noworkday,
                ...$this->durationPayload($leave),
                'authoritative_number_of_working_days' => $workdays['number_of_working_days'],
                'workday_breakdown' => $workdays['days'],
                'requested_funding' => $fundingSummary['requested'],
                'final_funding' => $fundingSummary['final'],
                'funding_display' => $fundingDisplay,
                'paid_leave_placement' => $this->leavePaidPlacementService->displayForLeave((int) $leave->id),
                'primary_funding' => $primaryFunding,
                'primary_funding_label' => $primaryFundingLabel,
                'historical_filing_funding' => $fundingDisplay['requested'],
                'schedule_review' => $scheduleReview,
                'dtr_effect' => $scheduleReview['dtr_effect'],
                'status' => $effectiveStatus['status_label'],
                'status_code' => $effectiveStatus['status_code'],
                'approval_status' => $effectiveStatus['approval_label'],
                'effective_status' => $effectiveStatus,
                'purpose' => $leave->purpose ?? '',
                'spentname' => $leave->spentname ?? '',
                'department_approver' => $leave->headApprover ? $this->employeePickerName($leave->headApprover) : '',
                'hr_approver' => $leave->hrApprover ? $this->employeePickerName($leave->hrApprover) : '',
            ],
        ]);
    }

    public function show(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);

        abort_if((int) ($leave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be edited.');

        $leave->load([
            'headApprover',
            'hrApprover',
            'hrApprovalRecord',
            'supervisorApprovalRecord',
        ]);

        $filingDate = Carbon::parse($leave->filingdate)->toDateString();
        $balance = $this->leaveCreditBalanceService->calculate(
            $employee,
            Carbon::parse($filingDate)->year,
            $filingDate,
            $leave->id
        );

        $typeInfo = $this->decodeLeaveType($leave->modleave, $leave->modname);
        $fundingSummary = $this->leaveFundingProposalService->summary((int) $leave->id);
        $requestedFunding = collect($fundingSummary['requested_active'] ?? [])
            ->keyBy(fn ($row) => $row->bucket ?: $row->funding_kind);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'                       => $leave->id,
                'filing_date'              => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'leave_type'               => $typeInfo['leave_type'],
                'leave_type_other'         => $typeInfo['leave_type_other'],
                'spentleave_code'          => (int) ($leave->spentleave ?? 0),
                'spentname'                => $leave->spentname ?? '',
                'nwd'                      => (float) $leave->noworkday,
                ...$this->durationPayload($leave),
                'inclusive_from'           => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'             => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'purpose'                  => $leave->purpose ?? '',
                'commutation'              => $this->decodeCommutation($leave->commu),
                'apply_sl'                 => (float) $leave->slnoday,
                'apply_vl'                 => (float) $leave->vlnoday,
                'apply_sil'                => (float) ($leave->silnoday ?? 0),
                'apply_total'              => (float) $leave->leavenoday,
                'requested_unpaid'         => (float) ($requestedFunding->get('unpaid')?->days ?? 0),
                'requested_other'          => (float) ($requestedFunding->get('other')?->days ?? 0),
                'funding_version'          => $fundingSummary['requested_version'],
                'recommended_by_id'        => $leave->headapp,
                'recommended_by'           => $leave->headApprover ? $this->employeePickerName($leave->headApprover) : '',
                'approved_with_pay'        => (float) $leave->appday,
                'approved_without_pay'     => (float) $leave->appwpay,
                'approved_others'          => (float) $leave->appother,
                'approved_others_text'     => $leave->appdayname ?? '',
                'disapproved_reason'       => (int) ($leave->apprec ?? 0) === 2 ? ($leave->apprecname ?? '') : '',
                'final_disapproved_reason' => $leave->hrApprovalRecord?->rem ?? '',
                ...$this->filingBalancePayload($balance, $filingDate),
                'status'                   => $this->resolveStatus($leave),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort(403, 'New leave applications use the configured Leave Type Setup filing flow.');
        abort_unless(auth()->user()?->can('create employee leave'), 403);

        $employee = $this->currentEmployee();
        $validated = $this->validateLeave($request);

        [$departmentApproverId, $departmentApproverSource] = $this->resolveDepartmentApprover($employee, $validated);

        $leave = DB::transaction(function () use (
            $validated,
            $employee,
            $departmentApproverId,
            $departmentApproverSource
        ) {
            $balance = $this->leaveCreditBalanceService->calculate(
                $employee,
                Carbon::parse($validated['filing_date'])->year,
                $validated['filing_date'],
                null,
                true,
                true
            );
            $this->leaveDurationService->assertNoActiveOverlap(
                (int) $employee->id,
                $validated['inclusive_from'],
                $validated['inclusive_to'],
            );
            $workdays = $this->leaveWorkdayCalculator->calculate(
                $employee,
                $validated['inclusive_from'],
                $validated['inclusive_to'],
                $validated['duration_type'],
            );
            $this->assertValidDurationSchedule($validated['duration_type'], $workdays['number_of_working_days'], $workdays['days']);
            $this->assertAuthoritativeNwd($validated['nwd'] ?? null, $workdays['number_of_working_days']);
            $allocation = $this->validatedFunding($validated, $workdays['number_of_working_days'], $balance);
            $placementContext = $this->leavePaidPlacementService->eligibility(
                $employee,
                $validated['inclusive_from'],
                $validated['inclusive_to'],
                $validated['duration_type'],
                $workdays,
                $allocation,
            );
            $this->validatePaidPlacementSelection($validated['paid_leave_placement'] ?? null, $placementContext);

            [$modleave, $modname] = $this->mapLeaveType(
                $validated['leave_type'],
                $validated['leave_type_other'] ?? null
            );

            [$spentleave, $spentname] = $this->mapSpentLeave($validated);

            $approvedById = $this->approvalFlowResolver->managerOrGeneralManagerId();

            $leaveAttributes = [
                'emid'       => $employee->id,
                'emdtrid'    => $employee->dtrid,
                'filingdate' => $validated['filing_date'],
                'modleave'   => $modleave,
                'modname'    => $modname,
                'spentleave' => $spentleave,
                'spentname'  => $spentname,
                'noworkday'  => $workdays['number_of_working_days'],
                'dincfdate'  => $validated['inclusive_from'],
                'dinctdate'  => $validated['inclusive_to'],
                'slnoday'    => $allocation['sl'],
                'vlnoday'    => $allocation['vl'],
                'leavenoday' => $allocation['total'],
                'purpose'    => $validated['purpose'] ?? '',
                'commu'      => 0,
                'appday'     => 0,
                'appwpay'    => 0,
                'appdayname' => '',
                'appother'   => 0,
                'apprec'     => 0,
                'apprecname' => '',
                'hrapp'      => $approvedById,
                'headapp'    => $departmentApproverId,
                'department_approver_source' => $departmentApproverSource,
                'remslnoday' => $balance['display_available_sl'],
                'remvlnoday' => $balance['display_available_vl'],
                'hrrev'      => 0,
            ];
            if (Schema::hasColumn('leavefile', 'branch_id_at_filing')) {
                $branchIdAtFiling = $employee->branchDetail?->getKey();
                $leaveAttributes['branch_id_at_filing'] = $branchIdAtFiling === null ? null : (int) $branchIdAtFiling;
            }
            if (Schema::hasColumn('leavefile', 'duration_type')) {
                $leaveAttributes['duration_type'] = $validated['duration_type'];
            }
            $leave = LeaveFile::create($leaveAttributes);

            // These fields are intentionally assigned after create(): the
            // bucket and SIL reservation amount are server-authoritative and
            // are not part of the client mass-assignment surface.
            if (Schema::hasColumn('leavefile', 'silnoday')) {
                $leave->silnoday = $allocation['sil'];
            }
            if (Schema::hasColumn('leavefile', 'remsilnoday')) {
                $leave->remsilnoday = $balance['display_available_sil'];
            }
            if (Schema::hasColumn('leavefile', 'leave_credit_bucket')) {
                $leave->leave_credit_bucket = $allocation['bucket'];
            }
            if (Schema::hasColumn('leavefile', 'silnoday')
                || Schema::hasColumn('leavefile', 'remsilnoday')
                || Schema::hasColumn('leavefile', 'leave_credit_bucket')) {
                $leave->save();
            }

            $this->leaveFundingProposalService->replaceRequested(
                $leave,
                $allocation,
                auth()->id() ? (int) auth()->id() : null,
                (int) $employee->id,
            );
            if ($placementContext['eligible']) {
                $fundingVersion = $this->leaveFundingProposalService->summary((int) $leave->id)['requested_version'];
                $this->leavePaidPlacementService->storeRequested(
                    $leave,
                    (string) $validated['paid_leave_placement'],
                    (int) $fundingVersion,
                    $placementContext,
                    auth()->id() ? (int) auth()->id() : null,
                    (int) $employee->id,
                );
            }

            Leavesuperapp::updateOrCreate(
                ['leavefile' => $leave->id],
                ['rem' => 0]
            );

            return $leave;
        });

        $leave->loadMissing('headApprover');

        $this->writeActivityLog(
            actionKey: 'create',
            activity: 'Submitted leave application: id=' . $leave->id . ', ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave application submitted successfully.',
            // Additive confirmation fields let the mobile API prove that the
            // same HRMIS filing transaction committed without changing the
            // existing web form's success contract.
            'data' => [
                'id' => (int) $leave->id,
                'persisted' => true,
            ],
        ]);
    }

    public function update(Request $request, LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('edit employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if((int) ($leave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be edited.');

        $leave->loadMissing('headApprover');
        $originalSummary = $this->leaveAuditSummary($leave, $employee);

        $validated = $this->validateLeave($request);

        [$departmentApproverId, $departmentApproverSource] = $leave->department_approver_source === null
            ? [(int) ($leave->headapp ?? 0), null]
            : $this->resolveDepartmentApprover($employee, $validated);

        DB::transaction(function () use (
            $leave,
            $validated,
            $employee,
            $departmentApproverId,
            $departmentApproverSource
        ) {
            $lockedLeave = LeaveFile::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            abort_if((int) $lockedLeave->emid !== (int) $employee->id, 403);
            abort_if((int) ($lockedLeave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be edited.');

            if (array_key_exists('funding_version', $validated)
                && $this->leaveFundingProposalService->hasSchema()) {
                $actualVersion = $this->leaveFundingProposalService->summary((int) $lockedLeave->id)['requested_version'];
                abort_if((int) $validated['funding_version'] !== $actualVersion, 409, 'The leave funding changed while this edit was open. Reload before saving.');
            }

            $balance = $this->leaveCreditBalanceService->calculate(
                $employee,
                Carbon::parse($validated['filing_date'])->year,
                $validated['filing_date'],
                (int) $leave->id,
                true,
                true
            );

            $this->leaveDurationService->assertNoActiveOverlap(
                (int) $employee->id,
                $validated['inclusive_from'],
                $validated['inclusive_to'],
                (int) $lockedLeave->id,
            );
            $workdays = $this->leaveWorkdayCalculator->calculate(
                $employee,
                $validated['inclusive_from'],
                $validated['inclusive_to'],
                $validated['duration_type'],
            );
            $this->assertValidDurationSchedule($validated['duration_type'], $workdays['number_of_working_days'], $workdays['days']);
            $this->assertAuthoritativeNwd($validated['nwd'] ?? null, $workdays['number_of_working_days']);
            $allocation = $this->validatedFunding($validated, $workdays['number_of_working_days'], $balance);
            $placementContext = $this->leavePaidPlacementService->eligibility(
                $employee,
                $validated['inclusive_from'],
                $validated['inclusive_to'],
                $validated['duration_type'],
                $workdays,
                $allocation,
            );
            $this->validatePaidPlacementSelection($validated['paid_leave_placement'] ?? null, $placementContext);

            [$modleave, $modname] = $this->mapLeaveType(
                $validated['leave_type'],
                $validated['leave_type_other'] ?? null
            );

            [$spentleave, $spentname] = $this->mapSpentLeave($validated);

            $approvedById = $this->approvalFlowResolver->managerOrGeneralManagerId((int) ($leave->hrapp ?? 0) ?: null);

            $leaveAttributes = [
                'filingdate' => $validated['filing_date'],
                'modleave'   => $modleave,
                'modname'    => $modname,
                'spentleave' => $spentleave,
                'spentname'  => $spentname,
                'noworkday'  => $workdays['number_of_working_days'],
                'dincfdate'  => $validated['inclusive_from'],
                'dinctdate'  => $validated['inclusive_to'],
                'slnoday'    => $allocation['sl'],
                'vlnoday'    => $allocation['vl'],
                'leavenoday' => $allocation['total'],
                'purpose'    => $validated['purpose'] ?? '',
                'headapp'    => $departmentApproverId,
                'department_approver_source' => $departmentApproverSource,
                'hrapp'      => $approvedById,
                'remslnoday' => $balance['display_available_sl'],
                'remvlnoday' => $balance['display_available_vl'],
            ];
            if (Schema::hasColumn('leavefile', 'duration_type')) {
                $leaveAttributes['duration_type'] = $validated['duration_type'];
            }
            $lockedLeave->update($leaveAttributes);

            if (Schema::hasColumn('leavefile', 'silnoday')) {
                $lockedLeave->silnoday = $allocation['sil'];
            }
            if (Schema::hasColumn('leavefile', 'remsilnoday')) {
                $lockedLeave->remsilnoday = $balance['display_available_sil'];
            }
            if (Schema::hasColumn('leavefile', 'leave_credit_bucket')) {
                $lockedLeave->leave_credit_bucket = $allocation['bucket'];
            }
            if (Schema::hasColumn('leavefile', 'silnoday')
                || Schema::hasColumn('leavefile', 'remsilnoday')
                || Schema::hasColumn('leavefile', 'leave_credit_bucket')) {
                $lockedLeave->save();
            }

            $this->leaveFundingProposalService->replaceRequested(
                $lockedLeave,
                $allocation,
                auth()->id() ? (int) auth()->id() : null,
                (int) $employee->id,
            );
            if ($placementContext['eligible']) {
                $fundingVersion = $this->leaveFundingProposalService->summary((int) $lockedLeave->id)['requested_version'];
                $this->leavePaidPlacementService->storeRequested(
                    $lockedLeave,
                    (string) $validated['paid_leave_placement'],
                    (int) $fundingVersion,
                    $placementContext,
                    auth()->id() ? (int) auth()->id() : null,
                    (int) $employee->id,
                );
            } else {
                $this->leavePaidPlacementService->supersedePending($lockedLeave);
            }
        });

        $leave->refresh()->loadMissing('headApprover');

        $this->writeActivityLog(
            actionKey: 'update',
            activity: 'Updated leave application: id=' . $leave->id
            . '. Previous: ' . $originalSummary
            . '. New: ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave application updated successfully.',
        ]);
    }

    public function destroy(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete employee leave'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if((int) ($leave->apprec ?? 0) !== 0, 422, 'Only leave records awaiting superior approval can be deleted.');

        $leave->loadMissing('headApprover');
        $leaveSummary = $this->leaveAuditSummary($leave, $employee);

        DB::transaction(function () use ($leave) {
            $leave->update([
                'apprec' => 2,
                'apprecname' => 'Deleted filing converted to disapproved.',
                'hrrev' => 2,
            ]);

            Leavesuperapp::updateOrCreate(
                ['leavefile' => $leave->id],
                ['rem' => 2]
            );

            $approvalValues = ['rem' => 2, 'slapp' => 0, 'vlapp' => 0];
            if (Schema::hasColumn('leavehrapp', 'silapp')) {
                $approvalValues['silapp'] = 0;
            }
            DB::table('leavehrapp')->updateOrInsert(['leavefile' => $leave->id], $approvalValues);

            Leaveconsume::where('leavefile', $leave->id)->delete();

            if (Schema::hasTable('leave_request_funding_allocations')) {
                DB::table('leave_request_funding_allocations')
                    ->where('leavefile_id', $leave->id)
                    ->where('status', 'active')
                    ->update(['status' => 'voided', 'reversed_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: 'Converted deleted leave application to disapproved: id=' . $leave->id . ', ' . $leaveSummary . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave application marked as disapproved successfully.',
        ]);
    }

    public function dtrForm(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('set leave dtr'), 403);

        $employee = $this->currentEmployee();

        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if(!$this->isFinalApproved($leave), 422, 'DTR can only be set after final leave approval.');
        abort_if(
            $this->leaveScheduleReviewService->effectStatus($leave) !== 'Pending Legacy Recovery',
            422,
            'This leave already follows the automatic final-approval DTR workflow.'
        );

        $schedule = $this->scheduleResolver->resolve($employee, Carbon::parse($leave->dincfdate)->toDateString());

        $resumeDate = Carbon::parse($leave->dinctdate)->addDay();
        while ($resumeDate->isWeekend()) {
            $resumeDate->addDay();
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'             => $leave->id,
                'inclusive_from' => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'   => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'resume_date'    => $resumeDate->format('Y-m-d'),
                'in_am'          => substr((string) ($schedule['am_in'] ?? '08:00'), 0, 5),
                'out_am'         => substr((string) ($schedule['am_out'] ?? '12:00'), 0, 5),
                'in_pm'          => substr((string) ($schedule['pm_in'] ?? '13:00'), 0, 5),
                'out_pm'         => substr((string) ($schedule['pm_out'] ?? '17:00'), 0, 5),
            ],
        ]);
    }

    public function print(LeaveFile $leave): View
    {
        app(LeaveFilingLegacyGuard::class)->assertLegacy($leave);
        abort_unless(auth()->user()?->can('employee leave print'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);

        $this->writeActivityLog(
            actionKey: 'print',
            activity: 'Printed leave request form: id=' . $leave->id . ', ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        return view(
            'pages.employee_page.filling.leave.leave_request_print',
            $this->printService->buildPrintablePayload($leave)
        );
    }

    /** Generate the same private Leave application PDF used by the web download. */
    public function download(LeaveFile $leave, PdfDownloadService $pdf)
    {
        app(LeaveFilingLegacyGuard::class)->assertLegacy($leave);
        abort_unless(auth()->user()?->can('employee leave print'), 403);

        $employee = $this->currentEmployee();
        abort_if((int) $leave->emid !== (int) $employee->id, 403);

        $this->writeActivityLog(
            actionKey: 'download',
            activity: 'Downloaded leave request PDF: id=' . $leave->id . ', ' . $this->leaveAuditSummary($leave, $employee) . '.',
            employeeId: (int) $employee->id
        );

        $payload = $this->printService->buildPrintablePayload(
            $leave,
            $this->printService->settingsForPdfDownload()
        );
        $payload['pdf_stylesheet'] = $this->pdfStylesheet();

        $filingDate = $leave->filingdate ?? $leave->dincfdate;
        $filename = PdfFilename::make([
            'Leave_Application',
            'ID_' . $leave->getKey(),
            $filingDate?->format('Y-m-d'),
            $employee->full_name ?: 'Employee_' . $employee->id,
        ]);

        return $pdf->download(
            'pages.employee_page.filling.leave.leave_request_print',
            $payload,
            $filename,
            'A4 portrait'
        );
    }

    private function pdfStylesheet(): string
    {
        $path = public_path('css/print/leave-request-form.css');
        abort_unless(is_readable($path), 500, 'Leave PDF styles are unavailable.');
        $stylesheet = file_get_contents($path);
        abort_if($stylesheet === false, 500, 'Leave PDF styles are unavailable.');

        return $stylesheet;
    }

    public function saveDtr(Request $request, LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('set leave dtr'), 403);

        $employee = $this->currentEmployee();

        abort_if((int) $leave->emid !== (int) $employee->id, 403);
        abort_if(!$this->isFinalApproved($leave), 422, 'DTR can only be set after final leave approval.');
        abort_if(
            $this->leaveScheduleReviewService->effectStatus($leave) !== 'Pending Legacy Recovery',
            422,
            'This leave already follows the automatic final-approval DTR workflow.'
        );

        $validated = $request->validate([
            'resume_date' => ['required', 'date'],
            'in_am'       => ['required', 'date_format:H:i'],
            'out_am'      => ['required', 'date_format:H:i'],
            'in_pm'       => ['required', 'date_format:H:i'],
            'out_pm'      => ['required', 'date_format:H:i'],
        ]);

        DB::transaction(function () use ($leave, $validated) {
            $this->leaveDtrEffectService->apply($leave, [
                'resume_date' => $validated['resume_date'],
                'in_am' => $validated['in_am'],
                'out_am' => $validated['out_am'],
                'in_pm' => $validated['in_pm'],
                'out_pm' => $validated['out_pm'],
            ]);
        });

        $this->writeActivityLog(
            actionKey: 'update',
            activity: 'Saved leave DTR schedule: leave_id=' . $leave->id
            . ', employee=' . $this->formatEmployeeReference($employee)
            . ', inclusive_date=' . $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate)
            . ', resume_date=' . $validated['resume_date']
            . ', in_am=' . $validated['in_am']
            . ', out_am=' . $validated['out_am']
            . ', in_pm=' . $validated['in_pm']
            . ', out_pm=' . $validated['out_pm'] . '.',
            employeeId: (int) $employee->id
        );

        return response()->json([
            'success' => true,
            'message' => 'DTR schedule saved successfully.',
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::with(['supervisor'])->find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::with(['supervisor'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::with(['supervisor'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function validateLeave(Request $request): array
    {
        $validated = $request->validate([
            'filing_date'                => ['required', 'date'],
            'leave_type'                 => ['required', 'string', 'in:Vacation Leave,Sick Leave,Maternity/Paternity,Forced Leave,Others,Service Incentive Leave'],
            'leave_type_other'           => ['nullable', 'string', 'max:255'],
            'leave_spent_vacation'       => ['nullable', 'string', 'max:255'],
            'leave_spent_vacation_note'  => ['nullable', 'string'],
            'leave_spent_sick'           => ['nullable', 'string', 'max:255'],
            'leave_spent_sick_note'      => ['nullable', 'string'],
            'leave_spent_maternity_note' => ['nullable', 'string'],
            'leave_spent_forced_note'    => ['nullable', 'string'],
            'leave_spent_other_note'     => ['nullable', 'string'],
            'nwd'                        => ['nullable', 'numeric', 'min:0'],
            'inclusive_from'             => ['required', 'date'],
            'inclusive_to'               => ['required', 'date', 'after_or_equal:inclusive_from'],
            'duration_type'              => ['nullable', 'string', 'in:whole_day,first_half,second_half,am,pm'],
            'paid_leave_placement'       => ['nullable', 'string', 'in:first_half,second_half'],
            'purpose'                    => ['nullable', 'string'],
            'apply_sl'                   => ['nullable', 'numeric', 'min:0'],
            'apply_vl'                   => ['nullable', 'numeric', 'min:0'],
            'apply_sil'                  => ['nullable', 'numeric', 'min:0'],
            'apply_total'                => ['nullable', 'numeric', 'min:0'],
            'requested_vl'               => ['nullable', 'numeric', 'min:0'],
            'requested_sl'               => ['nullable', 'numeric', 'min:0'],
            'requested_sil'              => ['nullable', 'numeric', 'min:0'],
            'requested_unpaid'           => ['nullable', 'numeric', 'min:0'],
            'requested_other'            => ['nullable', 'numeric', 'min:0'],
            'funding_version'            => ['nullable', 'integer', 'min:0'],
            'recommended_by_id'          => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        if ($validated['leave_type'] === 'Others' && empty($validated['leave_type_other'])) {
            throw ValidationException::withMessages([
                'leave_type_other' => 'Other leave type is required.',
            ]);
        }

        $validated['duration_type'] = $this->leaveDurationService->validate(
            $validated['leave_type'],
            $validated['duration_type'] ?? LeaveDurationService::WHOLE_DAY,
            $validated['inclusive_from'],
            $validated['inclusive_to'],
        );

        foreach (['nwd', 'apply_sl', 'apply_vl', 'apply_sil', 'apply_total', 'requested_vl', 'requested_sl', 'requested_sil', 'requested_unpaid', 'requested_other'] as $field) {
            if (array_key_exists($field, $validated) && $this->hasMoreThanThreeDecimals($validated[$field])) {
                throw ValidationException::withMessages([
                    $field => 'Leave days may contain at most three decimal places.',
                ]);
            }
        }

        if (
            in_array($validated['leave_type'], ['Vacation Leave', 'Sick Leave', 'Forced Leave', 'Service Incentive Leave'], true)
            && Carbon::parse($validated['inclusive_from'])->year !== Carbon::parse($validated['inclusive_to'])->year
        ) {
            throw ValidationException::withMessages([
                'inclusive_to' => 'Credit-consuming leave spanning two calendar years must be filed as separate requests for each year.',
            ]);
        }

        return $validated;
    }

    private function resolveDepartmentApprover(EmployeeModel $employee, array $validated): array
    {
        $resolution = $this->departmentApproverResolver->resolve(
            $employee,
            'leave',
            $validated['inclusive_from'],
            $validated['inclusive_to']
        );

        if (! $resolution->approver) {
            throw ValidationException::withMessages([
                'department_approver_employee_id' => 'No eligible configured Department Approver can approve this filing. Please contact an administrator.',
            ]);
        }

        return [(int) $resolution->approver->id, $resolution->approverType];
    }

    private function resolveStatus(LeaveFile $leave): string
    {
        return $this->leaveEffectiveStatusResolver->resolve($leave)['status_label'];
    }

    private function isFinalApproved(LeaveFile $leave): bool
    {
        return (int) ($leave->hrrev ?? 0) === 1;
    }

    private function formatInclusiveDate($from, $to): string
    {
        $fromDate = $from ? Carbon::parse($from)->format('Y-m-d') : '';
        $toDate = $to ? Carbon::parse($to)->format('Y-m-d') : '';

        return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
    }

    private function mapLeaveType(string $leaveType, ?string $other): array
    {
        return match ($leaveType) {
            'Vacation Leave'      => [1, 'Vacation Leave'],
            'Sick Leave'          => [2, 'Sick Leave'],
            'Maternity/Paternity' => [3, 'Maternity/Paternity'],
            'Forced Leave'        => [4, 'Forced Leave'],
            'Service Incentive Leave' => [6, 'Service Incentive Leave'],
            'Others'              => [5, $other ?: 'Others'],
            default               => [5, $other ?: $leaveType],
        };
    }

    private function decodeLeaveType($modleave, $modname): array
    {
        return match ((int) $modleave) {
            1       => ['leave_type' => 'Vacation Leave', 'leave_type_other' => ''],
            2       => ['leave_type' => 'Sick Leave', 'leave_type_other' => ''],
            3       => ['leave_type' => 'Maternity/Paternity', 'leave_type_other' => ''],
            4       => ['leave_type' => 'Forced Leave', 'leave_type_other' => ''],
            5       => ['leave_type' => 'Others', 'leave_type_other' => (string) $modname],
            6       => ['leave_type' => 'Service Incentive Leave', 'leave_type_other' => ''],
            default => ['leave_type' => 'Others', 'leave_type_other' => (string) $modname],
        };
    }

    private function mapSpentLeave(array $validated): array
    {
        if ($validated['leave_type'] === 'Vacation Leave') {
            $code = ($validated['leave_spent_vacation'] ?? '') === 'Abroad' ? 2 : 1;
            return [$code, $validated['leave_spent_vacation_note'] ?? ''];
        }

        if ($validated['leave_type'] === 'Sick Leave') {
            $code = ($validated['leave_spent_sick'] ?? '') === 'Out Patient' ? 4 : 3;
            return [$code, $validated['leave_spent_sick_note'] ?? ''];
        }

        if ($validated['leave_type'] === 'Maternity/Paternity') {
            return [0, $validated['leave_spent_maternity_note'] ?? ''];
        }

        if ($validated['leave_type'] === 'Forced Leave') {
            return [0, $validated['leave_spent_forced_note'] ?? ''];
        }

        return [0, $validated['leave_spent_other_note'] ?? ''];
    }

    private function mapCommutation(?string $value): int
    {
        return match ($value) {
            'Requested'     => 1,
            'Not Requested' => 2,
            default         => 0,
        };
    }

    private function decodeCommutation($value): ?string
    {
        return match ((int) $value) {
            1       => 'Requested',
            2       => 'Not Requested',
            default => null,
        };
    }

    /** @param array<string, mixed> $balance */
    private function filingBalancePayload(array $balance, string $filingDate): array
    {
        $isSilAware = (bool) ($balance['is_sil_aware'] ?? false);
        $availableTotal = $isSilAware
            ? ($balance['available_total_all_buckets'] ?? ((float) $balance['display_available_sl'] + (float) $balance['display_available_vl'] + (float) $balance['display_available_sil']))
            : ((float) $balance['display_available_sl'] + (float) $balance['display_available_vl']);
        $remainingTotal = $isSilAware
            ? round((float) $balance['display_remaining_sl'] + (float) $balance['display_remaining_vl'] + (float) $balance['display_remaining_sil'], 3)
            : round((float) $balance['display_remaining_sl'] + (float) $balance['display_remaining_vl'], 3);

        return [
            'configured' => (bool) $balance['configured'],
            'integrity_error' => (bool) $balance['integrity_error'],
            'domain_version' => $balance['domain_version'],
            'is_sil_aware' => $isSilAware,
            'available_sl' => $balance['display_available_sl'],
            'available_vl' => $balance['display_available_vl'],
            'available_sil' => $balance['display_available_sil'],
            'available_total' => round((float) $availableTotal, 3),
            'remaining_sl' => $balance['display_remaining_sl'],
            'remaining_vl' => $balance['display_remaining_vl'],
            'remaining_sil' => $balance['display_remaining_sil'],
            'remaining_total' => $remainingTotal,
            'reserved_sl' => $balance['reserved_sl'],
            'reserved_vl' => $balance['reserved_vl'],
            'reserved_sil' => $balance['reserved_sil'],
            'available_total_all_buckets' => round(
                (float) $balance['display_available_sl'] + (float) $balance['display_available_vl'] + (float) $balance['display_available_sil'],
                3
            ),
            'remaining_leave_value' => (float) ($balance['remaining_leave_value'] ?? 0),
            'balance_as_of' => Carbon::parse($filingDate)->format('M d, Y'),
            'credit_year' => (int) $balance['credit_year'],
            'warning' => implode(' ', $balance['integrity_warnings']),
        ];
    }

    /** @param array<string, mixed> $validated @param array<string, mixed> $balance */
    private function validatedFunding(array $validated, float $authoritativeNwd, array $balance): array
    {
        try {
            return $this->leaveFundingProposalService->validateRequestedFunding(
                $validated['leave_type'],
                $authoritativeNwd,
                $validated,
                $balance,
            );
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages([
                'requested_funding' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Keep the legacy SIL-aware validation seam available to older callers
     * while the active filing workflow uses LeaveFundingProposalService.
     *
     * @return array{sl: float, vl: float, sil: float, total: float, bucket: string|null}
     */
    private function validateFilingAllocationWithSil(
        string $leaveType,
        mixed $workingDays,
        mixed $submittedVl,
        mixed $submittedSl,
        mixed $submittedSil,
        array $balance,
        mixed $submittedTotal = null
    ): array {
        return $this->leaveCreditBalanceService->validateFilingAllocationWithSil(
            $leaveType,
            $workingDays,
            $submittedVl,
            $submittedSl,
            $submittedSil,
            $balance,
            $submittedTotal,
        );
    }

    private function assertAuthoritativeNwd(mixed $submitted, float $authoritative): void
    {
        if ($submitted === null || trim((string) $submitted) === '') {
            return;
        }

        if (abs((float) $submitted - $authoritative) > 0.0005) {
            throw ValidationException::withMessages([
                'nwd' => sprintf('Number of Working Days is server-calculated as %.3f for the selected dates.', $authoritative),
            ]);
        }
    }

    /** @param array<int, array<string, mixed>> $days */
    private function assertValidDurationSchedule(string $durationType, float $numberOfWorkingDays, array $days): void
    {
        if (! $this->leaveDurationService->isHalf($durationType)) {
            return;
        }

        $day = $days[0] ?? [];
        if (abs($numberOfWorkingDays - 0.5) > 0.0005 || ! ($day['has_valid_duration'] ?? false)) {
            throw ValidationException::withMessages([
                'duration_type' => 'The selected half-day is not available because the date is a rest day, holiday, or has no valid scheduled work segment.',
            ]);
        }
    }

    private function durationPayload(LeaveFile $leave): array
    {
        return $this->leaveDurationService->displayForLeave($leave);
    }

    /** @param array<string,mixed> $context */
    private function validatePaidPlacementSelection(?string $selection, array $context): void
    {
        if ($context['eligible'] ?? false) {
            if (! in_array($selection, [LeavePaidPlacementService::FIRST_HALF, LeavePaidPlacementService::SECOND_HALF], true)) {
                throw ValidationException::withMessages([
                    'paid_leave_placement' => 'Choose which half of the scheduled shift receives Paid Leave.',
                ]);
            }

            return;
        }

        if ($selection !== null && trim($selection) !== '') {
            throw ValidationException::withMessages([
                'paid_leave_placement' => 'Paid Leave placement is only available for an eligible single-day 0.500 paid and 0.500 unpaid request.',
            ]);
        }
    }

    private function hasMoreThanThreeDecimals(mixed $value): bool
    {
        $normalized = trim((string) ($value ?? ''));

        return preg_match('/^-?\d+\.(\d{4,})$/', $normalized) === 1;
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim($employee->fname . ' ' . $employee->mname . ' ' . $employee->lname);
    }

    private function employeePickerName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return 'id=' . (int) $employee->id
            . ', code=' . ($employee->ecode ?? 'Unknown')
            . ', name=' . $this->employeePickerName($employee);
    }

    private function formatApproverReference(?EmployeeModel $employee, ?int $employeeId): string
    {
        if (! $employee && ! $employeeId) {
            return 'N/A';
        }

        return 'id=' . ($employee?->id ?? $employeeId ?? 0)
            . ', name=' . ($employee ? $this->employeePickerName($employee) : 'Unknown');
    }

    private function leaveAuditSummary(LeaveFile $leave, EmployeeModel $employee): string
    {
        $typeInfo = $this->decodeLeaveType($leave->modleave, $leave->modname);

        return 'employee=' . $this->formatEmployeeReference($employee)
            . ', filing_date=' . ($leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : 'N/A')
            . ', leave_type=' . $typeInfo['leave_type']
            . ($typeInfo['leave_type'] === 'Others' && $typeInfo['leave_type_other'] !== ''
                ? ', leave_type_other=' . $typeInfo['leave_type_other']
                : '')
            . ', inclusive_date=' . $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate)
            . ', duration=' . $this->leaveDurationService->normalize($leave->duration_type ?? LeaveDurationService::WHOLE_DAY)
            . ', nwd=' . (float) ($leave->noworkday ?? 0)
            . ', apply_sl=' . (float) ($leave->slnoday ?? 0)
            . ', apply_vl=' . (float) ($leave->vlnoday ?? 0)
            . ', apply_total=' . (float) ($leave->leavenoday ?? 0)
            . ', recommended_by=' . $this->formatApproverReference($leave->headApprover, $leave->headapp)
            . ', purpose=' . trim((string) ($leave->purpose ?? ''))
            . ', status=' . $this->resolveStatus($leave);
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep existing employee leave flows working even if audit logging fails.
        }
    }
}
