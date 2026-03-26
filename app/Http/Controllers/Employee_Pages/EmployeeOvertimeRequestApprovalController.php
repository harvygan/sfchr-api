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

class EmployeeOvertimeRequestApprovalController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:employee approval overtime request')->only([
            'index',
            'list',
            'show',
            'approve',
            'disapprove',
        ]);
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

        return view('pages.employee_page.approval.overtime_request.index');
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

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
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
            ])
            ->when(!empty($validated['from']), function ($query) use ($validated) {
                $query->whereDate('datefiling', '>=', $validated['from']);
            })
            ->when(!empty($validated['to']), function ($query) use ($validated) {
                $query->whereDate('datefiling', '<=', $validated['to']);
            })
            ->orderByDesc('id');

        if ($status === 'pending') {
            $query->where(function ($query) use ($approver) {
                $query
                    ->where(function ($sub) use ($approver) {
                        $sub->where('notedby', (string) $approver->id)
                            ->where(function ($q) {
                                $q->whereNull('delclaim')->orWhere('delclaim', '0');
                            })
                            ->where(function ($q) {
                                $q->whereNull('appnoted')->orWhere('appnoted', '0');
                            });
                    })
                    ->orWhere(function ($sub) use ($approver) {
                        $sub->where('hrhead', (string) $approver->id)
                            ->where(function ($q) {
                                $q->whereNull('delclaim')->orWhere('delclaim', '0');
                            })
                            ->where('appnoted', '1')
                            ->where(function ($q) {
                                $q->whereNull('apphead')->orWhere('apphead', '0');
                            });
                    })
                    ->orWhere(function ($sub) use ($approver) {
                        $sub->where('appro', (string) $approver->id)
                            ->where(function ($q) {
                                $q->whereNull('delclaim')->orWhere('delclaim', '0');
                            })
                            ->where('appnoted', '1')
                            ->where('apphead', '1')
                            ->where(function ($q) {
                                $q->whereNull('appreq')->orWhere('appreq', '0');
                            });
                    });
            });
        } elseif ($status === 'approved') {
            $query->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
            ->where(function ($q) {
                $q->whereNull('delclaim')->orWhere('delclaim', '0');
            })
            ->where('appreq', '1');
        } elseif ($status === 'deleted') {
            $query->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
            ->where('delclaim', '1');
        } else {
            $query->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            });
        }

        $rows = $query->get()->map(function (Ovtimereq $row) use ($approver) {
            return [
                'id'             => (int) $row->id,
                'employee_name'  => $row->employee?->full_name ?? '',
                'filling_date'   => $row->datefiling,
                'inclusive_from' => $row->dincfdate,
                'inclusive_to'   => $row->dinctdate,
                'purpose'        => $row->purpose,
                'status'         => $this->resolveStatus($row),
                'action_label'   => $this->actionLabel($row, $approver),
                'can_approve'    => $this->canApprove($row, $approver),
                'can_disapprove' => $this->canApprove($row, $approver),
            ];
        })->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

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

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'id'                    => (int) $row->id,
                'employee_name'         => $row->employee?->full_name ?? '',
                'employee_code'         => $row->employee?->ecode ?? '',
                'designation'           => $row->employee?->designation ?? '',
                'department'            => $row->employee?->department?->name ?? '',
                'branch'                => $row->employee?->branchDetail?->branchname ?? '',
                'filling_date'          => $row->datefiling,
                'purpose'               => $row->purpose,
                'inclusive_from'        => $row->dincfdate,
                'inclusive_to'          => $row->dinctdate,
                'am_in'                 => $this->normalizeTime($row->amin),
                'am_out'                => $this->normalizeTime($row->amout),
                'pm_in'                 => $this->normalizeTime($row->pmin),
                'pm_out'                => $this->normalizeTime($row->pmout),
                'target_accomplishment' => $row->targetacc,
                'filed_by'              => $row->requestedBy?->full_name ?? '',
                'immediate_superior'    => $row->notedBy?->full_name ?? '',
                'hrad'                  => $row->hrHeadEmployee?->full_name ?? '',
                'approved_by'           => $row->approvedBy?->full_name ?? '',
                'status'                => $this->resolveStatus($row),
                'action_label'          => $this->actionLabel($row, $approver),
                'can_approve'           => $this->canApprove($row, $approver),
                'can_disapprove'        => $this->canApprove($row, $approver),
                'disapprove_reason'     => $row->reqrem ?? '',
            ],
        ]);
    }

    public function approve(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

        $approver = $this->currentEmployee();

        $row = Ovtimereq::query()
            ->where('id', $id)
            ->where(function ($query) use ($approver) {
                $query->where('notedby', (string) $approver->id)
                    ->orWhere('hrhead', (string) $approver->id)
                    ->orWhere('appro', (string) $approver->id);
            })
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (!$this->canApprove($row, $approver)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime request is not pending for your approval.',
            ], 422);
        }

        if ((string) $row->notedby === (string) $approver->id && $this->enumZero($row->appnoted)) {
            $row->appnoted = '1';
        } elseif (
            (string) $row->hrhead === (string) $approver->id
            && $this->enumOne($row->appnoted)
            && $this->enumZero($row->apphead)
        ) {
            $row->apphead = '1';
        } elseif (
            (string) $row->appro === (string) $approver->id
            && $this->enumOne($row->appnoted)
            && $this->enumOne($row->apphead)
            && $this->enumZero($row->appreq)
        ) {
            $row->appreq = '1';
        } else {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime request is not pending for your approval.',
            ], 422);
        }

        $row->save();

        $this->writeLog('Approved employee overtime request.');

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request approved successfully.',
        ]);
    }

    public function disapprove(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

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

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found.',
            ], 404);
        }

        if (!$this->canApprove($row, $approver)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime request is not pending for your action.',
            ], 422);
        }

        $row->delclaim = '1';
        $row->reqrem = $validated['reason'] ?? null;
        $row->save();

        $this->writeLog('Disapproved employee overtime request.');

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request disapproved successfully.',
        ]);
    }

    private function canApprove(Ovtimereq $row, EmployeeModel $approver): bool
    {
        if ($this->enumOne($row->delclaim) || $this->enumOne($row->appreq)) {
            return false;
        }

        if ((string) $row->notedby === (string) $approver->id && $this->enumZero($row->appnoted)) {
            return true;
        }

        if (
            (string) $row->hrhead === (string) $approver->id
            && $this->enumOne($row->appnoted)
            && $this->enumZero($row->apphead)
        ) {
            return true;
        }

        if (
            (string) $row->appro === (string) $approver->id
            && $this->enumOne($row->appnoted)
            && $this->enumOne($row->apphead)
            && $this->enumZero($row->appreq)
        ) {
            return true;
        }

        return false;
    }

    private function actionLabel(Ovtimereq $row, EmployeeModel $approver): string
    {
        return $this->canApprove($row, $approver) ? 'Approve' : 'View';
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();

        $employee = EmployeeModel::query()
            ->with(['supervisor:id,fname,mname,lname'])
            ->where('id', $user->employee_id)
            ->first();

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    private function normalizeTime($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        return substr((string) $value, 0, 5);
    }

    private function resolveStatus(Ovtimereq $row): string
    {
        if ($this->enumOne($row->delclaim)) {
            return 'Deleted';
        }

        if ($this->enumOne($row->appreq)) {
            return 'Approved';
        }

        if ($this->enumOne($row->apphead)) {
            return 'For approval of approving authority';
        }

        if ($this->enumOne($row->appnoted)) {
            return 'For approval of HRAD';
        }

        return 'For approval of immediate superior';
    }

    private function enumZero($value): bool
    {
        return $value === null || $value === '' || (string) $value === '0';
    }

    private function enumOne($value): bool
    {
        return (string) $value === '1';
    }

    private function writeLog(string $activity): void
    {
        try {
            LogHistory::query()->create([
                'uid'        => Auth::id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => 'Employee Overtime Request Approval',
            ]);
        } catch (\Throwable $e) {
            // do nothing so it will not affect other modules
        }
    }
}