<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberObligatoryDeduction extends Controller
{
    private const MODULE_KEY = 'obligatory_deduction';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:transother oblideduc')->only([
            'index',
            'deductions',
            'load',
            'employees',
        ]);

        $this->middleware('permission:transother oblideduc upd')->only([
            'save',
        ]);

        $this->middleware('permission:transother oblideduc del')->only([
            'destroy',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed member obligatory deduction page for managing employee deduction assignments.'
        );

        return view('pages.transaction.obligatory_deduction');
    }

    public function deductions(): JsonResponse
    {
        $data = DB::table('deduction')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deduction_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string'],
        ]);

        $deductionId = $validated['deduction_id'] ?? null;
        $search = trim((string) ($validated['search'] ?? ''));

        if (empty($deductionId)) {
            return response()->json([
                'status' => true,
                'data' => [],
            ]);
        }

        $data = DB::table('deducmember as dm')
            ->join('employee as em', 'em.id', '=', 'dm.employee')
            ->where('dm.deducid', (int) $deductionId)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('em.lname', 'like', "%{$search}%")
                        ->orWhere('em.fname', 'like', "%{$search}%")
                        ->orWhere('em.mname', 'like', "%{$search}%")
                        ->orWhere('em.ecode', 'like', "%{$search}%");
                });
            })
            ->select([
                'dm.id as deducmember_id',
                'em.id as employee_id',
                DB::raw("TRIM(CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, ''))) as name"),
            ])
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $data,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deduction_id' => ['required', 'integer'],
            'search' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $deductionId = (int) $validated['deduction_id'];
        $search = trim((string) ($validated['search'] ?? ''));
        $branchId = $validated['branch_id'] ?? null;
        $departmentId = $validated['department_id'] ?? null;

        $query = DB::table('employee as em')
            ->leftJoin('combranch as br', 'br.id', '=', 'em.branch')
            ->leftJoin('comoffice as dep', 'dep.id', '=', 'em.dept')
            ->leftJoin('deducmember as dm', function ($join) use ($deductionId) {
                $join->on('dm.employee', '=', 'em.id')
                    ->where('dm.deducid', '=', $deductionId);
            })
            ->whereNull('dm.id')
            ->when(! empty($branchId), function ($query) use ($branchId) {
                $query->where('em.branch', (int) $branchId);
            })
            ->when(! empty($departmentId), function ($query) use ($departmentId) {
                $query->where('em.dept', (int) $departmentId);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('em.lname', 'like', "%{$search}%")
                        ->orWhere('em.fname', 'like', "%{$search}%")
                        ->orWhere('em.mname', 'like', "%{$search}%")
                        ->orWhere('em.ecode', 'like', "%{$search}%");
                });
            })
            ->select([
                'em.id',
                'em.ecode as code',
                DB::raw("TRIM(CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, ''))) as name"),
                'br.id as branch_id',
                'br.name as branch_name',
                'dep.id as department_id',
                'dep.name as department_name',
            ])
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname');

        $employees = $query->limit(500)->get();

        $branches = DB::table('combranch')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $departments = DB::table('comoffice')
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

    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'member_id' => ['required', 'integer', 'exists:employee,id'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
        ]);

        $memberId = (int) $validated['member_id'];
        $deductionId = (int) $validated['deduction_id'];

        try {
            $exists = DB::table('deducmember')
                ->where('employee', $memberId)
                ->where('deducid', $deductionId)
                ->exists();

            if ($exists) {
                return response()->json([
                    'status' => false,
                    'message' => 'Employee is already assigned to this deduction.',
                ], 422);
            }

            DB::table('deducmember')->insert([
                'deducid' => $deductionId,
                'employee' => $memberId,
            ]);

            $assignment = $this->getAssignmentDetails($memberId, $deductionId);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Added obligatory deduction assignment: %s.',
                    $this->describeAssignment($assignment)
                ),
                employeeId: $memberId
            );

            return response()->json([
                'status' => true,
                'message' => 'Employee added successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to save: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:deducmember,id'],
        ]);

        $assignment = DB::table('deducmember as dm')
            ->join('deduction as dd', 'dd.id', '=', 'dm.deducid')
            ->join('employee as em', 'em.id', '=', 'dm.employee')
            ->where('dm.id', (int) $validated['id'])
            ->select([
                'dm.id',
                'dm.employee as employee_id',
                'dm.deducid as deduction_id',
                'dd.code as deduction_code',
                'dd.name as deduction_name',
                'em.ecode as employee_code',
                DB::raw("TRIM(CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, ''))) as employee_name"),
            ])
            ->first();

        try {
            DB::table('deducmember')
                ->where('id', (int) $validated['id'])
                ->delete();

            if ($assignment) {
                $this->logActivity(
                    actionKey: 'delete',
                    activity: sprintf(
                        'Removed obligatory deduction assignment: %s.',
                        $this->describeAssignment($assignment)
                    ),
                    employeeId: (int) $assignment->employee_id
                );
            }

            return response()->json([
                'status' => true,
                'message' => 'Record deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to delete: ' . $e->getMessage(),
            ], 500);
        }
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
        } catch (\Throwable) {
            // Keep logging non-blocking so obligatory deduction actions still work.
        }
    }

    private function getAssignmentDetails(int $memberId, int $deductionId): ?object
    {
        return DB::table('employee as em')
            ->crossJoin('deduction as dd')
            ->where('em.id', $memberId)
            ->where('dd.id', $deductionId)
            ->select([
                DB::raw((string) $memberId . ' as employee_id'),
                DB::raw((string) $deductionId . ' as deduction_id'),
                'dd.code as deduction_code',
                'dd.name as deduction_name',
                'em.ecode as employee_code',
                DB::raw("TRIM(CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, ''))) as employee_name"),
            ])
            ->first();
    }

    private function describeAssignment(?object $assignment): string
    {
        if ($assignment === null) {
            return 'employee=Unknown, deduction=Unknown';
        }

        return sprintf(
            'employee=id=%d, ecode=%s, name=%s; deduction=id=%d, code=%s, name=%s',
            (int) $assignment->employee_id,
            $this->formatAuditValue($assignment->employee_code ?? 'Unknown'),
            $this->formatAuditValue($assignment->employee_name ?? 'Unknown'),
            (int) $assignment->deduction_id,
            $this->formatAuditValue($assignment->deduction_code ?? 'Unknown'),
            $this->formatAuditValue($assignment->deduction_name ?? 'Unknown')
        );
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
