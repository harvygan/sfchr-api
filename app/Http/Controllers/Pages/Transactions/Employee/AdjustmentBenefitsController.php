<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\EmployeeModel;
use App\Models\BenefitModel;

class AdjustmentBenefitsController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('view adjustment benefit'), 403);

        $benefits = BenefitModel::orderBy('id')->get();

        return view('pages.transaction.employee.adjustment_benefits', compact('benefits'));
    }

    public function list(Request $request)
    {
        abort_unless(auth()->user()?->can('view adjustment benefit'), 403);

        $validated = $request->validate([
            'month'  => 'nullable|integer|min:1|max:12',
            'year'   => 'nullable|integer',
            'period' => 'nullable|integer|in:1,2',
        ]);

        $query = EmployeeBenefitAdjustModel::with(['employee', 'benefit']);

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
                    'id'            => $row->id,
                    'benefitid'     => $row->benefitid,
                    'emid'          => $row->emid,
                    'amt'           => $row->amt,
                    'period'        => $row->period,
                    'mnth'          => $row->mnth,
                    'yr'            => $row->yr,
                    'employee_name' => $employeeName,
                    'benefit_name'  => $row->benefit->benefit ?? $row->benefit->name ?? $row->benefit->bname ?? '',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows
        ]);
    }

    public function employeeList()
    {
        abort_unless(auth()->user()?->can('view adjustment benefit'), 403);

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

                $fullname = trim($emp->lname . ', ' . $emp->fname . $middleInitial);

                return [
                    'id' => $emp->id,
                    'fullname' => $fullname,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $employees
        ]);
    }

    public function show($id)
    {
        abort_unless(auth()->user()?->can('view adjustment benefit'), 403);

        $row = EmployeeBenefitAdjustModel::with(['employee', 'benefit'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'        => $row->id,
                'benefitid' => $row->benefitid,
                'emid'      => $row->emid,
                'amt'       => $row->amt,
                'period'    => $row->period,
                'mnth'      => $row->mnth,
                'yr'        => $row->yr,
            ]
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()?->can('create adjustment benefit'), 403);

        $validated = $request->validate([
            'benefitid' => 'required|integer|exists:benefit,id',
            'emid'      => 'required|integer|exists:employee,id',
            'amt'       => 'required|numeric|min:0.01',
            'period'    => 'required|in:1,2',
            'mnth'      => 'required|integer|min:1|max:12',
            'yr'        => 'required|integer|min:2000|max:2100',
        ]);

        $row = EmployeeBenefitAdjustModel::create([
            'benefitid' => $validated['benefitid'],
            'emid'      => $validated['emid'],
            'amt'       => $validated['amt'],
            'period'    => $validated['period'],
            'mnth'      => $validated['mnth'],
            'yr'        => $validated['yr'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit added successfully.',
            'data'    => $row
        ]);
    }

    public function update(Request $request, $id)
    {
        abort_unless(auth()->user()?->can('update adjustment benefit'), 403);

        $validated = $request->validate([
            'benefitid' => 'required|integer|exists:benefit,id',
            'emid'      => 'required|integer|exists:employee,id',
            'amt'       => 'required|numeric|min:0.01',
            'period'    => 'required|in:1,2',
            'mnth'      => 'required|integer|min:1|max:12',
            'yr'        => 'required|integer|min:2000|max:2100',
        ]);

        $row = EmployeeBenefitAdjustModel::findOrFail($id);

        $row->update([
            'benefitid' => $validated['benefitid'],
            'emid'      => $validated['emid'],
            'amt'       => $validated['amt'],
            'period'    => $validated['period'],
            'mnth'      => $validated['mnth'],
            'yr'        => $validated['yr'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit updated successfully.',
            'data'    => $row
        ]);
    }

    public function destroy($id)
    {
        abort_unless(auth()->user()?->can('delete adjustment benefit'), 403);

        $row = EmployeeBenefitAdjustModel::findOrFail($id);
        $row->delete();

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit deleted successfully.'
        ]);
    }
}