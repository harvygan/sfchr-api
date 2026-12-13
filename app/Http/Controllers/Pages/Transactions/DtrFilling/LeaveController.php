<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\DtrFilling;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\Leaveconsume;
use App\Models\LeaveFile;
use App\Models\Leavehrapp;
use App\Services\DTR\DtrEvaluationService;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveDtrEffectService;
use App\Services\Leave\LeaveDurationService;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Leave\LeavePaidPlacementService;
use App\Services\Leave\LeaveCreditReconciliationService;
use App\Services\Leave\LeaveScheduleReviewService;
use App\Services\LeavePrintService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class LeaveController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeavePrintService $printService,
        private readonly LeaveCreditBalanceService $leaveCreditBalanceService,
        private readonly LeaveFundingProposalService $leaveFundingProposalService,
        private readonly LeavePaidPlacementService $leavePaidPlacementService,
        private readonly LeaveDtrEffectService $leaveDtrEffectService,
        private readonly LeaveScheduleReviewService $leaveScheduleReviewService
    ) {
        $this->middleware('permission:transaction leave')->only([
            'index',
            'loadPending',
            'loadApproved',
            'loadDisapproved',
            'show',
        ]);

        $this->middleware('permission:approve transaction leave')->only([
            'approve',
        ]);

        $this->middleware('permission:disapprove transaction leave')->only([
            'disapprove',
        ]);

        $this->middleware('permission:admin leave print')->only([
            'print',
        ]);

        $this->middleware('permission:employee leave print settings manage')->only([
            'printSettings',
            'savePrintSettings',
        ]);
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('transaction leave'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed leave approval page.'
        );

        return view('pages.transaction.dtr_filling.leave', [
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'combranch', 'name']),
        ]);
    }

    public function loadPending(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction leave'), 403);

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $this->getRows($request),
            ],
        ]);
    }

    public function loadApproved(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction leave'), 403);

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $this->getRows($request, 'approved'),
            ],
        ]);
    }

    public function loadDisapproved(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction leave'), 403);

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $this->getRows($request, 'disapproved'),
            ],
        ]);
    }

    public function show(LeaveFile $leave): JsonResponse
    {
        abort_unless(auth()->user()?->can('transaction leave'), 403);

        $leave->load([
            'employee.department',
            'employee.branchDetail',
            'employee.position',
            'headApprover',
            'hrApprover',
            'supervisorApprovalRecord',
            'hrApprovalRecord',
        ]);

        $filingDate = Carbon::parse($leave->filingdate);
        $balance = $this->leaveCreditBalanceService->calculate(
            $leave->employee,
            $filingDate->year,
            $filingDate,
            (int) $leave->id,
        );
        $fundingSummary = $this->leaveFundingProposalService->summary((int) $leave->id);
        $fundingDisplay = $this->leaveFundingProposalService->displaySummary($leave, $fundingSummary);
        $scheduleReview = $this->leaveScheduleReviewService->review($leave);
        $finalFunding = $fundingDisplay['final'];
        $isPending = (int) ($leave->apprec ?? 0) === 1 && (int) ($leave->hrrev ?? 0) === 0;
        $currentProjection = $isPending
            ? $this->leaveFundingProposalService->validateRequestedFunding(
                $this->leaveTypeName($leave),
                (float) $leave->noworkday,
                [],
                $balance,
            )
            : null;
        $availableTotal = (float) ($balance['display_available_vl'] ?? 0)
            + (float) ($balance['display_available_sl'] ?? 0)
            + (float) ($balance['display_available_sil'] ?? 0);
        $reservedTotal = (float) ($balance['reserved_vl'] ?? 0)
            + (float) ($balance['reserved_sl'] ?? 0)
            + (float) ($balance['reserved_sil'] ?? 0);

        return response()->json([
            'status' => true,
            'data'   => [
                'id'                   => $leave->id,
                'employee_name'        => $leave->employee?->full_name ?? '',
                'employee_code'        => $leave->employee?->ecode ?? '',
                'designation'          => $leave->employee?->displayPositionTitle() ?? '—',
                'department'           => $leave->employee?->department?->name ?? '',
                'branch'               => $leave->employee?->branchDetail?->name ?? '',
                'filing_date'          => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'inclusive_from'       => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'         => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'leave_type'           => $leave->modname ?? '',
                'purpose'              => $leave->purpose ?? '',
                'nwd'                  => (float) $leave->noworkday,
                ...$this->durationPayload($leave),
                'apply_sl'             => (float) $leave->slnoday,
                'apply_vl'             => (float) $leave->vlnoday,
                'apply_sil'            => (float) ($leave->silnoday ?? 0),
                'leave_credit_bucket'  => $leave->leave_credit_bucket,
                'apply_total'          => (float) $leave->leavenoday,
                'requested_funding'    => $fundingSummary,
                'funding_display'      => $fundingDisplay,
                'funding_version'      => $fundingSummary['requested_version'],
                'current_projection'   => $currentProjection,
                'approval_fingerprint' => $isPending
                    ? $this->leaveFundingProposalService->approvalFingerprint(
                        $leave,
                        $balance,
                        (int) $fundingSummary['requested_version'],
                    )
                    : null,
                'available_vl'         => (float) ($balance['display_available_vl'] ?? 0),
                'available_sl'         => (float) ($balance['display_available_sl'] ?? 0),
                'available_sil'        => (float) ($balance['display_available_sil'] ?? 0),
                'available_total'      => round($availableTotal, 3),
                'reserved_vl'          => (float) ($balance['reserved_vl'] ?? 0),
                'reserved_sl'          => (float) ($balance['reserved_sl'] ?? 0),
                'reserved_sil'         => (float) ($balance['reserved_sil'] ?? 0),
                'reserved_total'       => round($reservedTotal, 3),
                'available_for_request_total' => round($availableTotal, 3),
                'other_reserved_total' => round($reservedTotal, 3),
                'spentname'            => $leave->spentname ?? '',
                'status'               => $this->resolveFinalStatus($leave),
                'recommended_by'       => $leave->headApprover?->full_name ?? '',
                'superior_remark'      => $this->resolveSuperiorRemark($leave),
                'approved_with_pay'    => (float) ($leave->appday ?? 0),
                'approved_without_pay' => (float) ($leave->appwpay ?? 0),
                'approved_others'      => (float) ($leave->appother ?? 0),
                'approved_others_text' => $leave->appdayname ?? '',
                'hr_remark'            => $leave->apprecname ?? '',
                'schedule_review'      => $scheduleReview,
                'dtr_effect'           => $scheduleReview['dtr_effect'],
                'final_funding'        => $finalFunding,
                'funding_reason'       => $fundingDisplay['funding_reason'],
                'approval_actor'       => $leave->hrApprover?->full_name ?? '',
                'approval_date'        => $leave->hrApprovalRecord?->created_at ?? null,
            ],
        ]);
    }

    public function print(LeaveFile $leave): View
    {
        abort_unless(auth()->user()?->can('admin leave print'), 403);

        $this->logActivity(
            actionKey: 'print',
            activity: 'Printed leave request form from leave transaction page: id=' . $leave->id . '.',
            employeeId: (int) ($leave->emid ?? 0) ?: null
        );

        return view(
            'pages.employee_page.filling.leave.leave_request_print',
            $this->printService->buildPrintablePayload($leave)
        );
    }

    public function printSettings(): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee leave print settings manage'), 403);

        return response()->json([
            'status' => true,
            'settings' => $this->printService->settings(),
        ]);
    }

    public function savePrintSettings(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee leave print settings manage'), 403);

        $validated = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_contact' => ['nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'show_logo' => ['nullable', 'boolean'],
            'auto_print' => ['nullable', 'boolean'],
            'approved_by_label' => ['nullable', 'string', 'max:255'],
            'approved_by_signature_label' => ['nullable', 'string', 'max:255'],
            'president_name' => ['nullable', 'string', 'max:255'],
            'president_label' => ['nullable', 'string', 'max:255'],
            'president_signature_label' => ['nullable', 'string', 'max:255'],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $settings = $this->printService->saveSettings($validated, auth()->id());

        return response()->json([
            'status' => true,
            'message' => 'Leave print settings saved successfully.',
            'settings' => $settings,
        ]);
    }

    public function approve(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('approve transaction leave'), 403);

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:leavefile,id'],
            'approved_with_pay'    => ['nullable', 'numeric', 'min:0'],
            'approved_without_pay' => ['nullable', 'numeric', 'min:0'],
            'approved_others'      => ['nullable', 'numeric', 'min:0'],
            'approved_vl'          => ['nullable', 'numeric', 'min:0'],
            'approved_sl'          => ['nullable', 'numeric', 'min:0'],
            'approved_sil'         => ['nullable', 'numeric', 'min:0'],
            'approved_unpaid'      => ['nullable', 'numeric', 'min:0'],
            'approved_other'       => ['nullable', 'numeric', 'min:0'],
            'funding_version'      => ['nullable', 'integer', 'min:0'],
            'approval_fingerprint' => ['nullable', 'string', 'size:64'],
            'funding_reason'       => ['nullable', 'string', 'max:2000'],
            'approved_others_text' => ['nullable', 'string', 'max:255'],
            'hr_remark'            => ['nullable', 'string', 'max:1000'],
        ]);

        $leave = LeaveFile::with(['employee'])->findOrFail($validated['id']);

        abort_if((int) ($leave->apprec ?? 0) !== 1, 422, 'Only recommended leave applications can be finally approved.');
        abort_if((int) ($leave->hrrev ?? 0) !== 0, 422, 'Only pending final leave applications can be approved.');

        $approvedWithPay = (float) ($validated['approved_with_pay'] ?? 0);
        $approvedWithoutPay = (float) ($validated['approved_without_pay'] ?? 0);
        $approvedOthers = (float) ($validated['approved_others'] ?? 0);

        try {
            DB::transaction(function () use ($leave, $validated, $approvedWithPay, $approvedWithoutPay, $approvedOthers) {
                $employee = EmployeeModel::query()
                    ->whereKey((int) $leave->emid)
                    ->lockForUpdate()
                    ->first();
                abort_if(! $employee, 422, 'The leave request employee record is unavailable.');

            $lockedLeave = LeaveFile::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            $lockedLeave->setRelation('employee', $employee);
            abort_if((int) ($lockedLeave->apprec ?? 0) !== 1, 422, 'Only recommended leave applications can be finally approved.');
            abort_if((int) ($lockedLeave->hrrev ?? 0) !== 0, 422, 'Only pending final leave applications can be approved.');

            $fundingSummary = $this->leaveFundingProposalService->summary((int) $lockedLeave->id);
            if (array_key_exists('funding_version', $validated)
                && $this->leaveFundingProposalService->hasSchema()) {
                $actualVersion = $fundingSummary['requested_version'];
                abort_if((int) $validated['funding_version'] !== $actualVersion, 409, 'The leave funding changed while this review was open. Reload before approving.');
            }

            $filingDate = Carbon::parse($lockedLeave->filingdate);
            if (LeaveCreditReconciliationService::hasSchema()) {
                $authority = app(LeaveCreditReconciliationService::class)->current(
                    (int) $employee->id,
                    $filingDate->year,
                    true,
                );
                if ($authority?->policy_revision_id !== null
                    && Schema::hasTable('leave_credit_policy_revisions')) {
                    DB::table('leave_credit_policy_revisions')
                        ->where('id', (int) $authority->policy_revision_id)
                        ->lockForUpdate()
                        ->first();
                }
            }
            $balance = $this->leaveCreditBalanceService->calculate(
                $employee,
                $filingDate->year,
                $filingDate,
                (int) $lockedLeave->id,
                true,
                true
            );

            if (($validated['approval_fingerprint'] ?? null) !== null
                && ! hash_equals(
                    $this->leaveFundingProposalService->approvalFingerprint(
                        $lockedLeave,
                        $balance,
                        (int) $fundingSummary['requested_version'],
                    ),
                    (string) $validated['approval_fingerprint'],
                )) {
                abort(409, 'The current leave authority or reservation state changed while this review was open. Reload before approving.');
            }

            $hasNormalizedFunding = $this->leaveFundingProposalService->hasSchema()
                && $fundingSummary['requested'] !== [];
            $finalFunding = null;
            if ($hasNormalizedFunding) {
                $finalFunding = $this->finalFundingFromRequest($lockedLeave, $validated, $fundingSummary);
            }

            if ($hasNormalizedFunding) {
                $this->assertFinalFundingAvailable($lockedLeave, $finalFunding, $balance);
            } else {
                $this->assertFinalLeaveCreditAvailability($lockedLeave, $balance);
            }

            $placementFunding = $finalFunding ?? [
                'paid_total' => $approvedWithPay,
                'unpaid' => $approvedWithoutPay,
                'other' => $approvedOthers,
                'total' => (float) $lockedLeave->noworkday,
            ];
            $this->leavePaidPlacementService->approveFinal(
                $lockedLeave,
                $placementFunding,
                (int) $fundingSummary['requested_version'],
                (int) $fundingSummary['final_version'] + 1,
                auth()->id() ? (int) auth()->id() : null,
                (int) $employee->id,
            );

            $lockedLeave->update([
                'appday'     => $hasNormalizedFunding ? $finalFunding['paid_total'] : $approvedWithPay,
                'appwpay'    => $hasNormalizedFunding ? $finalFunding['unpaid'] : $approvedWithoutPay,
                'appother'   => $hasNormalizedFunding ? $finalFunding['other'] : $approvedOthers,
                'appdayname' => $validated['approved_others_text'] ?? '',
                'apprecname' => $validated['hr_remark'] ?? '',
                'hrrev'      => 1,
            ]);

            if ($hasNormalizedFunding) {
                $lockedLeave->slnoday = $finalFunding['sl'];
                $lockedLeave->vlnoday = $finalFunding['vl'];
                if (Schema::hasColumn('leavefile', 'silnoday')) {
                    $lockedLeave->silnoday = $finalFunding['sil'];
                }
                $lockedLeave->leavenoday = $finalFunding['total'];
                if (Schema::hasColumn('leavefile', 'leave_credit_bucket')) {
                    $lockedLeave->leave_credit_bucket = $finalFunding['bucket'];
                }
                $lockedLeave->save();
                $this->leaveFundingProposalService->finalize(
                    $lockedLeave,
                    $finalFunding,
                    auth()->id() ? (int) auth()->id() : null,
                    (int) $employee->id,
                    $validated['funding_reason'] ?? $validated['hr_remark'] ?? null,
                );
            }

            $approval = Leavehrapp::updateOrCreate(
                ['leavefile' => $lockedLeave->id],
                [
                    'rem'   => 1,
                    'slapp' => (float) ($lockedLeave->slnoday ?? 0),
                    'vlapp' => (float) ($lockedLeave->vlnoday ?? 0),
                ]
            );

            if (Schema::hasColumn('leavehrapp', 'silapp')) {
                $approval->silapp = (float) ($lockedLeave->silnoday ?? 0);
                $approval->save();
            }

            $consumption = Leaveconsume::updateOrCreate(
                ['leavefile' => $lockedLeave->id],
                [
                    'datefile'   => $lockedLeave->filingdate,
                    'sl'         => (float) ($lockedLeave->slnoday ?? 0),
                    'vl'         => (float) ($lockedLeave->vlnoday ?? 0),
                    'dateeffect' => $lockedLeave->dincfdate,
                    'emid'       => $lockedLeave->emid,
                ]
            );

            if (Schema::hasColumn('leaveconsume', 'sil')) {
                $consumption->sil = (float) ($lockedLeave->silnoday ?? 0);
                $consumption->save();
            }

                // Final HR approval must immediately flow through the DTR
                // print/evaluation snapshot. LeaveDtrEffectService creates
                // the approved leave rows, while the evaluator writes the
                // visible "Leave" values consumed by DTR Print.
                $this->leaveDtrEffectService->apply($lockedLeave);
                $this->refreshLeaveDtrPrint($lockedLeave);
                if (LeaveCreditReconciliationService::hasSchema()) {
                    app(LeaveCreditReconciliationService::class)->reconcileCurrent(
                        $employee,
                        $filingDate->year,
                        LeaveCreditReconciliationService::TRIGGER_APPROVAL,
                        auth()->id() ? (int) auth()->id() : 0,
                        'Final leave approval revalidation.',
                    );
                }
            });
        } catch (ValidationException|HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => false,
                'message' => 'Unable to approve the leave request. Please refresh and try again.',
            ], 500);
        }

        $this->logActivity(
            actionKey: 'approve',
            activity: sprintf(
                'Approved leave application: id=%d, employee=%s, leave_type=%s, filing_date=%s, inclusive_date=%s, approved_with_pay=%s, approved_without_pay=%s, approved_others=%s, approved_others_text=%s, hr_remark=%s.',
                $leave->id,
                $this->employeeAuditLabel($leave),
                $leave->modname ?? 'Unknown',
                $this->formatDateValue($leave->filingdate),
                $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate),
                $this->formatNumber($approvedWithPay),
                $this->formatNumber($approvedWithoutPay),
                $this->formatNumber($approvedOthers),
                $validated['approved_others_text'] ?? '',
                $validated['hr_remark'] ?? ''
            ),
            employeeId: (int) ($leave->emid ?? 0) ?: null
        );

        return response()->json([
            'status'  => true,
            'message' => 'Leave approved successfully.',
        ]);
    }

    /** @return array<string, mixed> */
    private function finalFundingFromRequest(LeaveFile $leave, array $validated, array $summary): array
    {
        $requested = collect($summary['requested_active'] ?? $summary['requested'] ?? []);
        $requestedValues = ['vl' => 0.0, 'sl' => 0.0, 'sil' => 0.0, 'unpaid' => 0.0, 'other' => 0.0];
        foreach ($requested as $row) {
            $key = $row->funding_kind === 'leave_credit' ? (string) $row->bucket : (string) $row->funding_kind;
            if (array_key_exists($key, $requestedValues)) {
                $requestedValues[$key] += (float) $row->days;
            }
        }

        $filingDate = Carbon::parse($leave->filingdate);
        $balance = $this->leaveCreditBalanceService->calculate(
            $leave->employee,
            $filingDate->year,
            $filingDate,
            (int) $leave->id,
            true,
            true
        );

        return $this->leaveFundingProposalService->validateRequestedFunding(
            $this->leaveTypeName($leave),
            (float) $leave->noworkday,
            [],
            $balance,
        ) + ['requested_values' => $requestedValues];
    }

    private function assertFinalFundingReason(array $summary, array $finalFunding, ?string $reason): void
    {
        $requested = $finalFunding['requested_values'] ?? [];
        $changed = false;
        foreach (['vl', 'sl', 'sil', 'unpaid', 'other'] as $key) {
            if (abs((float) ($requested[$key] ?? 0) - (float) ($finalFunding[$key] ?? 0)) > 0.0005) {
                $changed = true;
                break;
            }
        }

        if ($changed && mb_strlen(trim((string) $reason)) < 5) {
            throw ValidationException::withMessages([
                'funding_reason' => 'A meaningful reason of at least five characters is required when final funding differs from the employee request.',
            ]);
        }
    }

    private function assertFinalFundingAvailable(LeaveFile $leave, array $funding, array $balance): void
    {
        if (abs((float) ($funding['total'] ?? 0) - (float) $leave->noworkday) > 0.0005) {
            throw ValidationException::withMessages(['id' => 'Final funding must equal the authoritative Number of Working Days.']);
        }
    }

    private function leaveTypeName(LeaveFile $leave): string
    {
        return match ((int) $leave->modleave) {
            1 => 'Vacation Leave',
            2 => 'Sick Leave',
            3 => 'Maternity/Paternity',
            4 => 'Forced Leave',
            6 => 'Service Incentive Leave',
            default => 'Others',
        };
    }

    private function refreshLeaveDtrPrint(LeaveFile $leave): void
    {
        if (! Schema::hasTable('dtrrec')
            || ! Schema::hasTable('dtrrecprint')
            || ! Schema::hasTable('evaltime')) {
            return;
        }

        $dtrId = (string) ($leave->emdtrid ?: $leave->employee?->dtrid ?: '');
        if ($dtrId === '' || !$leave->dincfdate || !$leave->dinctdate) {
            return;
        }

        app(DtrEvaluationService::class)->evaluateEmployee(
            $dtrId,
            Carbon::parse($leave->dincfdate)->toDateString(),
            Carbon::parse($leave->dinctdate)->toDateString(),
        );
    }

    public function disapprove(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('disapprove transaction leave'), 403);

        $validated = $request->validate([
            'id'        => ['required', 'integer', 'exists:leavefile,id'],
            'hr_remark' => ['required', 'string', 'max:1000'],
        ]);

        $leave = LeaveFile::with(['employee'])->findOrFail($validated['id']);

        abort_if((int) ($leave->apprec ?? 0) !== 1, 422, 'Only recommended leave applications can be finally disapproved.');
        $this->assertLeaveReversalIsDraft($leave);

        $removedEffect = null;
        DB::transaction(function () use ($leave, $validated, &$removedEffect) {
            $lockedLeave = LeaveFile::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            $removedEffect = $this->leaveDtrEffectService->remove($lockedLeave);
            $leave->update([
                'appday'     => 0,
                'appwpay'    => 0,
                'appother'   => 0,
                'appdayname' => '',
                'apprecname' => $validated['hr_remark'],
                'hrrev'      => 2,
            ]);

            Leavehrapp::updateOrCreate(
                ['leavefile' => $leave->id],
                [
                    'rem'   => 2,
                    'slapp' => 0,
                    'vlapp' => 0,
                ]
            );

            if (Schema::hasColumn('leavehrapp', 'silapp')) {
                Leavehrapp::query()->where('leavefile', $leave->id)->update(['silapp' => 0]);
            }

            Leaveconsume::where('leavefile', $leave->id)->delete();

            if (Schema::hasTable('leave_request_funding_allocations')) {
                DB::table('leave_request_funding_allocations')
                    ->where('leavefile_id', $leave->id)
                    ->whereIn('status', ['active', 'superseded'])
                    ->update(['status' => 'voided', 'reversed_at' => now(), 'updated_at' => now()]);
            }
            if (LeaveCreditReconciliationService::hasSchema()) {
                app(LeaveCreditReconciliationService::class)->reconcileCurrent(
                    (int) $lockedLeave->emid,
                    Carbon::parse($lockedLeave->filingdate)->year,
                    LeaveCreditReconciliationService::TRIGGER_CANCELLATION,
                    auth()->id() ? (int) auth()->id() : 0,
                    'Leave approval reversal/disapproval.',
                );
            }
        });

        if (is_array($removedEffect) && ($removedEffect['dtrid'] ?? '') !== '') {
            $this->refreshLeaveDtrPrint($leave);
        }

        $this->logActivity(
            actionKey: 'disapprove',
            activity: sprintf(
                'Disapproved leave application: id=%d, employee=%s, leave_type=%s, filing_date=%s, inclusive_date=%s, hr_remark=%s.',
                $leave->id,
                $this->employeeAuditLabel($leave),
                $leave->modname ?? 'Unknown',
                $this->formatDateValue($leave->filingdate),
                $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate),
                $validated['hr_remark']
            ),
            employeeId: (int) ($leave->emid ?? 0) ?: null
        );

        return response()->json([
            'status'  => true,
            'message' => 'Leave disapproved successfully.',
        ]);
    }

    /** @param array<string, mixed> $balance */
    private function assertFinalLeaveCreditAvailability(LeaveFile $leave, array $balance): void
    {
        $leaveType = match ((int) $leave->modleave) {
            1 => 'Vacation Leave',
            2 => 'Sick Leave',
            6 => 'Service Incentive Leave',
            4 => 'Forced Leave',
            default => 'Others',
        };

        if (
            ($leave->leave_credit_bucket !== null
                || $this->leaveCreditBalanceService->bucketForLeaveType($leaveType) !== null)
                && Carbon::parse($leave->dincfdate)->year !== Carbon::parse($leave->dinctdate)->year
        ) {
            throw ValidationException::withMessages([
                'id' => 'Credit-consuming leave spanning two calendar years must be filed as separate requests for each year.',
            ]);
        }

        // A credit-consuming leave remains fileable when the pooled balance
        // is zero; the entire request is explicitly unpaid rather than being
        // rejected as an invalid filing.
        if ((float) ($leave->vlnoday ?? 0) === 0.0
            && (float) ($leave->slnoday ?? 0) === 0.0
            && (float) ($leave->silnoday ?? 0) === 0.0
            && (float) ($leave->noworkday ?? 0) > 0.0) {
            return;
        }

        try {
            $allocation = $leave->leave_credit_bucket === null
                ? $this->leaveCreditBalanceService->validateFilingAllocation(
                    $leaveType,
                    $leave->noworkday,
                    $leave->vlnoday ?? 0,
                    $leave->slnoday ?? 0,
                    $balance,
                    $leave->leavenoday ?? null
                )
                : $this->leaveCreditBalanceService->validateFilingAllocationWithSil(
                    $leaveType,
                    $leave->noworkday,
                    $leave->vlnoday ?? 0,
                    $leave->slnoday ?? 0,
                    $leave->silnoday ?? 0,
                    $balance,
                    $leave->leavenoday ?? null
                );

            if ($leave->leave_credit_bucket !== null
                && (($allocation['bucket'] ?? null) !== $leave->leave_credit_bucket)) {
                throw new \DomainException('The stored leave-credit bucket does not match the server-resolved leave type.');
            }
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages([
                'id' => 'Final approval cannot proceed: ' . $exception->getMessage(),
            ]);
        }
    }

    private function assertLeaveReversalIsDraft(LeaveFile $leave): void
    {
        if (! Schema::hasTable('payrelease') || ! Schema::hasColumn('payrelease', 'payrel')) {
            return;
        }

        $query = DB::table('payrelease')
            ->where('emid', (int) ($leave->emid ?? 0))
            ->where('payrel', 1);

        if (Schema::hasColumn('payrelease', 'payroll_coverage_from')
            && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->where(function ($scope) use ($leave): void {
                $scope->where(function ($range) use ($leave): void {
                    $range->where('payroll_coverage_from', '<=', $leave->dinctdate)
                        ->where('payroll_coverage_to', '>=', $leave->dincfdate);
                })->orWhere(function ($legacy): void {
                    $legacy->whereNull('payroll_coverage_from')->whereNull('payroll_coverage_to');
                });
            });
        }

        abort_if(
            $query->exists(),
            422,
            'This Leave cannot be reversed because payroll for the affected employee/date is already released. Use the existing payroll reversal workflow first.'
        );
    }

    private function getRows(Request $request, ?string $type = null): array
    {
        $validated = $request->validate([
            'from'       => ['nullable', 'date'],
            'to'         => ['nullable', 'date', 'after_or_equal:from'],
            'status'     => ['nullable', 'in:pending,approved,disapproved'],
            'branch'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $query = LeaveFile::with(['employee'])
            ->when($type === null, function ($query) use ($validated): void {
                $this->applyUnifiedStatusFilter($query, $validated['status'] ?? null);
            })
            ->when($type !== null, function ($query) use ($type): void {
                // Keep the legacy tab endpoints compatible for existing callers.
                $query->where('apprec', 1);
                if ($type === 'pending') {
                    $query->where(function ($q) {
                        $q->whereNull('hrrev')->orWhere('hrrev', 0);
                    });
                } elseif ($type === 'approved') {
                    $query->where('hrrev', 1);
                } elseif ($type === 'disapproved') {
                    $query->where('hrrev', 2);
                }
            });

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        if (! empty($validated['branch']) || ! empty($validated['department'])) {
            $query->whereHas('employee', function ($employeeQuery) use ($validated): void {
                if (! empty($validated['branch'])) {
                    $employeeQuery->where('branch', (int) $validated['branch']);
                }
                if (! empty($validated['department'])) {
                    $employeeQuery->where('dept', (int) $validated['department']);
                }
            });
        }

        return $query->orderByDesc('id')
            ->get()
            ->map(function (LeaveFile $row) {
                return [
                    'id'             => $row->id,
                    'filing_date'    => $row->filingdate ? Carbon::parse($row->filingdate)->format('Y-m-d') : '',
                    'inclusive_date' => $this->formatInclusiveDate($row->dincfdate, $row->dinctdate),
                    'name'           => $row->employee?->full_name ?? '',
                    'nwd'            => (float) ($row->noworkday ?? 0),
                    'leave_day'      => (float) ($row->leavenoday ?? 0),
                    ...$this->durationPayload($row),
                    'status'         => $this->resolveFinalStatus($row),
                    'dtr_effect_status' => $this->leaveScheduleReviewService->effectStatus($row),
                ];
            })
            ->values()
            ->all();
    }

    private function applyUnifiedStatusFilter($query, ?string $status): void
    {
        if ($status === null || $status === '') {
            return;
        }

        if ($status === 'pending') {
            $query->where(function ($statusQuery): void {
                $statusQuery
                    ->where(function ($apprecQuery): void {
                        $apprecQuery->whereNull('apprec')->orWhere('apprec', 0);
                    })
                    ->orWhere(function ($finalQuery): void {
                        $finalQuery->where('apprec', 1)->where(function ($hrQuery): void {
                            $hrQuery->whereNull('hrrev')->orWhere('hrrev', 0);
                        });
                    });
            });

            return;
        }

        if ($status === 'approved') {
            $query->where('apprec', 1)->where('hrrev', 1);

            return;
        }

        $query->where(function ($statusQuery): void {
            $statusQuery->where('apprec', 2)->orWhere('hrrev', 2);
        });
    }

    private function resolveFinalStatus(LeaveFile $leave): string
    {
        if ((int) ($leave->apprec ?? 0) === 2 || (int) ($leave->hrrev ?? 0) === 2) {
            return 'DISAPPROVED';
        }

        if ((int) ($leave->apprec ?? 0) === 1 && (int) ($leave->hrrev ?? 0) === 1) {
            return 'APPROVED';
        }

        return 'PENDING';
    }

    private function resolveSuperiorRemark(LeaveFile $leave): string
    {
        $status = (int) ($leave->supervisorApprovalRecord?->rem ?? 0);

        return match ($status) {
            1 => 'Checked by Department Approver',
            2 => 'Disapproved by Department Approver',
            default => '',
        };
    }

    private function formatInclusiveDate($from, $to): string
    {
        $fromDate = $from ? Carbon::parse($from)->format('Y-m-d') : '';
        $toDate = $to ? Carbon::parse($to)->format('Y-m-d') : '';

        return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
    }

    private function decodeCommutation($value): ?string
    {
        return match ((int) $value) {
            1       => 'Requested',
            2       => 'Not Requested',
            default => null,
        };
    }

    private function durationPayload(LeaveFile $leave): array
    {
        return app(LeaveDurationService::class)->displayForLeave($leave);
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: 'dtr_filling_leave',
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // keep silent to preserve existing controller behavior
        }
    }

    private function employeeAuditLabel(LeaveFile $leave): string
    {
        return sprintf(
            'id=%d, name=%s',
            (int) ($leave->emid ?? 0),
            $leave->employee?->full_name ?? 'Unknown'
        );
    }

    private function formatDateValue($date): string
    {
        return $date ? Carbon::parse($date)->format('Y-m-d') : '';
    }

    private function formatNumber(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
