<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Evaluatorleave;
use App\Models\Ovtimereq;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeOvertimeRequestController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('view employee overtime request'), 403);

        $employee = $this->currentEmployee();
        $hrHead = $this->defaultHrHead();
        $branches = ComBranch::query()->orderBy('name')->get(['id', 'name']);
        $departments = DepartmentModel::query()->orderBy('name')->get(['id', 'name']);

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
            'am_in'                 => ['nullable', 'date_format:H:i'],
            'am_out'                => ['nullable', 'date_format:H:i'],
            'pm_in'                 => ['nullable', 'date_format:H:i'],
            'pm_out'                => ['nullable', 'date_format:H:i'],
            'target_accomplishment' => ['nullable', 'string', 'max:2000'],
            'filed_by_id'           => ['nullable', 'integer', 'exists:employee,id'],
            'immediate_superior_id' => ['nullable', 'integer', 'exists:employee,id'],
            'hrad_id'               => ['nullable', 'integer', 'exists:employee,id'],
            'approved_by_id'        => ['nullable', 'integer', 'exists:employee,id'],
        ]);

        $employee = $this->currentEmployee();
        $hrHead = $this->defaultHrHead();

        $payload = [
            'emid'        => $employee->id,
            'emdtrid'     => $employee->dtrid,
            'datefiling'  => $validated['filing_date'],
            'purpose'     => trim($validated['purpose']),
            'dincfdate'   => $validated['inclusive_from'],
            'dinctdate'   => $validated['inclusive_to'],
            'targetacc'   => $validated['target_accomplishment'] ?? null,
            'reqby'       => (string) $employee->id,
            'notedby'     => isset($validated['immediate_superior_id'])
                ? (string) $validated['immediate_superior_id']
                : ($employee->supervisor?->id ? (string) $employee->supervisor->id : null),
            'hrhead'      => isset($validated['hrad_id'])
                ? (string) $validated['hrad_id']
                : ($hrHead?->id ? (string) $hrHead->id : null),
            'appro'       => isset($validated['approved_by_id']) ? (string) $validated['approved_by_id'] : null,
            'amin'        => $validated['am_in'] ?? null,
            'amout'       => $validated['am_out'] ?? null,
            'pmin'        => $validated['pm_in'] ?? null,
            'pmout'       => $validated['pm_out'] ?? null,
            'reqrem'      => '0',
            'accomplish'  => null,
            'reqfiling'   => $validated['filing_date'],
        ];

        if (!empty($validated['id'])) {
            $row = Ovtimereq::query()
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

            $row->update($payload);

            $this->writeLog('Updated employee overtime request.');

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

        Ovtimereq::query()->create($payload);

        $this->writeLog('Created employee overtime request.');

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

        $row->delete();

        $this->writeLog('Deleted employee overtime request.');

        return response()->json([
            'status'  => true,
            'message' => 'Overtime request deleted successfully.',
        ]);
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

        if ((int) ($row->apphead ?? 0) === 1) {
            return 'For approval of approving authority';
        }

        if ((int) ($row->appnoted ?? 0) === 1) {
            return 'For approval of HRAD';
        }

        return 'For approval of immediate superior';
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

    private function writeLog(string $activity): void
    {
        try {
            LogHistory::query()->create([
                'uid'        => Auth::id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => 'Employee Overtime Request',
            ]);
        } catch (\Throwable $e) {
            // do nothing so it will not affect other modules
        }
    }
}