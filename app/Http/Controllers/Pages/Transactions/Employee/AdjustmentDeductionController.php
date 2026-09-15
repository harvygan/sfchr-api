<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\DeductionModel;
use App\Models\EmployeeDeductionAdjustModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdjustmentDeductionController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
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

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed adjustment deduction page.'
        );

        return view('pages.transaction.employee.adjustment_deduction', compact('deductions'));
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month'  => 'nullable|integer|min:1|max:12',
            'year'   => 'nullable|integer',
            'schedule_type' => 'nullable|string|in:regular,weekly',
            'period' => 'nullable|integer',
        ]);

        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');
        $displayPeriod = filled($validated['period'] ?? null)
            ? (int) $validated['period']
            : null;
        [, , $storagePeriod] = $this->normalizePeriodSelection($scheduleType, $displayPeriod);

        $query = EmployeeDeductionAdjustModel::with(['employee', 'deduction']);

        if (!empty($validated['month'])) {
            $query->where('mnth', (int) $validated['month']);
        }

        if (!empty($validated['year'])) {
            $query->where('yr', (int) $validated['year']);
        }

        if ($storagePeriod !== null) {
            $query->where('period', $storagePeriod);
        } elseif ($scheduleType === 'weekly') {
            $query->whereBetween('period', [4, 8]);
        } else {
            $query->whereBetween('period', [1, 3]);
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
                            ? ' ' . strtoupper(substr((string) $row->employee->mname, 0, 1)) . '.'
                            : '')
                    );
                }

                return [
                    'id'             => $row->id,
                    'deducid'        => $row->deducid,
                    'emid'           => $row->emid,
                    'amt'            => $row->amt,
                    'period'         => $row->period,
                    'post_period'    => $this->displayPeriod((int) $row->period),
                    'schedule_type'  => $this->scheduleTypeForPeriod((int) $row->period),
                    'mnth'           => $row->mnth,
                    'yr'             => $row->yr,
                    'employee_name'  => $employeeName,
                    'deduction_name' => $row->deduction->deduction ?? $row->deduction->name ?? $row->deduction->deducname ?? '',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function employeeList(Request $request): JsonResponse
    {
        $branch = $request->branch_id;
        $dept = $request->department_id;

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

        return response()->json([
            'success' => true,
            'data'    => $rows,
        ]);
    }

    public function show($id): JsonResponse
    {
        $row = EmployeeDeductionAdjustModel::with(['employee', 'deduction'])->findOrFail($id);

        $employeeName = '';
        if ($row->employee) {
            $employeeName = trim(
                ($row->employee->lname ?? '') . ', ' .
                ($row->employee->fname ?? '') .
                (!empty($row->employee->mname)
                    ? ' ' . strtoupper(substr((string) $row->employee->mname, 0, 1)) . '.'
                    : '')
            );
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'            => $row->id,
                'deducid'       => $row->deducid,
                'emid'          => $row->emid,
                'amt'           => $row->amt,
                'period'        => $row->period,
                'post_period'   => $this->displayPeriod((int) $row->period),
                'schedule_type' => $this->scheduleTypeForPeriod((int) $row->period),
                'mnth'          => $row->mnth,
                'yr'            => $row->yr,
                'employee_name' => $employeeName,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deducid' => 'required|integer|exists:deduction,id',
            'emid'    => 'required|integer|exists:employee,id',
            'amt'     => 'required|numeric|min:0.01',
            'schedule_type' => 'nullable|string|in:regular,weekly',
            'period'  => 'required|integer',
            'mnth'    => 'required|integer|min:1|max:12',
            'yr'      => 'required|integer|min:2000|max:2100',
        ]);

        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');
        [, , $storagePeriod] = $this->normalizePeriodSelection(
            $scheduleType,
            (int) $validated['period']
        );

        $row = EmployeeDeductionAdjustModel::create([
            'deducid' => $validated['deducid'],
            'emid'    => $validated['emid'],
            'amt'     => $validated['amt'],
            'period'  => $storagePeriod,
            'mnth'    => $validated['mnth'],
            'yr'      => $validated['yr'],
        ]);

        $row->load(['employee', 'deduction']);

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created adjustment deduction: id=%d, employee=%s, deduction=%s, amount=%s, period=%s, month_year=%s.',
                $row->id,
                $this->employeeAuditLabel($row->employee, (int) $row->emid),
                $this->deductionAuditLabel($row->deduction, (int) $row->deducid),
                $this->formatAmount((float) $row->amt),
                $this->periodLabel((int) $row->period),
                $this->monthYearLabel((int) $row->mnth, (int) $row->yr)
            ),
            employeeId: (int) $row->emid
        );

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction added successfully.',
            'data'    => $row,
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'deducid' => 'required|integer|exists:deduction,id',
            'emid'    => 'required|integer|exists:employee,id',
            'amt'     => 'required|numeric|min:0.01',
            'schedule_type' => 'nullable|string|in:regular,weekly',
            'period'  => 'required|integer',
            'mnth'    => 'required|integer|min:1|max:12',
            'yr'      => 'required|integer|min:2000|max:2100',
        ]);

        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');
        [, , $storagePeriod] = $this->normalizePeriodSelection(
            $scheduleType,
            (int) $validated['period']
        );

        $row = EmployeeDeductionAdjustModel::with(['employee', 'deduction'])->findOrFail($id);

        $oldEmployeeId = (int) $row->emid;
        $oldEmployeeLabel = $this->employeeAuditLabel($row->employee, $oldEmployeeId);
        $oldDeductionLabel = $this->deductionAuditLabel($row->deduction, (int) $row->deducid);
        $oldAmount = $this->formatAmount((float) $row->amt);
        $oldPeriod = $this->periodLabel((int) $row->period);
        $oldMonthYear = $this->monthYearLabel((int) $row->mnth, (int) $row->yr);

        $row->update([
            'deducid' => $validated['deducid'],
            'emid'    => $validated['emid'],
            'amt'     => $validated['amt'],
            'period'  => $storagePeriod,
            'mnth'    => $validated['mnth'],
            'yr'      => $validated['yr'],
        ]);

        $row->load(['employee', 'deduction']);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated adjustment deduction: id=%d, employee=%s -> %s, deduction=%s -> %s, amount=%s -> %s, period=%s -> %s, month_year=%s -> %s.',
                $row->id,
                $oldEmployeeLabel,
                $this->employeeAuditLabel($row->employee, (int) $row->emid),
                $oldDeductionLabel,
                $this->deductionAuditLabel($row->deduction, (int) $row->deducid),
                $oldAmount,
                $this->formatAmount((float) $row->amt),
                $oldPeriod,
                $this->periodLabel((int) $row->period),
                $oldMonthYear,
                $this->monthYearLabel((int) $row->mnth, (int) $row->yr)
            ),
            employeeId: (int) $row->emid
        );

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction updated successfully.',
            'data'    => $row,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $row = EmployeeDeductionAdjustModel::with(['employee', 'deduction'])->findOrFail($id);

        $rowId = (int) $row->id;
        $employeeId = (int) $row->emid;
        $employeeLabel = $this->employeeAuditLabel($row->employee, $employeeId);
        $deductionLabel = $this->deductionAuditLabel($row->deduction, (int) $row->deducid);
        $amount = $this->formatAmount((float) $row->amt);
        $period = $this->periodLabel((int) $row->period);
        $monthYear = $this->monthYearLabel((int) $row->mnth, (int) $row->yr);

        $row->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted adjustment deduction: id=%d, employee=%s, deduction=%s, amount=%s, period=%s, month_year=%s.',
                $rowId,
                $employeeLabel,
                $deductionLabel,
                $amount,
                $period,
                $monthYear
            ),
            employeeId: $employeeId
        );

        return response()->json([
            'success' => true,
            'message' => 'Adjustment deduction deleted successfully.',
        ]);
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: 'adjustment_deduction',
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // keep silent to preserve existing controller behavior
        }
    }

    private function employeeAuditLabel($employee, int $employeeId): string
    {
        if (!$employee) {
            return sprintf('id=%d, name=Unknown', $employeeId);
        }

        return sprintf(
            'id=%d, name=%s',
            $employeeId,
            $this->formatEmployeeName($employee)
        );
    }

    private function deductionAuditLabel($deduction, int $deductionId): string
    {
        $deductionName = $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Unknown';

        return sprintf(
            'id=%d, name=%s',
            $deductionId,
            $deductionName
        );
    }

    private function formatEmployeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname)
                ? ' ' . strtoupper(substr((string) $employee->mname, 0, 1)) . '.'
                : '')
        );
    }

    private function normalizePeriodSelection(string $scheduleType, ?int $displayPeriod): array
    {
        if ($displayPeriod === null) {
            return [$scheduleType, null, null];
        }

        if ($scheduleType === 'regular' && in_array($displayPeriod, [1, 2, 3], true)) {
            return [$scheduleType, $displayPeriod, $displayPeriod];
        }

        if ($scheduleType === 'weekly' && in_array($displayPeriod, [1, 2, 3, 4, 5], true)) {
            return [$scheduleType, $displayPeriod, $displayPeriod + 3];
        }

        abort(422, 'Invalid payroll period for the selected payroll type.');
    }

    private function scheduleTypeForPeriod(int $storagePeriod): string
    {
        return $storagePeriod >= 4 && $storagePeriod <= 8 ? 'weekly' : 'regular';
    }

    private function displayPeriod(int $storagePeriod): int
    {
        return $this->scheduleTypeForPeriod($storagePeriod) === 'weekly'
            ? $storagePeriod - 3
            : $storagePeriod;
    }

    private function periodLabel(int $period): string
    {
        if ($this->scheduleTypeForPeriod($period) === 'weekly') {
            return match ($period - 3) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown',
            };
        }

        return match ($period) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            default => 'Unknown',
        };
    }

    private function monthYearLabel(int $month, int $year): string
    {
        return date('F Y', strtotime(sprintf('%04d-%02d-01', $year, $month)));
    }

    private function formatAmount(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
