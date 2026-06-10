<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeRemarkModel;
use App\Models\EmResignedModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResignController extends Controller
{
    private const MODULE_KEY = 'resign';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:view employee resign')->only([
            'index',
            'show',
            'employees',
            'remarks',
        ]);

        $this->middleware('permission:create employee resign')->only([
            'store',
        ]);

        $this->middleware('permission:edit employee resign')->only([
            'update',
            'approve',
            'disapprove',
            'cancel',
            'destroy',
        ]);
    }

    public function index(Request $request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            $validated = $request->validate([
                'date_from' => ['nullable', 'date'],
                'date_to' => ['nullable', 'date'],
            ]);

            $rows = EmResignedModel::query()
                ->with([
                    'employee:id,ecode,fname,mname,lname,emremark,emrem,inactive_date,inactive_reason',
                    'remark:id,title',
                    'approvedBy:id,fullname,username,uname',
                    'disapprovedBy:id,fullname,username,uname',
                    'cancelledBy:id,fullname,username,uname',
                ])
                ->when(!empty($validated['date_from']), function ($query) use ($validated) {
                    $query->whereDate('datefile', '>=', $validated['date_from']);
                })
                ->when(!empty($validated['date_to']), function ($query) use ($validated) {
                    $query->whereDate('datefile', '<=', $validated['date_to']);
                })
                ->orderByDesc('datefile')
                ->orderByDesc('id')
                ->get()
                ->map(fn (EmResignedModel $row) => $this->transformResignation($row))
                ->values();

            return response()->json([
                'status' => true,
                'data' => $rows,
            ]);
        }

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed employee resignation records page.'
        );

        return view('pages.transaction.employee.resign');
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));

        $employees = EmployeeModel::query()
            ->from('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emprevdesig as g', 'g.id', '=', 'e.designation')
            ->select([
                'e.id',
                'e.ecode as code',
                DB::raw("TRIM(CONCAT(e.lname, ', ', e.fname, ' ', COALESCE(e.mname, ''))) as name"),
                'b.id as branch_id',
                'b.name as branch_name',
                'd.id as department_id',
                'd.name as department_name',
                DB::raw('COALESCE(g.name, "") as designation'),
            ])
            ->where('e.emrem', 1)
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('e.branch', (int) $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('e.dept', (int) $validated['department_id']);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('e.ecode', 'like', "%{$search}%")
                        ->orWhere('e.lname', 'like', "%{$search}%")
                        ->orWhere('e.fname', 'like', "%{$search}%")
                        ->orWhere('e.mname', 'like', "%{$search}%");
                });
            })
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->limit(500)
            ->get();

        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'employees' => $employees,
                'branches' => $branches,
                'departments' => $departments,
            ],
        ]);
    }

    public function remarks(): JsonResponse
    {
        $rows = EmployeeRemarkModel::query()
            ->select('id', 'title')
            ->orderBy('title')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $rows,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'filing_date' => ['required', 'date'],
            'reason' => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date'],
            'remarks_id' => ['nullable', 'integer', 'exists:emremark,id'],
            'clearance' => ['nullable', 'in:1,2,3'],
        ]);

        $record = null;

        DB::transaction(function () use (&$record, $validated) {
            $record = EmResignedModel::create([
                'emid' => (int) $validated['employee_id'],
                'datefile' => $validated['filing_date'],
                'reason' => $validated['reason'] ?? '',
                'dateeffect' => $validated['effective_date'] ?? null,
                'remarks' => $validated['remarks_id'] ?? null,
                'clearance' => isset($validated['clearance']) ? (int) $validated['clearance'] : null,
                'status' => 'pending',
                'filed_by' => auth()->id(),
            ]);

            EmployeeModel::query()
                ->where('id', (int) $validated['employee_id'])
                ->update([
                    'emremark' => $validated['remarks_id'] ?? null,
                    'dateregsign' => $validated['filing_date'],
                    'reasonforresign' => $validated['reason'] ?? '',
                    'lastdaywork' => $validated['effective_date'] ?? null,
                ]);

            $record->load([
                'employee:id,ecode,fname,mname,lname',
                'remark:id,title',
            ]);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created employee resignation record: id=%d, employee=%s, filing_date=%s, effective_date=%s, remarks=%s, clearance=%s, reason=%s.',
                    (int) $record->id,
                    $this->employeeAuditLabel($record->employee, (int) $record->emid),
                    $this->dateAuditValue($record->datefile),
                    $this->dateAuditValue($record->dateeffect),
                    $this->remarkAuditLabel($record->remark, $record->remarks),
                    $this->clearanceAuditLabel($record->clearance, $record->clearance_label ?? null),
                    $this->textAuditValue($record->reason)
                ),
                employeeId: (int) $record->emid
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Record saved successfully.',
            'data' => [
                'id' => $record->id,
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $row = EmResignedModel::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,emremark,emrem,inactive_date,inactive_reason',
                'remark:id,title',
                'approvedBy:id,fullname,username,uname',
                'disapprovedBy:id,fullname,username,uname',
                'cancelledBy:id,fullname,username,uname',
            ])
            ->findOrFail((int) $id);

        return response()->json([
            'status' => true,
            'data' => [
                ...$this->transformResignation($row),
            ],
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
            'filing_date' => ['required', 'date'],
            'reason' => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date'],
            'remarks_id' => ['nullable', 'integer', 'exists:emremark,id'],
            'clearance' => ['nullable', 'in:1,2,3'],
        ]);

        DB::transaction(function () use ($validated, $id) {
            $record = EmResignedModel::query()
                ->with([
                    'employee:id,ecode,fname,mname,lname',
                    'remark:id,title',
                ])
                ->findOrFail((int) $id);

            if (($record->status ?? 'pending') === 'approved') {
                abort(422, 'Approved resignation records can no longer be edited.');
            }

            $oldEmployeeId = (int) $record->emid;
            $oldEmployeeLabel = $this->employeeAuditLabel($record->employee, $oldEmployeeId);
            $oldFilingDate = $this->dateAuditValue($record->datefile);
            $oldReason = $this->textAuditValue($record->reason);
            $oldEffectiveDate = $this->dateAuditValue($record->dateeffect);
            $oldRemarkLabel = $this->remarkAuditLabel($record->remark, $record->remarks);
            $oldClearanceLabel = $this->clearanceAuditLabel($record->clearance, $record->clearance_label ?? null);

            $record->update([
                'emid' => (int) $validated['employee_id'],
                'datefile' => $validated['filing_date'],
                'reason' => $validated['reason'] ?? '',
                'dateeffect' => $validated['effective_date'] ?? null,
                'remarks' => $validated['remarks_id'] ?? null,
                'clearance' => isset($validated['clearance']) ? (int) $validated['clearance'] : null,
            ]);

            if ($oldEmployeeId !== (int) $validated['employee_id']) {
                EmployeeModel::query()
                    ->where('id', $oldEmployeeId)
                    ->update([
                        'emremark' => null,
                        'dateregsign' => null,
                        'reasonforresign' => null,
                        'lastdaywork' => null,
                    ]);
            }

            EmployeeModel::query()
                ->where('id', (int) $validated['employee_id'])
                ->update([
                    'emremark' => $validated['remarks_id'] ?? null,
                    'dateregsign' => $validated['filing_date'],
                    'reasonforresign' => $validated['reason'] ?? '',
                    'lastdaywork' => $validated['effective_date'] ?? null,
                ]);

            $record->refresh()->load([
                'employee:id,ecode,fname,mname,lname',
                'remark:id,title',
            ]);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated employee resignation record: id=%d, employee=%s -> %s, filing_date=%s -> %s, effective_date=%s -> %s, remarks=%s -> %s, clearance=%s -> %s, reason=%s -> %s.',
                    (int) $record->id,
                    $oldEmployeeLabel,
                    $this->employeeAuditLabel($record->employee, (int) $record->emid),
                    $oldFilingDate,
                    $this->dateAuditValue($record->datefile),
                    $oldEffectiveDate,
                    $this->dateAuditValue($record->dateeffect),
                    $oldRemarkLabel,
                    $this->remarkAuditLabel($record->remark, $record->remarks),
                    $oldClearanceLabel,
                    $this->clearanceAuditLabel($record->clearance, $record->clearance_label ?? null),
                    $oldReason,
                    $this->textAuditValue($record->reason)
                ),
                employeeId: (int) $record->emid
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Record updated successfully.',
        ]);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated, $id) {
            $record = EmResignedModel::query()
                ->with(['employee:id,ecode,fname,mname,lname'])
                ->lockForUpdate()
                ->findOrFail((int) $id);

            if (($record->status ?? 'pending') === 'approved') {
                abort(422, 'This resignation is already approved.');
            }

            $record->update([
                'status' => 'approved',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'disapproved_by' => null,
                'disapproved_at' => null,
                'cancelled_by' => null,
                'cancelled_at' => null,
                'action_remarks' => $validated['remarks'] ?? $record->action_remarks,
            ]);

            EmployeeModel::query()
                ->where('id', (int) $record->emid)
                ->update([
                    'emrem' => 0,
                    'emremark' => $record->remarks,
                    'dateregsign' => optional($record->datefile)->format('Y-m-d'),
                    'reasonforresign' => $record->reason ?? '',
                    'lastdaywork' => optional($record->dateeffect)->format('Y-m-d'),
                    'inactive_date' => optional($record->dateeffect)->format('Y-m-d') ?: now()->format('Y-m-d'),
                    'inactive_reason' => 'Resigned',
                ]);

            $this->logActivity(
                actionKey: 'approve',
                activity: sprintf(
                    'Approved resignation and marked employee inactive: id=%d, employee=%s, inactive_date=%s, remarks=%s.',
                    (int) $record->id,
                    $this->employeeAuditLabel($record->employee, (int) $record->emid),
                    $this->dateAuditValue($record->dateeffect),
                    $this->textAuditValue($validated['remarks'] ?? '')
                ),
                employeeId: (int) $record->emid
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Resignation approved. Employee is now inactive.',
        ]);
    }

    public function disapprove(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated, $id) {
            $record = EmResignedModel::query()
                ->with(['employee:id,ecode,fname,mname,lname'])
                ->lockForUpdate()
                ->findOrFail((int) $id);

            if (($record->status ?? 'pending') === 'approved') {
                abort(422, 'Approved resignations cannot be disapproved. Update employee status manually if needed.');
            }

            $record->update([
                'status' => 'disapproved',
                'disapproved_by' => auth()->id(),
                'disapproved_at' => now(),
                'cancelled_by' => null,
                'cancelled_at' => null,
                'action_remarks' => $validated['remarks'] ?? $record->action_remarks,
            ]);

            $this->logActivity(
                actionKey: 'disapprove',
                activity: sprintf(
                    'Disapproved resignation record: id=%d, employee=%s, remarks=%s.',
                    (int) $record->id,
                    $this->employeeAuditLabel($record->employee, (int) $record->emid),
                    $this->textAuditValue($validated['remarks'] ?? '')
                ),
                employeeId: (int) $record->emid
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Resignation disapproved. Employee remains active.',
        ]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated, $id) {
            $record = EmResignedModel::query()
                ->with(['employee:id,ecode,fname,mname,lname'])
                ->lockForUpdate()
                ->findOrFail((int) $id);

            if (($record->status ?? 'pending') === 'approved') {
                abort(422, 'Approved resignations cannot be cancelled. Update employee status manually if needed.');
            }

            $record->update([
                'status' => 'cancelled',
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'action_remarks' => $validated['remarks'] ?? $record->action_remarks,
            ]);

            $this->logActivity(
                actionKey: 'cancel',
                activity: sprintf(
                    'Cancelled resignation record: id=%d, employee=%s, remarks=%s.',
                    (int) $record->id,
                    $this->employeeAuditLabel($record->employee, (int) $record->emid),
                    $this->textAuditValue($validated['remarks'] ?? '')
                ),
                employeeId: (int) $record->emid
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Resignation cancelled. Employee remains active.',
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        return $this->cancel($request, $id);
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
            // keep logging non-blocking by existing project pattern
        }
    }

    private function employeeAuditLabel($employee, int $employeeId): string
    {
        if (! $employee) {
            $employee = EmployeeModel::query()
                ->select('id', 'ecode', 'fname', 'mname', 'lname')
                ->find($employeeId);
        }

        if (! $employee) {
            return sprintf('id=%d, code=Unknown, name=Unknown', $employeeId);
        }

        $name = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );

        return sprintf(
            'id=%d, code=%s, name=%s',
            (int) $employeeId,
            $employee->ecode ?? 'Unknown',
            $name !== '' ? $name : 'Unknown'
        );
    }

    private function remarkAuditLabel($remark, ?int $remarkId): string
    {
        if ($remarkId === null) {
            return 'null';
        }

        if (! $remark) {
            $remark = EmployeeRemarkModel::query()
                ->select('id', 'title')
                ->find($remarkId);
        }

        return sprintf(
            'id=%d, title=%s',
            (int) $remarkId,
            $remark?->title ?: 'Unknown'
        );
    }

    private function clearanceAuditLabel(?int $clearanceId, ?string $clearanceLabel): string
    {
        if ($clearanceId === null) {
            return 'null';
        }

        return sprintf(
            'id=%d, label=%s',
            (int) $clearanceId,
            $clearanceLabel ?: 'Unknown'
        );
    }

    private function dateAuditValue($value): string
    {
        return !empty($value) ? (string) optional($value)->format('Y-m-d') : 'null';
    }

    private function textAuditValue(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return 'none';
        }

        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return '"' . $value . '"';
    }

    private function transformResignation(EmResignedModel $row): array
    {
        $employee = $row->employee;
        $employeeName = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );

        return [
            'id' => (int) $row->id,
            'employee_id' => (int) $row->emid,
            'employee_name' => $employeeName,
            'filing_date' => optional($row->datefile)->format('Y-m-d'),
            'reason' => $row->reason ?? '',
            'effective_date' => optional($row->dateeffect)->format('Y-m-d'),
            'remarks' => $row->remark?->title ?? '',
            'remarks_id' => $row->remarks,
            'clearance' => $row->clearance_label,
            'clearance_id' => $row->clearance,
            'status' => $row->status ?? 'pending',
            'status_label' => $row->status_label,
            'action_remarks' => $row->action_remarks ?? '',
            'approved_by_name' => $this->userDisplayName($row->approvedBy),
            'approved_at' => optional($row->approved_at)->format('Y-m-d H:i:s'),
            'disapproved_by_name' => $this->userDisplayName($row->disapprovedBy),
            'disapproved_at' => optional($row->disapproved_at)->format('Y-m-d H:i:s'),
            'cancelled_by_name' => $this->userDisplayName($row->cancelledBy),
            'cancelled_at' => optional($row->cancelled_at)->format('Y-m-d H:i:s'),
            'employment_status' => (string) ($employee->emrem ?? '1') === '1' ? 'Active' : 'Inactive',
            'inactive_date' => optional($employee->inactive_date ?? null)->format('Y-m-d'),
            'inactive_reason' => $employee->inactive_reason ?? '',
        ];
    }

    private function userDisplayName($user): string
    {
        if (! $user) {
            return '';
        }

        return $user->fullname ?: ($user->username ?: ($user->uname ?: ''));
    }
}
