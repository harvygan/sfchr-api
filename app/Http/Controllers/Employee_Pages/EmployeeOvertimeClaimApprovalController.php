<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeOvertimeClaimApprovalController extends Controller
{

    public function __construct()
    {
        $this->middleware('permission:employee approval overtime claim')->only([
            'index',
            'list',
            'show',
            'approve',
            'disapprove',
        ]);
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('employee approval overtime claim'), 403);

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
                'employee:id,fname,mname,lname,dtrid,ecode,designation,dept,branch',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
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
                'employee:id,fname,mname,lname,dtrid,ecode,designation,dept,branch',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->where('id', $id)
            ->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
            ->first();

        if (! $row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'                 => (int) $row->id,
                'employee_name'      => $row->employeeByDtr?->full_name ?: $row->employee?->full_name ?: '',
                'employee_code'      => $row->employee?->ecode ?? '',
                'designation'        => $row->employee?->designation ?? '',
                'department'         => $row->employee?->department?->name ?? '',
                'branch'             => $row->employee?->branchDetail?->name ?? '',
                'filling_date'       => $row->reqfiling ?: $row->datefiling,
                'inclusive_from'     => $row->dincfdate,
                'inclusive_to'       => $row->dinctdate,
                'inclusive_hours'    => $row->inchr ?? '0.000',
                'accomplishment'     => $row->accomplish ?? '',
                'filed_by'           => $row->requestedBy?->full_name ?? '',
                'immediate_superior' => $row->notedBy?->full_name ?? '',
                'hrad'               => $row->hrHeadEmployee?->full_name ?? '',
                'approved_by'        => $row->approvedBy?->full_name ?? '',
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
            ->where('id', $id)
            ->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
            ->first();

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

        $this->writeLog('Approved employee overtime claim.');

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
            ->where('id', $id)
            ->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
            ->first();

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

        $this->writeLog('Disapproved employee overtime claim.');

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

    private function writeLog(string $activity): void
    {
        try {
            LogHistory::query()->create([
                'uid'        => Auth::id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => 'Employee Overtime Claim Approval',
            ]);
        } catch (\Throwable $e) {
        }
    }
}