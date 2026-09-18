<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\Leavesuperapp;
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

    public function __construct(private readonly ActivityLogger $activityLogger)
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
            ->where('headapp', $approver->id)
            ->orderByDesc('id');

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

        abort_if((int) $leave->headapp !== (int) $approver->id, 403, 'You are not allowed to view this leave application.');

        $leave->load([
            'employee.department',
            'employee.branchDetail',
            'employee.position',
            'supervisorApprovalRecord',
        ]);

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
                'apply_sl'              => (float) $leave->slnoday,
                'apply_vl'              => (float) $leave->vlnoday,
                'apply_total'           => (float) $leave->leavenoday,
                'commutation'           => $this->decodeCommutation($leave->commu),
                'spentname'             => $leave->spentname ?? '',
                'status'                => $this->resolveStatus($leave),
                'can_approve'           => $this->isPending($leave),
                'can_disapprove'        => $this->isPending($leave),
                'recommendation_status' => match ((int) ($leave->supervisorApprovalRecord?->rem ?? 0)) {
                    1 => 'Checked by Department Approver',
                    2 => 'Disapproved',
                    default => 'Pending',
                },
            ],
        ]);
    }

    public function approve(Request $request, LeaveFile $leave): JsonResponse
    {
        $validated = $request->validate([
            'recommendation_remark' => ['nullable', 'string', 'max:1000'],
        ]);

        $approver = $this->currentEmployee();

        $response = DB::transaction(function () use ($leave, $approver, $validated) {
            $lockedLeave = LeaveFile::query()
                ->with('employee:id,ecode,fname,mname,lname')
                ->whereKey($leave->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_if((int) $lockedLeave->headapp !== (int) $approver->id, 403, 'You are not allowed to approve this leave.');
            abort_if(!$this->isPending($lockedLeave), 422, 'Only pending leave applications can be approved.');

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

            abort_if((int) $lockedLeave->headapp !== (int) $approver->id, 403, 'You are not allowed to disapprove this leave.');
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
