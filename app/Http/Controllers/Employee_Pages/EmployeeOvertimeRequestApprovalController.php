<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Ovtimereq;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\DTR\OvertimeRegularScheduleService;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeOvertimeRequestApprovalController extends Controller
{
    private const MODULE_KEY = 'overtime_request_approval';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OvertimeRegularScheduleService $overtimeRegularScheduleService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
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
                'employee:id,fname,mname,lname,dtrid,ecode,designation,empos,dept,branch',
                'employee.position:id,title',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->when(!empty($validated['from']), function ($query) use ($validated) {
                $query->whereDate('datefiling', '>=', $validated['from']);
            })
            ->when(!empty($validated['to']), function ($query) use ($validated) {
                $query->whereDate('datefiling', '<=', $validated['to']);
            })
            ->orderByDesc('id');

        if ($status === 'pending') {
            $this->forApprover($query, $approver)
                ->where(function ($q) {
                    $q->whereNull('delclaim')->orWhere('delclaim', '0');
                })
                ->where(function ($q) {
                    $q->whereNull('appreq')->orWhere('appreq', '0');
                });
        } elseif ($status === 'approved') {
            $this->forApprover($query, $approver)
                ->where(function ($q) {
                    $q->whereNull('delclaim')->orWhere('delclaim', '0');
                })
                ->where('appreq', '1');
        } elseif ($status === 'deleted') {
            $this->forApprover($query, $approver)
                ->where('delclaim', '1');
        } else {
            $this->forApprover($query, $approver);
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
                'employee:id,fname,mname,lname,dtrid,ecode,designation,empos,dept,branch',
                'employee.position:id,title',
                'employee.department:id,name',
                'employee.branchDetail:id,name',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->where('id', $id);
        $this->forApprover($row, $approver);
        $row = $row->first();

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
                'designation'           => $row->employee?->displayPositionTitle() ?? '—',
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
                'segments'               => $this->formatSegments($row),
                'approved_payable_start_at' => optional($row->approved_payable_start_at ?? $row->ot_start_at)?->format('Y-m-d\TH:i'),
                'approved_payable_end_at' => optional($row->approved_payable_end_at ?? $row->ot_end_at)?->format('Y-m-d\TH:i'),
                'manual_adjustment_reason' => $row->manual_adjustment_reason,
                'target_accomplishment' => $row->targetacc,
                'filed_by'              => $row->requestedBy?->full_name ?? '',
                'immediate_superior'    => $row->notedBy?->full_name ?? '',
                'hrad'                  => $row->hrHeadEmployee?->full_name ?? '',
                'approved_by'           => $row->approvedBy?->full_name ?? '',
                'is_department_approver_workflow' => $row->department_approver_source !== null,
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
            'approved_payable_segments' => ['required', 'array', 'min:1'],
            'approved_payable_segments.*.start' => ['required', 'date'],
            'approved_payable_segments.*.end' => ['required', 'date'],
            'manual_adjustment_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid,ecode',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->where('id', $id);
        $this->forApprover($row, $approver);
        $row = $row->first();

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

        $row->appnoted = '1';
        $row->apphead = '1';
        $row->appreq = '1';
        $row->appro = (int) $approver->id;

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
            ->where('id', $id);
        $this->forApprover($row, $approver);
        $row = $row->first();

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

        $owner = $row->department_approver_source !== null ? $row->notedby : $row->appro;
        if ((string) $owner === (string) $approver->id) {
            return true;
        }

        return $row->department_approver_source !== null
            && $this->departmentApproverResolver->isConfiguredApproverForEmployee(
                $approver,
                (int) $row->emid,
                'overtime_request'
            );
    }

    private function applyPayableAdjustment(Ovtimereq $row, EmployeeModel $approver, array $validated): void
    {
        $payableRanges = $this->validatedPayableRanges($validated['approved_payable_segments'] ?? []);
        $payableRanges = $this->overtimeRegularScheduleService->clipRangesOutsideRegularSchedule($row->employee, $payableRanges);
        if ($payableRanges === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approved_payable_segments' => 'The approved payable OT time is within the employee regular schedule. Regular paytime cannot be approved as overtime.',
            ]);
        }

        $filedRanges = $this->requestRanges($row);
        $filedPayableRanges = $this->overtimeRegularScheduleService->clipRangesOutsideRegularSchedule($row->employee, $filedRanges);
        $differs = $this->rangeSummary($payableRanges) !== $this->rangeSummary($filedPayableRanges);

        if ($differs && blank($validated['manual_adjustment_reason'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'manual_adjustment_reason' => 'Adjustment reason is required when payable OT time differs from filed OT time.',
            ]);
        }

        $row->approved_payable_start_at = $payableRanges[0]['start'];
        $row->approved_payable_end_at = $payableRanges[0]['end'];
        if ($differs) {
            $row->manual_adjustment_reason = trim((string) $validated['manual_adjustment_reason']);
            $row->manually_adjusted_by = $approver->id;
            $row->manually_adjusted_at = now();
        }
    }

    private function validatedPayableRanges(array $rows): array
    {
        $ranges = [];

        foreach (array_values($rows) as $index => $row) {
            $start = Carbon::parse($row['start'] ?? null);
            $end = Carbon::parse($row['end'] ?? null);

            if ($end->lessThanOrEqualTo($start)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "approved_payable_segments.$index.end" => 'Approved payable end must be after the start date/time.',
                ]);
            }

            $ranges[] = [
                'start' => $start,
                'end' => $end,
            ];
        }

        if ($ranges === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approved_payable_segments' => 'At least one approved payable OT time range is required.',
            ]);
        }

        return $ranges;
    }

    private function requestRanges(Ovtimereq $request): array
    {
        $segments = $request->relationLoaded('segments') ? $request->segments : collect();

        if ($segments->isNotEmpty()) {
            return $segments
                ->map(function ($segment) {
                    if (empty($segment->ot_start_at) || empty($segment->ot_end_at)) {
                        return null;
                    }

                    return [
                        'start' => Carbon::parse($segment->ot_start_at),
                        'end' => Carbon::parse($segment->ot_end_at),
                    ];
                })
                ->filter()
                ->values()
                ->all();
        }

        if ($request->ot_start_at && $request->ot_end_at) {
            return [[
                'start' => Carbon::parse($request->ot_start_at),
                'end' => Carbon::parse($request->ot_end_at),
            ]];
        }

        return [];
    }

    private function rangeSummary(array $ranges): string
    {
        return collect($ranges)
            ->map(fn ($range) => $range['start']->format('Y-m-d H:i:s') . ' to ' . $range['end']->format('Y-m-d H:i:s'))
            ->implode('; ');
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

    private function formatSegments(Ovtimereq $request): array
    {
        $segments = $request->relationLoaded('segments') ? $request->segments : collect();

        if ($segments->isNotEmpty()) {
            return $segments
                ->map(fn ($segment) => [
                    'start' => optional($segment->ot_start_at)?->format('Y-m-d\TH:i'),
                    'end' => optional($segment->ot_end_at)?->format('Y-m-d\TH:i'),
                ])
                ->filter(fn ($segment) => ! empty($segment['start']) && ! empty($segment['end']))
                ->values()
                ->all();
        }

        if ($request->ot_start_at && $request->ot_end_at) {
            return [[
                'start' => $request->ot_start_at->format('Y-m-d\TH:i'),
                'end' => $request->ot_end_at->format('Y-m-d\TH:i'),
            ]];
        }

        return [];
    }

    private function resolveStatus(Ovtimereq $row): string
    {
        if ($this->enumOne($row->delclaim)) {
            return 'Deleted';
        }

        if ($this->enumOne($row->appreq)) {
            return 'Approved';
        }

        return $row->department_approver_source !== null
            ? 'For approval of Department Approver'
            : 'For approval of selected approver';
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
        return $this->canApprove($row, $approver)
            ? ($row->department_approver_source !== null ? 'Department Approver' : 'Selected Approver')
            : 'Unknown';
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
