<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\EmployeeBenefitAdjustModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdjustmentBenefitsController extends Controller
{
    private const MODULE_KEY = 'adjustment_benefit';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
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

    public function index(): View
    {
        $benefits = BenefitModel::orderBy('id')->get();

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed employee adjustment benefits page.'
        );

        return view('pages.transaction.employee.adjustment_benefits', compact('benefits'));
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer',
            'schedule_type' => 'nullable|string|in:regular,weekly',
            'period' => 'nullable|integer',
        ]);

        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');
        $displayPeriod = filled($validated['period'] ?? null)
            ? (int) $validated['period']
            : null;
        [, , $storagePeriod] = $this->normalizePeriodSelection($scheduleType, $displayPeriod);

        $query = EmployeeBenefitAdjustModel::with(['employee', 'benefit']);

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
                            ? ' ' . strtoupper(substr($row->employee->mname, 0, 1)) . '.'
                            : '')
                    );
                }

                return [
                    'id' => $row->id,
                    'benefitid' => $row->benefitid,
                    'emid' => $row->emid,
                    'amt' => $row->amt,
                    'period' => $row->period,
                    'post_period' => $this->displayPeriod((int) $row->period),
                    'schedule_type' => $this->scheduleTypeForPeriod((int) $row->period),
                    'mnth' => $row->mnth,
                    'yr' => $row->yr,
                    'employee_name' => $employeeName,
                    'benefit_name' => $row->benefit->benefit ?? $row->benefit->name ?? $row->benefit->bname ?? '',
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $rows,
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
            'data' => $rows,
        ]);
    }

    public function show($id): JsonResponse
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

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $row->id,
                'benefitid' => $row->benefitid,
                'emid' => $row->emid,
                'amt' => $row->amt,
                'period' => $row->period,
                'post_period' => $this->displayPeriod((int) $row->period),
                'schedule_type' => $this->scheduleTypeForPeriod((int) $row->period),
                'mnth' => $row->mnth,
                'yr' => $row->yr,
                'employee_name' => $employeeName,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'benefitid' => 'required|integer|exists:benefit,id',
            'emid' => 'required|integer|exists:employee,id',
            'amt' => 'required|numeric|min:0.01',
            'schedule_type' => 'nullable|string|in:regular,weekly',
            'period' => 'required|integer',
            'mnth' => 'required|integer|min:1|max:12',
            'yr' => 'required|integer|min:2000|max:2100',
        ]);

        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');
        [, , $storagePeriod] = $this->normalizePeriodSelection(
            $scheduleType,
            (int) $validated['period']
        );

        $row = EmployeeBenefitAdjustModel::create([
            'benefitid' => $validated['benefitid'],
            'emid' => $validated['emid'],
            'amt' => $validated['amt'],
            'period' => $storagePeriod,
            'mnth' => $validated['mnth'],
            'yr' => $validated['yr'],
        ]);

        $row->load(['employee', 'benefit']);

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created adjustment benefit record: id=%d, employee=%s, benefit=%s, amount=%s, period=%s, month=%02d, year=%d.',
                (int) $row->id,
                $this->employeeAuditLabel($row->employee, (int) $row->emid),
                $this->benefitAuditLabel($row->benefit, (int) $row->benefitid),
                number_format((float) $row->amt, 2, '.', ''),
                $this->periodLabel((int) $row->period),
                (int) $row->mnth,
                (int) $row->yr
            ),
            employeeId: (int) $row->emid
        );

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit added successfully.',
            'data' => $row,
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'benefitid' => 'required|integer|exists:benefit,id',
            'emid' => 'required|integer|exists:employee,id',
            'amt' => 'required|numeric|min:0.01',
            'schedule_type' => 'nullable|string|in:regular,weekly',
            'period' => 'required|integer',
            'mnth' => 'required|integer|min:1|max:12',
            'yr' => 'required|integer|min:2000|max:2100',
        ]);

        $scheduleType = (string) ($validated['schedule_type'] ?? 'regular');
        [, , $storagePeriod] = $this->normalizePeriodSelection(
            $scheduleType,
            (int) $validated['period']
        );

        $row = EmployeeBenefitAdjustModel::with(['employee', 'benefit'])->findOrFail($id);

        $oldEmployeeLabel = $this->employeeAuditLabel($row->employee, (int) $row->emid);
        $oldBenefitLabel = $this->benefitAuditLabel($row->benefit, (int) $row->benefitid);
        $oldAmount = number_format((float) $row->amt, 2, '.', '');
        $oldPeriod = $this->periodLabel((int) $row->period);
        $oldMonth = (int) $row->mnth;
        $oldYear = (int) $row->yr;

        $row->update([
            'benefitid' => $validated['benefitid'],
            'emid' => $validated['emid'],
            'amt' => $validated['amt'],
            'period' => $storagePeriod,
            'mnth' => $validated['mnth'],
            'yr' => $validated['yr'],
        ]);

        $row->load(['employee', 'benefit']);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated adjustment benefit record: id=%d, employee=%s -> %s, benefit=%s -> %s, amount=%s -> %s, period=%s -> %s, month=%02d -> %02d, year=%d -> %d.',
                (int) $row->id,
                $oldEmployeeLabel,
                $this->employeeAuditLabel($row->employee, (int) $row->emid),
                $oldBenefitLabel,
                $this->benefitAuditLabel($row->benefit, (int) $row->benefitid),
                $oldAmount,
                number_format((float) $row->amt, 2, '.', ''),
                $oldPeriod,
                $this->periodLabel((int) $row->period),
                $oldMonth,
                (int) $row->mnth,
                $oldYear,
                (int) $row->yr
            ),
            employeeId: (int) $row->emid
        );

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit updated successfully.',
            'data' => $row,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $row = EmployeeBenefitAdjustModel::with(['employee', 'benefit'])->findOrFail($id);

        $activity = sprintf(
            'Deleted adjustment benefit record: id=%d, employee=%s, benefit=%s, amount=%s, period=%s, month=%02d, year=%d.',
            (int) $row->id,
            $this->employeeAuditLabel($row->employee, (int) $row->emid),
            $this->benefitAuditLabel($row->benefit, (int) $row->benefitid),
            number_format((float) $row->amt, 2, '.', ''),
            $this->periodLabel((int) $row->period),
            (int) $row->mnth,
            (int) $row->yr
        );

        $employeeId = (int) $row->emid;

        $row->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: $activity,
            employeeId: $employeeId
        );

        return response()->json([
            'success' => true,
            'message' => 'Adjustment benefit deleted successfully.',
        ]);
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
        } catch (\Throwable $e) {
            // keep logging non-blocking by existing project pattern
        }
    }

    private function employeeAuditLabel($employee, int $employeeId): string
    {
        if (! $employee) {
            return sprintf('id=%d, name=Unknown', $employeeId);
        }

        $name = trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname)
                ? ' ' . strtoupper(substr($employee->mname, 0, 1)) . '.'
                : '')
        );

        $employeeCode = $employee->ecode ?? 'Unknown';

        return sprintf(
            'id=%d, code=%s, name=%s',
            $employeeId,
            $employeeCode,
            $name !== '' ? $name : 'Unknown'
        );
    }

    private function benefitAuditLabel($benefit, int $benefitId): string
    {
        if (! $benefit) {
            return sprintf('id=%d, name=Unknown', $benefitId);
        }

        $benefitName = $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Unknown';
        $benefitCode = $benefit->code ?? null;

        if ($benefitCode !== null && $benefitCode !== '') {
            return sprintf(
                'id=%d, code=%s, name=%s',
                $benefitId,
                $benefitCode,
                $benefitName
            );
        }

        return sprintf(
            'id=%d, name=%s',
            $benefitId,
            $benefitName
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
                default => (string) $period,
            };
        }

        return match ($period) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            default => (string) $period,
        };
    }
}
