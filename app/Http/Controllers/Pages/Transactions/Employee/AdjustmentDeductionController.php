<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\EmployeeDeductionAdjustModel;
use App\Models\DeductionModel;
use App\Models\System\LogHistory;

class AdjustmentDeductionController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view adjustment deduction')->only([
            'index',
            'list',
            'employeeList',
            'show',
        ]);

        $this->middleware('permission:create adjustment deduction')->only([
            'store',
        ]);

        $this->middleware('permission:update adjustment deduction')->only([
            'update',
        ]);

        $this->middleware('permission:delete adjustment deduction')->only([
            'destroy',
        ]);
    }

    public function index()
    {

        $deductions = DeductionModel::orderBy('id')->get();

        $this->logHistory('View Adjustment Deduction Page', 'View');

        return view('pages.transaction.employee.adjustment_deduction', compact('deductions'));
    }

    public function list(Request $request)
    {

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

        $this->logHistory('Load Adjustment Deduction List', 'View');

        return response()->json([
            'success' => true,
            'data'    => $rows
        ]);
    }

    public function employeeList(Request $request)
    {

        $branch = $request->branch_id;
        $dept   = $request->department_id;

        $rows = DB::table('employee as e')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->selectRaw("
                e.id,
                e.ecode as code,
                e.branch as branch_id,
                e.dept as department_id,
                TRIM(CONCAT(COALESCE(e.lname,''), ', ', COALESCE(e.fname,''), IFNULL(CONCAT(' ', e.mname), ''))) as employee_name,
                p.title as designation,
                d.name as department,
                b.name as branch
            ")
            ->when($branch, fn ($q) => $q->where('e.branch', $branch))
            ->when($dept, fn ($q) => $q->where('e.dept', $dept))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->limit(2000)
            ->get();

        $this->logHistory('Load Adjustment Deduction Employee Picker', 'View');

        return response()->json([
            'success' => true,
            'data'    => $rows
        ]);
    }

    public function show($id)
    {

        $row = EmployeeDeductionAdjustModel::with(['employee', 'deduction'])->findOrFail($id);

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

        $this->logHistory('View Adjustment Deduction Record', 'View');

        return response()->json([
            'success' => true,
            'data'    => [
                'id'            => $row->id,
                'deducid'       => $row->deducid,
                'emid'          => $row->emid,
                'amt'           => $row->amt,
                'period'        => $row->period,
                'mnth'          => $row->mnth,
                'yr'            => $row->yr,
                'employee_name' => $employeeName,
            ]
        ]);
    }

    public function store(Request $request)
    {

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

        $this->logHistory('Create Adjustment Deduction Record', 'Create');

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction added successfully.',
            'data'    => $row
        ]);
    }

    public function update(Request $request, $id)
    {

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

        $this->logHistory('Update Adjustment Deduction Record', 'Update');

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction updated successfully.',
            'data'    => $row
        ]);
    }

    public function destroy($id)
    {

        $row = EmployeeDeductionAdjustModel::findOrFail($id);
        $row->delete();

        $this->logHistory('Delete Adjustment Deduction Record', 'Delete');

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction deleted successfully.'
        ]);
    }

    private function logHistory(string $activity, string $actionType = 'View'): void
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