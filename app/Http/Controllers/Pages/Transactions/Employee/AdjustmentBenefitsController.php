<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\EmployeeBenefitAdjustModel;
use App\Models\BenefitModel;
use App\Models\System\LogHistory;

class AdjustmentBenefitsController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view adjustment benefit')->only([
            'index',
            'list',
            'employeeList',
            'show',
        ]);

        $this->middleware('permission:create adjustment benefit')->only([
            'store',
        ]);

        $this->middleware('permission:update adjustment benefit')->only([
            'update',
        ]);

        $this->middleware('permission:delete adjustment benefit')->only([
            'destroy',
        ]);
    }

    public function index()
    {

        $benefits = BenefitModel::orderBy('id')->get();

        $this->logHistory('View Adjustment Benefit Page', 'View');

        return view('pages.transaction.employee.adjustment_benefits', compact('benefits'));
    }

    public function list(Request $request)
    {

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

        $this->logHistory('Load Adjustment Benefit List', 'View');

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

        $this->logHistory('Load Adjustment Benefit Employee Picker', 'View');

        return response()->json([
            'success' => true,
            'data'    => $rows
        ]);
    }

    public function show($id)
    {

        $row = EmployeeBenefitAdjustModel::with(['employee', 'benefit'])->findOrFail($id);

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

        $this->logHistory('View Adjustment Benefit Record', 'View');

        return response()->json([
            'success' => true,
            'data'    => [
                'id'            => $row->id,
                'benefitid'     => $row->benefitid,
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

        $this->logHistory('Create Adjustment Benefit Record', 'Create');

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit added successfully.',
            'data'    => $row
        ]);
    }

    public function update(Request $request, $id)
    {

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

        $this->logHistory('Update Adjustment Benefit Record', 'Update');

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit updated successfully.',
            'data'    => $row
        ]);
    }

    public function destroy($id)
    {

        $row = EmployeeBenefitAdjustModel::findOrFail($id);
        $row->delete();

        $this->logHistory('Delete Adjustment Benefit Record', 'Delete');

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit deleted successfully.'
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