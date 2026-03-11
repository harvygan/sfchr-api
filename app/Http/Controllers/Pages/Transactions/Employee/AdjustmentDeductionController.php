<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmployeeDeductionAdjustModel;
use App\Models\EmployeeModel;
use App\Models\DeductionModel;

class AdjustmentDeductionController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('view adjustment deduction'), 403);

        $deductions = DeductionModel::orderBy('id')->get();

        return view('pages.transaction.employee.adjustment_deduction', compact('deductions'));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('view adjustment deduction'), 403);

        $validated = $request->validate([
            'month'  => 'nullable|integer|min:1|max:12',
            'year'   => 'nullable|integer',
            'period' => 'nullable|integer|in:1,2',
        ]);

        $query = EmployeeDeductionAdjustModel::with(['employee', 'deduction']);

        if (!empty($validated['month'])) {
            $query->where('mnth', (int) $validated['month']);
        }

        if (!empty($validated['year'])) {
            $query->where('yr', (int) $validated['year']);
        }

        if (!empty($validated['period'])) {
            $query->where('period', (int) $validated['period']);
        }

        $rows = $query->orderByDesc('yr')
            ->orderByDesc('mnth')
            ->orderBy('period')
            ->orderBy('id')
            ->get()
            ->map(function ($row) {
                $employeeName = '';

                if ($row->employee) {
                    $employeeName = trim(
                        ($row->employee->lname ?? '') . ', ' .
                        ($row->employee->fname ?? '') .
                        (!empty($row->employee->mname)
                            ? ' ' . strtoupper(substr($row->employee->mname, 0, 1)) . '.'
                            : '')
                    );
                }

                return [
                    'id'             => $row->id,
                    'deducid'        => $row->deducid,
                    'emid'           => $row->emid,
                    'amt'            => $row->amt,
                    'period'         => $row->period,
                    'mnth'           => $row->mnth,
                    'yr'             => $row->yr,
                    'employee_name'  => $employeeName,
                    'deduction_name' => $row->deduction->deduction ?? $row->deduction->name ?? $row->deduction->deducname ?? '',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows
        ]);
    }

    public function employeeList()
    {
        abort_unless(auth()->user()?->can('view adjustment deduction'), 403);

        $employees = EmployeeModel::query()
            ->select('id', 'fname', 'mname', 'lname')
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get()
            ->map(function ($emp) {
                $middleInitial = '';

                if (!empty($emp->mname)) {
                    $middleInitial = ' ' . strtoupper(substr($emp->mname, 0, 1)) . '.';
                }

                $fullname = trim(($emp->lname ?? '') . ', ' . ($emp->fname ?? '') . $middleInitial);

                return [
                    'id'       => $emp->id,
                    'fullname' => $fullname,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $employees
        ]);
    }

    public function show($id)
    {
        abort_unless(auth()->user()?->can('view adjustment deduction'), 403);

        $row = EmployeeDeductionAdjustModel::findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'      => $row->id,
                'deducid' => $row->deducid,
                'emid'    => $row->emid,
                'amt'     => $row->amt,
                'period'  => $row->period,
                'mnth'    => $row->mnth,
                'yr'      => $row->yr,
            ]
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()?->can('create adjustment deduction'), 403);

        $validated = $request->validate([
            'deducid' => 'required|integer|exists:deduction,id',
            'emid'    => 'required|integer|exists:employee,id',
            'amt'     => 'required|numeric|min:0.01',
            'period'  => 'required|in:1,2',
            'mnth'    => 'required|integer|min:1|max:12',
            'yr'      => 'required|integer|min:2000|max:2100',
        ]);

        $row = EmployeeDeductionAdjustModel::create([
            'deducid' => $validated['deducid'],
            'emid'    => $validated['emid'],
            'amt'     => $validated['amt'],
            'period'  => $validated['period'],
            'mnth'    => $validated['mnth'],
            'yr'      => $validated['yr'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction added successfully.',
            'data'    => $row
        ]);
    }

    public function update(Request $request, $id)
    {
        abort_unless(auth()->user()?->can('update adjustment deduction'), 403);

        $validated = $request->validate([
            'deducid' => 'required|integer|exists:deduction,id',
            'emid'    => 'required|integer|exists:employee,id',
            'amt'     => 'required|numeric|min:0.01',
            'period'  => 'required|in:1,2',
            'mnth'    => 'required|integer|min:1|max:12',
            'yr'      => 'required|integer|min:2000|max:2100',
        ]);

        $row = EmployeeDeductionAdjustModel::findOrFail($id);

        $row->update([
            'deducid' => $validated['deducid'],
            'emid'    => $validated['emid'],
            'amt'     => $validated['amt'],
            'period'  => $validated['period'],
            'mnth'    => $validated['mnth'],
            'yr'      => $validated['yr'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction updated successfully.',
            'data'    => $row
        ]);
    }

    public function destroy($id)
    {
        abort_unless(auth()->user()?->can('delete adjustment deduction'), 403);

        $row = EmployeeDeductionAdjustModel::findOrFail($id);
        $row->delete();

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction deleted successfully.'
        ]);
    }
}