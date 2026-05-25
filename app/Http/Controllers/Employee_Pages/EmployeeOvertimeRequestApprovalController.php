<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeOvertimeRequestApprovalController extends Controller
{
    private const MODULE_KEY = 'overtime_request_approval';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:employee approval overtime request')->only([
            'index',
            'list',
            'show',
            'approve',
            'disapprove',
        ]);
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

        $approver = $this->currentEmployee();

        $this->writeActivityLog(
            activity: 'Viewed employee overtime request approval page: approver=' . $this->formatEmployeeReference($approver) . '.',
            employeeId: (int) $approver->id
        );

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
                'ot_start_at'            => optional($row->ot_start_at)?->format('Y-m-d\TH:i'),
                'ot_end_at'              => optional($row->ot_end_at)?->format('Y-m-d\TH:i'),
                'approved_payable_start_at' => optional($row->approved_payable_start_at ?? $row->ot_start_at)?->format('Y-m-d\TH:i'),
                'approved_payable_end_at' => optional($row->approved_payable_end_at ?? $row->ot_end_at)?->format('Y-m-d\TH:i'),
                'manual_adjustment_reason' => $row->manual_adjustment_reason,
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

    public function approve(Request $request, int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee approval overtime request'), 403);

        $approver = $this->currentEmployee();
        $validated = $request->validate([
            'approved_payable_start_at' => ['nullable', 'date'],
            'approved_payable_end_at' => ['nullable', 'date', 'after:approved_payable_start_at'],
            'manual_adjustment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,ecode',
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

        if (!$this->canApprove($row, $approver)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime request is not pending for your approval.',
            ], 422);
        }

        $previousStatus = $this->resolveStatus($row);
        $approvalStage = $this->approvalStageLabel($row, $approver);
        $this->applyPayableAdjustment($row, $approver, $validated);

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

        $this->writeActivityLog(
            actionKey: 'approve',
            activity: 'Approved employee overtime request: id=' . $row->id
            . ', stage=' . $approvalStage
            . ', ' . $this->overtimeRequestAuditSummary($row)
            . ', status=' . $previousStatus . ' -> ' . $this->resolveStatus($row) . '.',
            employeeId: $row->employee?->id
        );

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
            ->with([
                'employee:id,fname,mname,lname,dtrid,ecode',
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

        if (!$this->canApprove($row, $approver)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime request is not pending for your action.',
            ], 422);
        }

        $previousStatus = $this->resolveStatus($row);
        $approvalStage = $this->approvalStageLabel($row, $approver);

        $row->delclaim = '1';
        $row->reqrem = $validated['reason'] ?? null;
        $row->save();

        $this->writeActivityLog(
            actionKey: 'disapprove',
            activity: 'Disapproved employee overtime request: id=' . $row->id
            . ', stage=' . $approvalStage
            . ', ' . $this->overtimeRequestAuditSummary($row)
            . ', reason=' . $this->formatReason($validated['reason'] ?? null)
            . ', status=' . $previousStatus . ' -> ' . $this->resolveStatus($row) . '.',
            employeeId: $row->employee?->id
        );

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

    private function applyPayableAdjustment(Ovtimereq $row, EmployeeModel $approver, array $validated): void
    {
        $start = $validated['approved_payable_start_at'] ?? null;
        $end = $validated['approved_payable_end_at'] ?? null;

        if (! $start && ! $end) {
            return;
        }

        if (! $start || ! $end) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approved_payable_start_at' => 'Both approved payable start and end times are required.',
            ]);
        }

        $filedStart = optional($row->ot_start_at)?->format('Y-m-d H:i:s');
        $filedEnd = optional($row->ot_end_at)?->format('Y-m-d H:i:s');
        $approvedStart = Carbon::parse($start);
        $approvedEnd = Carbon::parse($end);
        $differs = $approvedStart->format('Y-m-d H:i:s') !== $filedStart
            || $approvedEnd->format('Y-m-d H:i:s') !== $filedEnd;

        if ($differs && blank($validated['manual_adjustment_reason'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'manual_adjustment_reason' => 'Adjustment reason is required when payable OT time differs from filed OT time.',
            ]);
        }

        $row->approved_payable_start_at = $approvedStart;
        $row->approved_payable_end_at = $approvedEnd;
        if ($differs) {
            $row->manual_adjustment_reason = trim((string) $validated['manual_adjustment_reason']);
            $row->manually_adjusted_by = $approver->id;
            $row->manually_adjusted_at = now();
        }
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

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=0, code=Unknown, name=Unknown';
        }

        return 'id=' . (int) $employee->id
            . ', code=' . ($employee->ecode ?? 'Unknown')
            . ', name=' . ($employee->full_name ?? 'Unknown');
    }

    private function approvalStageLabel(Ovtimereq $row, EmployeeModel $approver): string
    {
        if ((string) $row->notedby === (string) $approver->id && $this->enumZero($row->appnoted)) {
            return 'Immediate Superior';
        }

        if (
            (string) $row->hrhead === (string) $approver->id
            && $this->enumOne($row->appnoted)
            && $this->enumZero($row->apphead)
        ) {
            return 'HRAD';
        }

        if (
            (string) $row->appro === (string) $approver->id
            && $this->enumOne($row->appnoted)
            && $this->enumOne($row->apphead)
            && $this->enumZero($row->appreq)
        ) {
            return 'Approving Authority';
        }

        return 'Unknown';
    }

    private function overtimeRequestAuditSummary(Ovtimereq $row): string
    {
        return 'employee=' . $this->formatEmployeeReference($row->employee)
            . ', filing_date=' . ($row->datefiling ?: 'N/A')
            . ', inclusive_from=' . ($row->dincfdate ?: 'N/A')
            . ', inclusive_to=' . ($row->dinctdate ?: 'N/A')
            . ', am_in=' . ($this->normalizeTime($row->amin) ?? 'N/A')
            . ', am_out=' . ($this->normalizeTime($row->amout) ?? 'N/A')
            . ', pm_in=' . ($this->normalizeTime($row->pmin) ?? 'N/A')
            . ', pm_out=' . ($this->normalizeTime($row->pmout) ?? 'N/A')
            . ', filed_ot_start=' . ($row->ot_start_at?->format('Y-m-d H:i') ?? 'N/A')
            . ', filed_ot_end=' . ($row->ot_end_at?->format('Y-m-d H:i') ?? 'N/A')
            . ', approved_payable_start=' . ($row->approved_payable_start_at?->format('Y-m-d H:i') ?? 'N/A')
            . ', approved_payable_end=' . ($row->approved_payable_end_at?->format('Y-m-d H:i') ?? 'N/A')
            . ', adjustment_reason=' . $this->formatReason($row->manual_adjustment_reason)
            . ', purpose=' . trim((string) ($row->purpose ?? ''))
            . ', target_accomplishment=' . trim((string) ($row->targetacc ?? ''))
            . ', filed_by=' . ($row->requestedBy?->full_name ?? 'Unknown');
    }

    private function formatReason(?string $reason): string
    {
        $reason = trim((string) $reason);

        return $reason !== '' ? $reason : 'N/A';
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
            // do nothing so it will not affect other modules
        }
    }
}
