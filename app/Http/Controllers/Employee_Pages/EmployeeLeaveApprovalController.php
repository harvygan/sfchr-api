<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\Leavesuperapp;
use App\Services\Leave\LeaveFundingProposalService;
use App\Services\Leave\LeaveWorkdayCalculator;
use App\Services\Leave\LeaveScheduleReviewService;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveDurationService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeLeaveApprovalController extends Controller
{
    private const MODULE_KEY = 'leave_approval';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveFundingProposalService $leaveFundingProposalService,
        private readonly LeaveWorkdayCalculator $leaveWorkdayCalculator,
        private readonly LeaveScheduleReviewService $leaveScheduleReviewService,
        private readonly LeaveCreditBalanceService $leaveCreditBalanceService,
        private readonly DepartmentApproverResolver $departmentApproverResolver,
    )
    {
        $this->middleware('permission:employee approval leave')->only([
            'index',
            'list',
            'show',
            'approve',
            'disapprove',
        ]);
    }

    public function index(): View
    {
        $this->writeActivityLog(
            activity: 'Viewed leave approval page for reviewing employee leave applications.'
        );

        return view('pages.employee_page.approval.leave.index');
    }

    public function list(Request $request): JsonResponse
    {
        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,disapproved,all'],
        ]);

        $query = LeaveFile::query()
            ->with([
                'employee.department',
                'employee.branchDetail',
                'supervisorApprovalRecord',
            ])
            ->orderByDesc('id');
        $this->departmentApproverResolver->constrainForApprover($query, $approver, 'headapp', 'leave');

        if (!empty($validated['from'])) {
            $query->whereDate('filingdate', '>=', $validated['from']);
        }

        if (!empty($validated['to'])) {
            $query->whereDate('filingdate', '<=', $validated['to']);
        }

        $status = $validated['status'] ?? 'pending';

        if ($status === 'pending') {
            $query->where(function ($q) {
                $q->whereNull('apprec')->orWhere('apprec', 0)->orWhere('apprec', '0');
            });
        } elseif ($status === 'approved') {
            $query->where('apprec', 1);
        } elseif ($status === 'disapproved') {
            $query->where('apprec', 2);
        }

        $rows = $query->get()->map(function (LeaveFile $leave) {
            $status = $this->resolveStatus($leave);

            return [
                'id'             => $leave->id,
                'employee_name'  => $leave->employee ? $this->employeeFullName($leave->employee) : '',
                'filing_date'    => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'inclusive_date' => $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate),
                'leave_type'     => $leave->modname ?? '',
                'nwd'            => (float) $leave->noworkday,
                'leave_day'      => (float) $leave->leavenoday,
                ...$this->durationPayload($leave),
                'requested_funding' => $this->leaveFundingProposalService->summary((int) $leave->id),
                'status'         => $status,
                'can_approve'    => $this->isPending($leave),
                'can_disapprove' => $this->isPending($leave),
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function show(LeaveFile $leave): JsonResponse
    {
        $approver = $this->currentEmployee();

        abort_unless($this->canReviewAsDepartmentApprover($leave, $approver), 403, 'You are not allowed to view this leave application.');

        $leave->load([
            'employee.department',
            'employee.branchDetail',
            'employee.position',
            'supervisorApprovalRecord',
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
        $currentProjection = $this->isPending($leave)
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
            'success' => true,
            'data'    => [
                'id'                    => $leave->id,
                'employee_name'         => $leave->employee ? $this->employeeFullName($leave->employee) : '',
                'employee_code'         => $leave->employee?->ecode ?? '',
                'designation'           => $leave->employee?->displayPositionTitle() ?? '—',
                'department'            => $leave->employee?->department?->name ?? '',
                'branch'                => $leave->employee?->branchDetail?->name ?? '',
                'filing_date'           => $leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : '',
                'inclusive_from'        => $leave->dincfdate ? Carbon::parse($leave->dincfdate)->format('Y-m-d') : '',
                'inclusive_to'          => $leave->dinctdate ? Carbon::parse($leave->dinctdate)->format('Y-m-d') : '',
                'leave_type'            => $leave->modname ?? '',
                'purpose'               => $leave->purpose ?? '',
                'nwd'                   => (float) $leave->noworkday,
                'number_of_working_days' => (float) $leave->noworkday,
                ...$this->durationPayload($leave),
                'requested_funding'     => $fundingSummary,
                'funding_display'       => $fundingDisplay,
                'current_projection'    => $currentProjection,
                'final_funding'         => $finalFunding,
                'workday_breakdown'     => $scheduleReview['rows'],
                'schedule_review'       => $scheduleReview,
                'dtr_effect'            => $scheduleReview['dtr_effect'],
                'apply_sl'              => (float) $leave->slnoday,
                'apply_vl'              => (float) $leave->vlnoday,
                'apply_sil'             => (float) ($leave->silnoday ?? 0),
                'requested_unpaid'      => (float) collect($this->leaveFundingProposalService->summary((int) $leave->id)['requested_active'] ?? [])->where('funding_kind', 'unpaid')->sum('days'),
                'apply_total'           => (float) $leave->leavenoday,
                'spentname'             => $leave->spentname ?? '',
                'status'                => $this->resolveStatus($leave),
                'can_approve'           => $this->isPending($leave),
                'can_disapprove'        => $this->isPending($leave),
                'recommendation_status' => match ((int) ($leave->supervisorApprovalRecord?->rem ?? 0)) {
                    1 => 'Checked by Department Approver',
                    2 => 'Disapproved',
                    default => 'Pending',
                },
                'recommended_by'        => $leave->headApprover ? $this->employeeFullName($leave->headApprover) : '',
                'superior_remark'       => $leave->apprecname ?? '',
                'available_vl'           => (float) ($balance['display_available_vl'] ?? 0),
                'available_sl'           => (float) ($balance['display_available_sl'] ?? 0),
                'available_sil'          => (float) ($balance['display_available_sil'] ?? 0),
                'available_total'        => round($availableTotal, 3),
                'reserved_vl'            => (float) ($balance['reserved_vl'] ?? 0),
                'reserved_sl'            => (float) ($balance['reserved_sl'] ?? 0),
                'reserved_sil'           => (float) ($balance['reserved_sil'] ?? 0),
                'reserved_total'         => round($reservedTotal, 3),
            ],
        ]);
    }

    public function approve(Request $request, LeaveFile $leave): JsonResponse
    {
        $validated = $request->validate([
            'recommendation_remark' => ['nullable', 'string', 'max:1000'],
            'funding_version' => ['nullable', 'integer', 'min:0'],
        ]);

        $approver = $this->currentEmployee();

        $response = DB::transaction(function () use ($leave, $approver, $validated) {
            $lockedLeave = LeaveFile::query()
                ->with('employee:id,ecode,fname,mname,lname')
                ->whereKey($leave->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($this->canReviewAsDepartmentApprover($lockedLeave, $approver), 403, 'You are not allowed to approve this leave.');
            abort_if(!$this->isPending($lockedLeave), 422, 'Only pending leave applications can be approved.');

            $expectedVersion = array_key_exists('funding_version', $validated) ? (int) $validated['funding_version'] : null;
            if ($expectedVersion !== null && $this->leaveFundingProposalService->hasSchema()) {
                $actualVersion = $this->leaveFundingProposalService->summary((int) $lockedLeave->id)['requested_version'];
                abort_if($expectedVersion !== $actualVersion, 409, 'The leave funding changed while this review was open. Reload before approving.');
            }

            $lockedLeave->update([
                'apprec'     => 1,
                'apprecname' => $validated['recommendation_remark'] ?? '',
            ]);

            Leavesuperapp::updateOrCreate(
                ['leavefile' => $lockedLeave->id],
                ['rem' => 1]
            );

            return [
                'success' => true,
                'message' => 'Leave application checked successfully.',
                'activity' => $this->buildLeaveApprovalActivity(
                    $lockedLeave,
                    'Checked by Department Approver',
                    $validated['recommendation_remark'] ?? null,
                    'recommendation_remark'
                ),
                'employee_id' => (int) $lockedLeave->emid,
            ];
        });

        $this->writeActivityLog(
            actionKey: 'approve',
            activity: $response['activity'],
            employeeId: $response['employee_id']
        );

        unset($response['activity'], $response['employee_id']);

        return response()->json($response);
    }

    public function disapprove(Request $request, LeaveFile $leave): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $approver = $this->currentEmployee();

        $response = DB::transaction(function () use ($leave, $approver, $validated) {
            $lockedLeave = LeaveFile::query()
                ->with('employee:id,ecode,fname,mname,lname')
                ->whereKey($leave->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($this->canReviewAsDepartmentApprover($lockedLeave, $approver), 403, 'You are not allowed to disapprove this leave.');
            abort_if(!$this->isPending($lockedLeave), 422, 'Only pending leave applications can be disapproved.');

            $lockedLeave->update([
                'apprec'     => 2,
                'apprecname' => $validated['reason'],
            ]);

            Leavesuperapp::updateOrCreate(
                ['leavefile' => $lockedLeave->id],
                ['rem' => 2]
            );

            return [
                'success' => true,
                'message' => 'Leave application disapproved successfully.',
                'activity' => $this->buildLeaveApprovalActivity(
                    $lockedLeave,
                    'Disapproved',
                    $validated['reason'],
                    'reason'
                ),
                'employee_id' => (int) $lockedLeave->emid,
            ];
        });

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: $response['activity'],
            employeeId: $response['employee_id']
        );

        unset($response['activity'], $response['employee_id']);

        return response()->json($response);
    }

    private function canReviewAsDepartmentApprover(LeaveFile $leave, EmployeeModel $approver): bool
    {
        if ((int) $leave->headapp === (int) $approver->id) {
            return true;
        }

        return $leave->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $approver,
                (int) $leave->emid,
                'leave'
            );
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::find($user->employee_id);
        }

        if (!$employee && !empty($user->username)) {
            $employee = EmployeeModel::where('accname', $user->username)->first();
        }

        if (!$employee && !empty($user->uname)) {
            $employee = EmployeeModel::where('accname', $user->uname)->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function isPending(LeaveFile $leave): bool
    {
        return (int) ($leave->apprec ?? 0) === 0;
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

    private function resolveStatus(LeaveFile $leave): string
    {
        return match ((int) ($leave->apprec ?? 0)) {
            1 => 'Checked',
            2 => 'Disapproved',
            default => 'Pending',
        };
    }

    private function formatInclusiveDate($from, $to): string
    {
        $fromDate = $from ? Carbon::parse($from)->format('Y-m-d') : '';
        $toDate = $to ? Carbon::parse($to)->format('Y-m-d') : '';

        return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim($employee->fname . ' ' . $employee->mname . ' ' . $employee->lname);
    }

    private function decodeCommutation($value): ?string
    {
        return match ((int) $value) {
            1 => 'Requested',
            2 => 'Not Requested',
            default => null,
        };
    }

    private function durationPayload(LeaveFile $leave): array
    {
        return app(LeaveDurationService::class)->displayForLeave($leave);
    }

    private function buildLeaveApprovalActivity(
        LeaveFile $leave,
        string $actionLabel,
        ?string $remark = null,
        string $remarkLabel = 'remark'
    ): string {
        $employee = $leave->employee;
        $inclusiveDate = $this->formatInclusiveDate($leave->dincfdate, $leave->dinctdate);

        $activity = $actionLabel . ' leave application: leave_id=' . $leave->id
            . ', employee=' . $this->formatEmployeeReference($employee, (int) $leave->emid)
            . ', leave_type=' . $this->logValue($leave->modname)
            . ', filing_date=' . ($leave->filingdate ? Carbon::parse($leave->filingdate)->format('Y-m-d') : 'N/A')
            . ', inclusive_date=' . ($inclusiveDate !== '' ? $inclusiveDate : 'N/A')
            . ', total_days=' . number_format((float) $leave->leavenoday, 2, '.', '');

        $cleanRemark = $this->logValue($remark, '');

        if ($cleanRemark !== '') {
            $activity .= ', ' . $remarkLabel . '=' . $cleanRemark;
        }

        return $activity . '.';
    }

    private function formatEmployeeReference(?EmployeeModel $employee, int $employeeId): string
    {
        if (!$employee) {
            return 'id=' . $employeeId . ', code=Unknown, name=Unknown';
        }

        return 'id=' . $employee->id
            . ', code=' . $this->logValue($employee->ecode)
            . ', name=' . $this->logValue($this->employeeFullName($employee));
    }

    private function logValue($value, string $fallback = 'N/A'): string
    {
        $text = preg_replace('/\s+/', ' ', trim((string) ($value ?? '')));

        return $text !== null && $text !== '' ? $text : $fallback;
    }

    private function writeActivityLog(
        string $activity,
        string $actionKey = 'view',
        ?int $employeeId = null
    ): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep approval flow non-blocking if logging fails.
        }
    }
}
