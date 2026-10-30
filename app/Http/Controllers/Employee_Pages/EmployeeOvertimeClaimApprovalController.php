<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeOvertimeClaimApprovalController extends Controller
{
    private const MODULE_KEY = 'overtime_claim_approval';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    )
    {
        $this->middleware('permission:employee approval overtime claim')->only([
            'index',
            'list',
            'show',
            'approve',
            'disapprove',
        ]);
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('employee approval overtime claim'), 403);

        $this->writeActivityLog(
            activity: 'Viewed overtime claim approval page for reviewing employee overtime claim requests.'
        );

        return view('pages.employee_page.approval.overtime_claim.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime claim'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,approved,deleted,all'],
        ]);

        $status = $validated['status'] ?? 'pending';

        $query = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,ecode,designation,empos,dept,branch',
                'employee.position:id,title',
                'employeeByDtr:id,fname,mname,lname,dtrid,ecode,designation,empos,dept,branch',
                'employeeByDtr.position:id,title',
                'employeeByDtr.department:id,name',
                'employeeByDtr.branchDetail:id,name',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('appnoted', '1')
            ->where('apphead', '1')
            ->where('appreq', '1')
            ->where('reqclaim', '2')
            ->where('appreqclaim', '2')
            ->when(! empty($validated['from']), function ($query) use ($validated) {
                $query->where('reqfiling', '>=', $validated['from']);
            })
            ->when(! empty($validated['to']), function ($query) use ($validated) {
                $query->where('reqfiling', '<=', $validated['to']);
            })
            ->orderByDesc('reqfiling')
            ->orderByDesc('id');
        $this->forApprover($query, $approver);

        if ($status === 'pending') {
            $query->where(function ($q) {
                $q->whereNull('delclaim')->orWhere('delclaim', '0');
            })
                ->where(function ($q) {
                    $q->whereNull('hrrecclaim')->orWhere('hrrecclaim', '0');
                });
        } elseif ($status === 'approved') {
            $query->where(function ($q) {
                $q->whereNull('delclaim')->orWhere('delclaim', '0');
            })
                ->where('hrrecclaim', '1');
        } elseif ($status === 'deleted') {
            $query->where('delclaim', '1');
        }

        $rows = $query->get()->map(function (Ovtimereq $row) {
            return [
                'id'             => (int) $row->id,
                'employee_name'  => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                'filling_date'   => $row->reqfiling ?: $row->datefiling,
                'inclusive_from' => $row->dincfdate,
                'inclusive_to'   => $row->dinctdate,
                'accomplishment' => $row->accomplish,
                'status'         => $this->resolveStatus($row),
                'can_approve'    => $this->canApprove($row),
                'can_disapprove' => $this->canApprove($row),
                'action_label'   => $this->canApprove($row) ? 'Approve' : 'View',
            ];
        })->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime claim'), 403);

        $approver = $this->currentEmployee();

        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,ecode,designation,empos,dept,branch',
                'employee.position:id,title',
                'employeeByDtr:id,fname,mname,lname,dtrid,ecode,designation,empos,dept,branch',
                'employeeByDtr.position:id,title',
                'employeeByDtr.department:id,name',
                'employeeByDtr.branchDetail:id,name',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('id', $id);
        $this->forApprover($row, $approver);
        $row = $row->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        $requestEmployee = $row->employee ?? $row->employeeByDtr;

        return response()->json([
            'status' => true,
            'data'   => [
                'id'                 => (int) $row->id,
                'employee_name'      => $requestEmployee?->full_name ?? '',
                'employee_code'      => $requestEmployee?->ecode ?? '',
                'designation'        => $requestEmployee?->displayPositionTitle() ?? '—',
                'department'         => $requestEmployee?->department?->name ?? '',
                'branch'             => $requestEmployee?->branchDetail?->name ?? '',
                'filling_date'       => $row->reqfiling ?: $row->datefiling,
                'inclusive_from'     => $row->dincfdate,
                'inclusive_to'       => $row->dinctdate,
                'inclusive_hours'    => $row->inchr ?? '0.000',
                'ot_start_at'        => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                'ot_end_at'          => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
                'approved_payable_start_at' => optional($row->approved_payable_start_at)?->format('Y-m-d\TH:i'),
                'approved_payable_end_at' => optional($row->approved_payable_end_at)?->format('Y-m-d\TH:i'),
                'manual_adjustment_reason' => $row->manual_adjustment_reason,
                'accomplishment'     => $row->accomplish ?? '',
                'filed_by'           => $row->requestedBy?->full_name ?? '',
                'immediate_superior' => $row->notedBy?->full_name ?? '',
                'hrad'               => $row->hrHeadEmployee?->full_name ?? '',
                'approved_by'        => $row->approvedBy?->full_name ?? '',
                'is_department_approver_workflow' => $row->department_approver_source !== null,
                'status'             => $this->resolveStatus($row),
                'can_approve'        => $this->canApprove($row),
                'can_disapprove'     => $this->canApprove($row),
                'disapprove_reason'  => $row->reqrem ?? '',
            ],
        ]);
    }

    public function approve(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime claim'), 403);

        $approver = $this->currentEmployee();

        $row = Ovtimereq::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,dtrid',
                'employeeByDtr:id,ecode,fname,mname,lname,dtrid',
            ])
            ->where('id', $id);
        $this->forApprover($row, $approver);
        $row = $row->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (! $this->canApprove($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime claim is not pending for approval.',
            ], 422);
        }

        $row->hrrecclaim = '1';
        $row->save();

        $this->writeActivityLog(
            actionKey: 'approve',
            activity: $this->buildClaimActivity(
                row: $row,
                approver: $approver,
                actionLabel: 'Approved'
            ),
            employeeId: $this->resolveEmployeeId($row)
        );

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim approved successfully.',
        ]);
    }

    public function disapprove(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime claim'), 403);

        $approver = $this->currentEmployee();

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,dtrid',
                'employeeByDtr:id,ecode,fname,mname,lname,dtrid',
            ])
            ->where('id', $id);
        $this->forApprover($row, $approver);
        $row = $row->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (! $this->canApprove($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime claim is not pending for your action.',
            ], 422);
        }

        $row->delclaim = '1';
        $row->reqrem = $validated['reason'] ?? null;
        $row->save();

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: $this->buildClaimActivity(
                row: $row,
                approver: $approver,
                actionLabel: 'Disapproved',
                reason: $validated['reason'] ?? null
            ),
            employeeId: $this->resolveEmployeeId($row)
        );

        return response()->json([
            'status'  => true,
            'message' => 'Overtime claim disapproved successfully.',
        ]);
    }

    private function canApprove(Ovtimereq $row): bool
    {
        if ((string) ($row->delclaim ?? '0') === '1') {
            return false;
        }

        if ((string) ($row->hrrecclaim ?? '0') === '1') {
            return false;
        }

        return (string) ($row->appnoted ?? '0') === '1'
            && (string) ($row->apphead ?? '0') === '1'
            && (string) ($row->appreq ?? '0') === '1'
            && (string) ($row->reqclaim ?? '0') === '2'
            && (string) ($row->appreqclaim ?? '0') === '2';
    }

    private function resolveStatus(Ovtimereq $row): string
    {
        if ((string) ($row->delclaim ?? '0') === '1') {
            return 'Deleted';
        }

        if ((string) ($row->hrrecclaim ?? '0') === '1') {
            return 'Approved';
        }

        if ((string) ($row->reqclaim ?? '0') === '2' || (string) ($row->appreqclaim ?? '0') === '2') {
            return 'For Approval';
        }

        return 'For Claim';
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();

        $employee = EmployeeModel::query()
            ->with(['supervisor:id,fname,mname,lname'])
            ->where('id', $user->employee_id)
            ->first();

        abort_if(! $employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function employeeFullName(EmployeeModel $employee): string
    {
        return trim(
            ($employee->fname ?? '') . ' ' .
            ($employee->mname ?? '') . ' ' .
            ($employee->lname ?? '')
        );
    }

    private function buildClaimActivity(
        Ovtimereq $row,
        EmployeeModel $approver,
        string $actionLabel,
        ?string $reason = null
    ): string {
        $employee = $row->employee ?? $row->employeeByDtr;

        $activity = $actionLabel . ' overtime claim: claim_id=' . $row->id
            . ', employee=' . $this->formatEmployeeReference($employee, $row->emid, $row->emdtrid)
            . ', filing_date=' . $this->logValue($row->reqfiling ?: $row->datefiling)
            . ', inclusive_date=' . $this->formatInclusiveDateForLog($row->dincfdate, $row->dinctdate)
            . ', inclusive_hours=' . $this->logValue($row->inchr)
            . ', acting_role=' . $this->resolveApproverRole($row, $approver)
            . ', accomplishment=' . $this->logValue($row->accomplish);

        $cleanReason = $this->logValue($reason, '');

        if ($cleanReason !== '') {
            $activity .= ', reason=' . $cleanReason;
        }

        return $activity . '.';
    }

    private function formatEmployeeReference(?EmployeeModel $employee, $employeeId, $employeeDtrId): string
    {
        if (! $employee) {
            return 'id=' . ($employeeId ?? 'Unknown')
                . ', code=' . ($employeeDtrId ?? 'Unknown')
                . ', name=Unknown';
        }

        return 'id=' . $employee->id
            . ', code=' . $this->logValue($employee->ecode ?: $employee->dtrid)
            . ', name=' . $this->logValue($employee->full_name ?? $this->employeeFullName($employee));
    }

    private function formatInclusiveDateForLog($from, $to): string
    {
        $fromDate = $from ? (string) $from : '';
        $toDate = $to ? (string) $to : '';

        if ($fromDate !== '' && $toDate !== '') {
            return $fromDate === $toDate ? $fromDate : $fromDate . ' - ' . $toDate;
        }

        if ($fromDate !== '') {
            return $fromDate;
        }

        if ($toDate !== '') {
            return $toDate;
        }

        return 'N/A';
    }

    private function resolveApproverRole(Ovtimereq $row, EmployeeModel $approver): string
    {
        if ($row->department_approver_source !== null
            && ((int) ($row->notedby ?? 0) === (int) $approver->id
                || $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                    $approver,
                    (int) ($row->emid ?? 0),
                    'overtime_request'
                ))) {
            return 'Department Approver';
        }

        if ((int) ($row->appro ?? 0) === (int) $approver->id) {
            return 'Selected Approver';
        }

        return 'Unknown';
    }

    private function forApprover($query, EmployeeModel $approver)
    {
        return $query->where(function ($owner) use ($approver) {
            $owner->where(function ($newWorkflow) use ($approver) {
                $newWorkflow->whereNotNull('department_approver_source');
                $this->departmentApproverResolver->constrainForApprover(
                    $newWorkflow,
                    $approver,
                    'notedby',
                    'overtime_request'
                );
            })->orWhere(function ($legacyWorkflow) use ($approver) {
                $legacyWorkflow->whereNull('department_approver_source')
                    ->where('appro', (string) $approver->id);
            });
        });
    }

    private function resolveEmployeeId(Ovtimereq $row): ?int
    {
        $employeeId = (int) ($row->emid ?? 0);

        return $employeeId > 0 ? $employeeId : null;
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
        }
    }
}
