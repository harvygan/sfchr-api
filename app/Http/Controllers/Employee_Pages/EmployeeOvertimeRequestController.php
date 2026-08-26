<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Evaluatorleave;
use App\Models\Ovtimereq;
use App\Services\DTR\OvertimeRegularScheduleService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeOvertimeRequestController extends Controller
{
    private const MODULE_KEY = 'employee_overtime_request';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly OvertimeRegularScheduleService $overtimeRegularScheduleService,
        private readonly DepartmentApproverResolver $departmentApproverResolver
    ) {
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view employee overtime request'), 403);

        $employee = $this->currentEmployee();
        $hrHead = $this->defaultHrHead();
        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

        $this->logActivity(
            'view',
            sprintf(
                'Viewed employee overtime request page: employee=%s, immediate_superior=%s, hrad=%s.',
                $this->formatEmployeeReference($employee),
                $this->formatEmployeeReference($employee->supervisor),
                $this->formatEmployeeReference($hrHead)
            ),
            $employee->id
        );

        return view('pages.employee_page.filling.overtime_request.index', [
            'employeeName'   => $employee->full_name,
            'employeeId'     => $employee->id,
            'employeeDtrId'  => $employee->dtrid,
            'supervisorId'   => $employee->supervisor?->id,
            'supervisorName' => $employee->supervisor?->full_name,
            'hrHeadId'       => $hrHead?->id,
            'hrHeadName'     => $hrHead?->full_name,
            'branches'       => $branches,
            'departments'    => $departments,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee overtime request'), 403);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $employee = $this->currentEmployee();

        $rows = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->where('emdtrid', $employee->dtrid)
            ->when(
                !empty($validated['from']),
                fn ($query) => $query->whereDate('datefiling', '>=', $validated['from'])
            )
            ->when(
                !empty($validated['to']),
                fn ($query) => $query->whereDate('datefiling', '<=', $validated['to'])
            )
            ->orderByDesc('id')
            ->get()
            ->map(function (Ovtimereq $row) {
                return [
                    'id'                    => (int) $row->id,
                    'employee_id'           => (int) ($row->emid ?? 0),
                    'employee_name'         => $row->employee?->full_name ?? '',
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
                    'target_accomplishment' => $row->targetacc,
                    'filed_by_id'           => $row->reqby,
                    'filed_by'              => $row->requestedBy?->full_name ?? '',
                    'immediate_superior_id' => $row->notedby,
                    'immediate_superior'    => $row->notedBy?->full_name ?? '',
                    'hrad_id'               => $row->hrhead,
                    'hrad'                  => $row->hrHeadEmployee?->full_name ?? '',
                    'approved_by_id'        => $row->appro,
                    'approved_by'           => $row->approvedBy?->full_name ?? '',
                    'status'                => $this->resolveStatus($row),
                    'can_edit'              => $this->canEdit($row),
                    'can_delete'            => $this->canDelete($row),
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee overtime request'), 403);

        $employee = $this->currentEmployee();

        $row = Ovtimereq::query()
            ->with([
                'employee:id,fname,mname,lname,dtrid',
                'requestedBy:id,fname,mname,lname',
                'notedBy:id,fname,mname,lname',
                'hrHeadEmployee:id,fname,mname,lname',
                'approvedBy:id,fname,mname,lname',
                'segments',
            ])
            ->where('id', $id)
            ->where('emdtrid', $employee->dtrid)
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
                'employee_id'           => (int) ($row->emid ?? 0),
                'employee_name'         => $row->employee?->full_name ?? '',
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
                'target_accomplishment' => $row->targetacc,
                'filed_by_id'           => $row->reqby,
                'filed_by'              => $row->requestedBy?->full_name ?? '',
                'immediate_superior_id' => $row->notedby,
                'immediate_superior'    => $row->notedBy?->full_name ?? '',
                'hrad_id'               => $row->hrhead,
                'hrad'                  => $row->hrHeadEmployee?->full_name ?? '',
                'approved_by_id'        => $row->appro,
                'approved_by'           => $row->approvedBy?->full_name ?? '',
                'status'                => $this->resolveStatus($row),
                'can_edit'              => $this->canEdit($row),
                'can_delete'            => $this->canDelete($row),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling overtime request'), 403);

        $validated = $request->validate([
            'id'                    => ['nullable', 'integer'],
            'filing_date'           => ['required', 'date'],
            'purpose'               => ['required', 'string', 'max:1000'],
            'inclusive_from'        => ['required', 'date'],
            'inclusive_to'          => ['required', 'date', 'after_or_equal:inclusive_from'],
            'ot_segments'           => ['required', 'array', 'min:1'],
            'ot_segments.*.start'   => ['required', 'date'],
            'ot_segments.*.end'     => ['required', 'date'],
            'target_accomplishment' => ['nullable', 'string', 'max:2000'],
            'filed_by_id'           => ['nullable', 'integer', 'exists:employee,id'],
            'immediate_superior_id' => ['nullable', 'integer', 'exists:employee,id'],
            'department_approver_employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'hrad_id'               => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $employee = $this->currentEmployee();
        $segments = $this->validatedSegments($validated['ot_segments'] ?? []);
        $this->ensureHasPayableOvertimeOutsideRegularSchedule($employee, $segments);
        $firstSegment = $segments[0];

        $legacyOvertime = !empty($validated['id'])
            ? Ovtimereq::query()->where('id', $validated['id'])->where('emdtrid', $employee->dtrid)->first()
            : null;
        $resolution = $legacyOvertime && $legacyOvertime->department_approver_source === null
            ? null
            : $this->departmentApproverResolver->resolve($employee, 'overtime_request', $validated['inclusive_from'], $validated['inclusive_to']);
        if ($legacyOvertime && $legacyOvertime->department_approver_source === null) {
            $departmentApprover = $legacyOvertime->notedBy;
            $departmentApproverSource = null;
        } else {
            if ($resolution->mode === DepartmentApproverResolver::MODE_MANUAL_REQUIRED) {
                if ($resolution->fallbackCandidates === []) {
                    throw ValidationException::withMessages(['department_approver_employee_id' => 'No available Department Head can approve this filing. Please contact HR or the System Administrator.']);
                }
                try {
                    $departmentApprover = $this->departmentApproverResolver->validateManualSelection($employee, 'overtime_request', $validated['inclusive_from'], $validated['inclusive_to'], (int) ($validated['department_approver_employee_id'] ?? 0));
                } catch (\InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['department_approver_employee_id' => $e->getMessage()]);
                }
                $departmentApproverSource = DepartmentApproverResolver::SOURCE_MANUAL;
            } else {
                $departmentApprover = $resolution->approver;
                $departmentApproverSource = $resolution->approverType;
            }
        }

        $isLegacyWorkflow = $legacyOvertime && $legacyOvertime->department_approver_source === null;

        $payload = [
            'emid'        => $employee->id,
            'emdtrid'     => $employee->dtrid,
            'datefiling'  => $validated['filing_date'],
            'purpose'     => trim($validated['purpose']),
            'dincfdate'   => $validated['inclusive_from'],
            'dinctdate'   => $validated['inclusive_to'],
            'targetacc'   => $validated['target_accomplishment'] ?? null,
            'reqby'       => (string) $employee->id,
            'notedby'     => (string) ($departmentApprover?->id ?? 0),
            'department_approver_source' => $departmentApproverSource,
            // New Department-approver requests have one employee-side approval.
            // Preserve the legacy fields only while editing a historical row.
            'hrhead'      => $isLegacyWorkflow
                ? (string) ($validated['hrad_id'] ?? $legacyOvertime->hrhead ?? '')
                : null,
            'appro'       => $isLegacyWorkflow
                ? (string) ($validated['approved_by_id'] ?? $legacyOvertime->appro ?? '')
                : null,
            'amin'        => null,
            'amout'       => null,
            'pmin'        => null,
            'pmout'       => null,
            'ot_start_at' => $firstSegment['start']->format('Y-m-d H:i:s'),
            'ot_end_at'   => $firstSegment['end']->format('Y-m-d H:i:s'),
            'inchr'       => $this->totalSegmentHours($segments),
            'reqrem'      => '0',
            'accomplish'  => null,
            'reqfiling'   => $validated['filing_date'],
        ];

        if (!empty($validated['id'])) {
            $row = Ovtimereq::query()
                ->with([
                    'employee',
                    'requestedBy',
                    'notedBy',
                    'hrHeadEmployee',
                    'approvedBy',
                    'segments',
                ])
                ->where('id', $validated['id'])
                ->where('emdtrid', $employee->dtrid)
                ->first();

            if (!$row) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Record not found.',
                ], 404);
            }

            if (!$this->canEdit($row)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'This overtime request can no longer be edited.',
                ], 422);
            }

            $oldPurpose = (string) ($row->purpose ?? '');
            $oldInclusiveFrom = (string) ($row->dincfdate ?? '');
            $oldInclusiveTo = (string) ($row->dinctdate ?? '');
            $oldSegments = $this->formatSegmentSummary($this->formatSegments($row));
            $oldTargetAccomplishment = (string) ($row->targetacc ?? '');
            $oldImmediateSuperior = $row->notedBy;
            $oldHrad = $row->hrHeadEmployee;
            $oldApprovedBy = $row->approvedBy;

            $payload = array_merge($payload, [
                'appnoted'    => (string) ($row->appnoted ?? '0'),
                'apphead'     => (string) ($row->apphead ?? '0'),
                'appreq'      => (string) ($row->appreq ?? '0'),
                'reqclaim'    => (string) ($row->reqclaim ?? '0'),
                'appreqclaim' => (string) ($row->appreqclaim ?? '0'),
                'delclaim'    => (string) ($row->delclaim ?? '0'),
                'hrrec'       => (string) ($row->hrrec ?? '0'),
                'hrrecclaim'  => (string) ($row->hrrecclaim ?? '0'),
                'reqrem'      => $row->reqrem ?? '0',
            ]);

            DB::transaction(function () use ($row, $payload, $segments): void {
                $row->update($payload);
                $this->syncSegments($row, $segments);
            });

            $row->refresh()->loadMissing([
                'employee',
                'requestedBy',
                'notedBy',
                'hrHeadEmployee',
                'approvedBy',
                'segments',
            ]);

            $this->logActivity(
                'update',
                sprintf(
                    'Updated employee overtime request: id=%d, employee=%s, filing_date=%s, purpose=%s -> %s, inclusive_from=%s -> %s, inclusive_to=%s -> %s, ot_segments=%s -> %s, target_accomplishment=%s -> %s, immediate_superior=%s -> %s, hrad=%s -> %s, approved_by=%s -> %s.',
                    (int) $row->id,
                    $this->formatEmployeeReference($employee),
                    $this->formatAuditValue($row->datefiling ?? null),
                    $this->formatAuditValue($oldPurpose),
                    $this->formatAuditValue($row->purpose ?? null),
                    $this->formatAuditValue($oldInclusiveFrom),
                    $this->formatAuditValue($row->dincfdate ?? null),
                    $this->formatAuditValue($oldInclusiveTo),
                    $this->formatAuditValue($row->dinctdate ?? null),
                    $this->formatAuditValue($oldSegments),
                    $this->formatAuditValue($this->formatSegmentSummary($this->formatSegments($row))),
                    $this->formatAuditValue($oldTargetAccomplishment),
                    $this->formatAuditValue($row->targetacc ?? null),
                    $this->formatEmployeeReference($oldImmediateSuperior),
                    $this->formatEmployeeReference($row->notedBy),
                    $this->formatEmployeeReference($oldHrad),
                    $this->formatEmployeeReference($row->hrHeadEmployee),
                    $this->formatEmployeeReference($oldApprovedBy),
                    $this->formatEmployeeReference($row->approvedBy)
                ),
                $employee->id
            );

            return response()->json([
                'status'  => true,
                'message' => 'Overtime request updated successfully.',
            ]);
        }

        $payload = array_merge($payload, [
            'appnoted'    => '0',
            'apphead'     => '0',
            'appreq'      => '0',
            'reqclaim'    => '0',
            'appreqclaim' => '0',
            'delclaim'    => '0',
            'hrrec'       => '0',
            'hrrecclaim'  => '0',
            'reqrem'      => '0',
        ]);

        $row = DB::transaction(function () use ($payload, $segments): Ovtimereq {
            $row = Ovtimereq::query()->create($payload);
            $this->syncSegments($row, $segments);

            return $row;
        });

        $row->loadMissing([
            'employee',
            'requestedBy',
            'notedBy',
            'hrHeadEmployee',
            'approvedBy',
            'segments',
        ]);

        $this->logActivity(
            'create',
            sprintf(
                'Created employee overtime request: id=%d, employee=%s, filing_date=%s, purpose=%s, inclusive_from=%s, inclusive_to=%s, ot_segments=%s, target_accomplishment=%s, immediate_superior=%s, hrad=%s, approved_by=%s.',
                (int) $row->id,
                $this->formatEmployeeReference($employee),
                $this->formatAuditValue($row->datefiling ?? null),
                $this->formatAuditValue($row->purpose ?? null),
                $this->formatAuditValue($row->dincfdate ?? null),
                $this->formatAuditValue($row->dinctdate ?? null),
                $this->formatAuditValue($this->formatSegmentSummary($this->formatSegments($row))),
                $this->formatAuditValue($row->targetacc ?? null),
                $this->formatEmployeeReference($row->notedBy),
                $this->formatEmployeeReference($row->hrHeadEmployee),
                $this->formatEmployeeReference($row->approvedBy)
            ),
            $employee->id
        );

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request saved successfully.',
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling overtime request'), 403);

        $employee = $this->currentEmployee();

        $row = Ovtimereq::query()
            ->with([
                'employee',
                'requestedBy',
                'notedBy',
                'hrHeadEmployee',
                'approvedBy',
            ])
            ->where('id', $id)
            ->where('emdtrid', $employee->dtrid)
            ->first();

        if (!$row) {
            return response()->json([
                'status'  => false,
                'message' => 'Record not found or already deleted.',
            ], 404);
        }

        if (!$this->canDelete($row)) {
            return response()->json([
                'status'  => false,
                'message' => 'This overtime request can no longer be deleted.',
            ], 422);
        }

        $activity = sprintf(
            'Deleted employee overtime request: id=%d, employee=%s, filing_date=%s, purpose=%s, inclusive_from=%s, inclusive_to=%s, immediate_superior=%s, hrad=%s, approved_by=%s.',
            (int) $row->id,
            $this->formatEmployeeReference($employee),
            $this->formatAuditValue($row->datefiling ?? null),
            $this->formatAuditValue($row->purpose ?? null),
            $this->formatAuditValue($row->dincfdate ?? null),
            $this->formatAuditValue($row->dinctdate ?? null),
            $this->formatEmployeeReference($row->notedBy),
            $this->formatEmployeeReference($row->hrHeadEmployee),
            $this->formatEmployeeReference($row->approvedBy)
        );

        DB::transaction(function () use ($row): void {
            $row->segments()->delete();
            $row->delete();
        });

        $this->logActivity('delete', $activity, $employee->id);

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request deleted successfully.',
        ]);
    }

    private function validatedSegments(array $rows): array
    {
        $segments = [];

        foreach (array_values($rows) as $index => $row) {
            $start = Carbon::parse($row['start'] ?? null);
            $end = Carbon::parse($row['end'] ?? null);

            if ($end->lessThanOrEqualTo($start)) {
                throw ValidationException::withMessages([
                    "ot_segments.$index.end" => 'OT end date/time must be after the start date/time.',
                ]);
            }

            $segments[] = [
                'start' => $start,
                'end' => $end,
            ];
        }

        if ($segments === []) {
            throw ValidationException::withMessages([
                'ot_segments' => 'At least one OT time range is required.',
            ]);
        }

        return $segments;
    }

    private function ensureHasPayableOvertimeOutsideRegularSchedule(EmployeeModel $employee, array $segments): void
    {
        if ($this->overtimeRegularScheduleService->hasPayableOvertimeOutsideRegularSchedule($employee, $segments)) {
            return;
        }

        throw ValidationException::withMessages([
            'ot_segments' => 'The selected overtime range is within the employee regular schedule. Regular paytime cannot be filed as overtime.',
        ]);
    }

    private function syncSegments(Ovtimereq $request, array $segments): void
    {
        $request->segments()->delete();

        foreach ($segments as $index => $segment) {
            $request->segments()->create([
                'ot_start_at' => $segment['start']->format('Y-m-d H:i:s'),
                'ot_end_at' => $segment['end']->format('Y-m-d H:i:s'),
                'sort_order' => $index + 1,
            ]);
        }
    }

    private function totalSegmentHours(array $segments): float
    {
        $minutes = 0;

        foreach ($segments as $segment) {
            $minutes += $segment['start']->diffInMinutes($segment['end']);
        }

        return round($minutes / 60, 2);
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

    private function formatSegmentSummary(array $segments): string
    {
        if ($segments === []) {
            return 'none';
        }

        return collect($segments)
            ->map(fn ($segment) => ($segment['start'] ?? '') . ' to ' . ($segment['end'] ?? ''))
            ->implode('; ');
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        $employee = null;

        if (!empty($user?->employee_id)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor:id,fname,mname,lname'])
                ->find($user->employee_id);
        }

        if (!$employee && !empty($user?->username)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor:id,fname,mname,lname'])
                ->where('accname', $user->username)
                ->first();
        }

        if (!$employee && !empty($user?->uname)) {
            $employee = EmployeeModel::query()
                ->with(['supervisor:id,fname,mname,lname'])
                ->where('accname', $user->uname)
                ->first();
        }

        abort_if(!$employee, 404, 'Employee record not found.');

        return $employee;
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('employee filling overtime request'), 403);

        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
        ]);

        $rows = EmployeeModel::query()
            ->with([
                'department',
                'position',
                'branchDetail',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('dept', $validated['department_id']);
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(2000)
            ->get()
            ->map(function (EmployeeModel $employee) {
                return [
                    'id'              => (int) $employee->id,
                    'code'            => $employee->ecode ?? '',
                    'employee_name'   => $employee->full_name,
                    'designation'     => $employee->position?->title ?? '',
                    'department_name' => $employee->department?->name ?? '',
                    'branch_name'     => $employee->branchDetail?->name ?? '',
                ];
            })
            ->values();

        return response()->json([
            'status' => true,
            'data'   => $rows,
        ]);
    }

    private function defaultHrHead(): ?EmployeeModel
    {
        $evaluator = Evaluatorleave::query()
            ->with('employee')
            ->first();

        return $evaluator?->employee;
    }

    private function nullableApproverId(mixed $value, int $currentEmployeeId): ?string
    {
        if (blank($value)) {
            return null;
        }

        $employeeId = (int) $value;

        if ($employeeId === 0 || $employeeId === $currentEmployeeId) {
            return null;
        }

        return (string) $employeeId;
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
        if ((int) ($row->delclaim ?? 0) === 1) {
            return 'Deleted';
        }

        if ((int) ($row->appreq ?? 0) === 1) {
            return 'Approved';
        }

        return $row->department_approver_source !== null
            ? 'For approval of Department Approver'
            : 'For approval of selected approver';
    }

    private function canEdit(Ovtimereq $row): bool
    {
        return (int) ($row->appnoted ?? 0) === 0
            && (int) ($row->apphead ?? 0) === 0
            && (int) ($row->appreq ?? 0) === 0
            && (int) ($row->delclaim ?? 0) === 0;
    }

    private function canDelete(Ovtimereq $row): bool
    {
        return $this->canEdit($row);
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return 'id=null, ecode=null, name=Unknown';
        }

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($employee->full_name ?? null)
        );
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // keep logging non-blocking for employee overtime request actions
        }
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
