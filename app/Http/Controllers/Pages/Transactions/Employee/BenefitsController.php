<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\EmployeeModel;
use App\Models\BenefitScheduleModel;
use App\Models\EmployeeBenefitModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;

class BenefitsController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('view employee benefits'), 403);

        return view('pages.transaction.employee.benefits');
    }

    public function branches(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee benefits'), 403);

        $branches = ComBranch::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'status' => true,
            'data'   => $branches,
        ]);
    }

    public function departments(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee benefits'), 403);

        $branchId = (int) $request->get('branch_id', 0);

        $query = DepartmentModel::query()
            ->orderBy('name');

        // important: department table uses combranch
        if ($branchId > 0) {
            $query->where('combranch', $branchId);
        }

        $departments = $query->get(['id', 'name']);

        return response()->json([
            'status' => true,
            'data'   => $departments,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view employee benefits'), 403);

        $validated = $request->validate([
            'branch_id'     => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'period'        => 'required|integer|in:1,2,3',
        ]);

        $period       = (int) $validated['period'];
        $branchId     = (int) ($validated['branch_id'] ?? 0);
        $departmentId = (int) ($validated['department_id'] ?? 0);

        // scheduled benefit headers
        $scheduledBenefits = BenefitScheduleModel::query()
            ->with('benefit:id,code,name')
            ->where('schedtype', $period)
            ->orderBy('id')
            ->get(['id', 'beneid', 'schedtype', 'benshare']);

        $headers = $scheduledBenefits
            ->filter(fn ($row) => $row->benefit)
            ->map(function ($row) {
                return [
                    'id'       => (int) $row->beneid,
                    'code'     => $row->benefit->code,
                    'name'     => $row->benefit->name,
                    'benshare' => (int) ($row->benshare ?? 100),
                ];
            })
            ->values();

        $benefitIds = $headers->pluck('id')->all();

        // employee rows
        $employeeQuery = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname', 'branch', 'dept')
            ->orderBy('lname')
            ->orderBy('fname');

        if ($branchId > 0) {
            $employeeQuery->where('branch', $branchId);
        }

        if ($departmentId > 0) {
            $employeeQuery->where('dept', $departmentId);
        }

        $employees = $employeeQuery->get();

        // current employee benefit values
        $benefitRows = EmployeeBenefitModel::query()
            ->when(!empty($benefitIds), fn ($q) => $q->whereIn('benefitid', $benefitIds))
            ->when($employees->isNotEmpty(), fn ($q) => $q->whereIn('emid', $employees->pluck('id')->all()))
            ->get(['emid', 'benefitid', 'amt'])
            ->groupBy('emid');

        $rows = $employees->map(function ($emp) use ($headers, $benefitRows) {
            $empBenefits = $benefitRows->get($emp->id, collect());

            $keyedBenefits = [];
            $total = 0;

            foreach ($headers as $header) {
                $record = $empBenefits->firstWhere('benefitid', $header['id']);
                $amount = (float) ($record->amt ?? 0);

                $keyedBenefits[$header['id']] = $amount;
                $total += $amount;
            }

            return [
                'id'       => (int) $emp->id,
                'ecode'    => $emp->ecode,
                'name'     => $this->formatEmployeeName($emp),
                'benefits' => $keyedBenefits,
                'total'    => round($total, 2),
            ];
        })->values();

        return response()->json([
            'status' => true,
            'data'   => [
                'headers' => $headers,
                'rows'    => $rows,
            ],
        ]);
    }

    public function saveCell(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update employee benefits'), 403);

        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employee,id',
            'benefit_id'  => 'required|integer|exists:benefit,id',
            'amount'      => 'required|numeric|min:0',
            'period'      => 'required|integer|in:1,2,3',
        ]);

        $employeeId = (int) $validated['employee_id'];
        $benefitId  = (int) $validated['benefit_id'];
        $amount     = round((float) $validated['amount'], 2);
        $period     = (int) $validated['period'];

        // make sure the benefit belongs to selected schedule period
        $isScheduled = BenefitScheduleModel::query()
            ->where('schedtype', $period)
            ->where('beneid', $benefitId)
            ->exists();

        if (!$isScheduled) {
            return response()->json([
                'status'  => false,
                'message' => 'This benefit is not scheduled for the selected payroll period.',
            ], 422);
        }

        // save or delete if zero
        if ($amount <= 0) {
            EmployeeBenefitModel::query()
                ->where('emid', $employeeId)
                ->where('benefitid', $benefitId)
                ->delete();
        } else {
            EmployeeBenefitModel::updateOrCreate(
                [
                    'emid'      => $employeeId,
                    'benefitid' => $benefitId,
                ],
                [
                    'amt' => $amount,
                ]
            );
        }

        // recompute total only for selected period scheduled headers
        $scheduledBenefitIds = BenefitScheduleModel::query()
            ->where('schedtype', $period)
            ->pluck('beneid');

        $rowTotal = EmployeeBenefitModel::query()
            ->where('emid', $employeeId)
            ->whereIn('benefitid', $scheduledBenefitIds)
            ->sum('amt');

        return response()->json([
            'status'  => true,
            'message' => 'Benefit amount saved successfully.',
            'data'    => [
                'row_total' => round((float) $rowTotal, 2),
            ],
        ]);
    }

    private function formatEmployeeName($employee): string
    {
        $lname = trim((string) $employee->lname);
        $fname = trim((string) $employee->fname);
        $mname = trim((string) $employee->mname);

        $full = $lname;

        if ($fname !== '') {
            $full .= ', ' . $fname;
        }

        if ($mname !== '' && strtoupper($mname) !== 'NA') {
            $full .= ' ' . $mname;
        }

        return trim(preg_replace('/\s+/', ' ', $full));
    }
}