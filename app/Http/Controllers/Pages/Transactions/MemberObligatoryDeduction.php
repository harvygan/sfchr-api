<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MemberObligatoryDeduction extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('transother oblideduc'), 403);

        return view('pages.transaction.obligatory_deduction');
    }

    public function deductions(): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother oblideduc'), 403);

        $data = DB::table('deduction')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data'   => $data,
        ]);
    }

    public function load(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother oblideduc'), 403);

        $validated = $request->validate([
            'deduction_id' => ['nullable', 'integer'],
            'search'       => ['nullable', 'string'],
        ]);

        $deductionId = $validated['deduction_id'] ?? null;
        $search      = trim((string) ($validated['search'] ?? ''));

        if (empty($deductionId)) {
            return response()->json([
                'status' => true,
                'data'   => [],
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
            'data'   => $data,
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother oblideduc'), 403);

        $validated = $request->validate([
            'deduction_id'   => ['required', 'integer'],
            'search'         => ['nullable', 'string'],
            'branch_id'      => ['nullable', 'integer'],
            'department_id'  => ['nullable', 'integer'],
        ]);

        $deductionId  = (int) $validated['deduction_id'];
        $search       = trim((string) ($validated['search'] ?? ''));
        $branchId     = $validated['branch_id'] ?? null;
        $departmentId = $validated['department_id'] ?? null;

        $query = DB::table('employee as em')
            ->leftJoin('combranch as br', 'br.id', '=', 'em.branch')
            ->leftJoin('comoffice as dep', 'dep.id', '=', 'em.dept')
            ->leftJoin('deducmember as dm', function ($join) use ($deductionId) {
                $join->on('dm.employee', '=', 'em.id')
                    ->where('dm.deducid', '=', $deductionId);
            })
            ->whereNull('dm.id')
            ->when(!empty($branchId), function ($query) use ($branchId) {
                $query->where('em.branch', (int) $branchId);
            })
            ->when(!empty($departmentId), function ($query) use ($departmentId) {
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
            'data'   => [
                'employees'   => $employees,
                'branches'    => $branches,
                'departments' => $departments,
            ],
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother oblideduc upd'), 403);

        $validated = $request->validate([
            'member_id'    => ['required', 'integer', 'exists:employee,id'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
        ]);

        $memberId    = (int) $validated['member_id'];
        $deductionId = (int) $validated['deduction_id'];

        try {
            $exists = DB::table('deducmember')
                ->where('employee', $memberId)
                ->where('deducid', $deductionId)
                ->exists();

            if ($exists) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Employee is already assigned to this deduction.',
                ], 422);
            }

            DB::table('deducmember')->insert([
                'deducid'  => $deductionId,
                'employee' => $memberId,
            ]);

            return response()->json([
                'status'  => true,
                'message' => 'Employee added successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Failed to save: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('transother oblideduc upd'), 403);

        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:deducmember,id'],
        ]);

        try {
            DB::table('deducmember')
                ->where('id', (int) $validated['id'])
                ->delete();

            return response()->json([
                'status'  => true,
                'message' => 'Record deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Failed to delete: ' . $e->getMessage(),
            ], 500);
        }
    }
}