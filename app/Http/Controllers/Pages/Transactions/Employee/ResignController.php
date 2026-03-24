<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EmResignedModel;
use App\Models\EmployeeRemarkModel;
use App\Models\System\LogHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResignController extends Controller
{
    public function __construct()
    {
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
        ]);
    }

    public function index(Request $request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            $validated = $request->validate([
                'date_from' => ['nullable', 'date'],
                'date_to'   => ['nullable', 'date'],
            ]);

            $rows = EmResignedModel::query()
                ->with([
                    'employee:id,ecode,fname,mname,lname,emremark',
                    'remark:id,title',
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
                ->map(function (EmResignedModel $row) {
                    $employee = $row->employee;

                    $employeeName = trim(
                        ($employee->lname ?? '') . ', ' .
                        ($employee->fname ?? '') .
                        (!empty($employee->mname) ? ' ' . $employee->mname : '')
                    );

                    return [
                        'id'             => (int) $row->id,
                        'employee_id'    => (int) $row->emid,
                        'employee_name'  => $employeeName,
                        'filing_date'    => optional($row->datefile)->format('Y-m-d'),
                        'reason'         => $row->reason ?? '',
                        'effective_date' => optional($row->dateeffect)->format('Y-m-d'),
                        'remarks'        => $row->remark?->title ?? '',
                        'remarks_id'     => $row->remarks,
                        'clearance'      => $row->clearance_label,
                        'clearance_id'   => $row->clearance,
                    ];
                })
                ->values();

            return response()->json([
                'status' => true,
                'data'   => $rows,
            ]);
        }

        return view('pages.transaction.employee.resign');
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search'        => ['nullable', 'string'],
            'branch_id'     => ['nullable', 'integer'],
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
            'data'   => [
                'employees'   => $employees,
                'branches'    => $branches,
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
            'data'   => $rows,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'    => ['required', 'integer', 'exists:employee,id'],
            'filing_date'    => ['required', 'date'],
            'reason'         => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date'],
            'remarks_id'     => ['nullable', 'integer', 'exists:emremark,id'],
            'clearance'      => ['nullable', 'in:1,2,3'],
        ]);

        $record = null;

        DB::transaction(function () use (&$record, $validated) {
            $record = EmResignedModel::create([
                'emid'       => (int) $validated['employee_id'],
                'datefile'   => $validated['filing_date'],
                'reason'     => $validated['reason'] ?? '',
                'dateeffect' => $validated['effective_date'] ?? null,
                'remarks'    => $validated['remarks_id'] ?? null,
                'clearance'  => isset($validated['clearance']) ? (int) $validated['clearance'] : null,
            ]);

            EmployeeModel::query()
                ->where('id', (int) $validated['employee_id'])
                ->update([
                    'emremark'        => $validated['remarks_id'] ?? null,
                    'dateregsign'     => $validated['filing_date'],
                    'reasonforresign' => $validated['reason'] ?? '',
                    'lastdaywork'     => $validated['effective_date'] ?? null,
                ]);

            $this->logHistory(
                'Create employee resign record: resign_id=' . $record->id . ', employee_id=' . $validated['employee_id'],
                'Create'
            );
        });

        return response()->json([
            'status'  => true,
            'message' => 'Record saved successfully.',
            'data'    => [
                'id' => $record->id,
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $row = EmResignedModel::query()
            ->with([
                'employee:id,ecode,fname,mname,lname,emremark',
                'remark:id,title',
            ])
            ->findOrFail((int) $id);

        $employee = $row->employee;

        $employeeName = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );

        return response()->json([
            'status' => true,
            'data'   => [
                'id'             => (int) $row->id,
                'employee_id'    => (int) $row->emid,
                'employee_name'  => $employeeName,
                'filing_date'    => optional($row->datefile)->format('Y-m-d'),
                'reason'         => $row->reason ?? '',
                'effective_date' => optional($row->dateeffect)->format('Y-m-d'),
                'remarks'        => $row->remark?->title ?? '',
                'remarks_id'     => $row->remarks,
                'clearance'      => $row->clearance_label,
                'clearance_id'   => $row->clearance,
            ],
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'    => ['required', 'integer', 'exists:employee,id'],
            'filing_date'    => ['required', 'date'],
            'reason'         => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date'],
            'remarks_id'     => ['nullable', 'integer', 'exists:emremark,id'],
            'clearance'      => ['nullable', 'in:1,2,3'],
        ]);

        DB::transaction(function () use ($validated, $id) {
            $record = EmResignedModel::query()->findOrFail((int) $id);
            $oldEmployeeId = (int) $record->emid;

            $record->update([
                'emid'       => (int) $validated['employee_id'],
                'datefile'   => $validated['filing_date'],
                'reason'     => $validated['reason'] ?? '',
                'dateeffect' => $validated['effective_date'] ?? null,
                'remarks'    => $validated['remarks_id'] ?? null,
                'clearance'  => isset($validated['clearance']) ? (int) $validated['clearance'] : null,
            ]);

            if ($oldEmployeeId !== (int) $validated['employee_id']) {
                EmployeeModel::query()
                    ->where('id', $oldEmployeeId)
                    ->update([
                        'emremark'        => null,
                        'dateregsign'     => null,
                        'reasonforresign' => null,
                        'lastdaywork'     => null,
                    ]);
            }

            EmployeeModel::query()
                ->where('id', (int) $validated['employee_id'])
                ->update([
                    'emremark'        => $validated['remarks_id'] ?? null,
                    'dateregsign'     => $validated['filing_date'],
                    'reasonforresign' => $validated['reason'] ?? '',
                    'lastdaywork'     => $validated['effective_date'] ?? null,
                ]);

            $this->logHistory(
                'Update employee resign record: resign_id=' . $record->id . ', employee_id=' . $validated['employee_id'],
                'Update'
            );
        });

        return response()->json([
            'status'  => true,
            'message' => 'Record updated successfully.',
        ]);
    }

    private function logHistory(string $activity, string $actionType): void
    {
        try {
            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => $activity,
                'logdate'    => now(),
                'actionType' => $actionType,
            ]);
        } catch (\Throwable $e) {
        }
    }
}