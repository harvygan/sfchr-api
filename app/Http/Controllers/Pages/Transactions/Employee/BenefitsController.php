<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\BenefitScheduleModel;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeBenefitModel;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class BenefitsController extends Controller
{
    private const MODULE_KEY = 'employee_benefit';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('permission:view employee benefits')->only([
            'index',
            'branches',
            'departments',
            'list',
        ]);

        $this->middleware('permission:update employee benefits')->only([
            'saveCell',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed employee benefits page for maintaining employee benefit amounts by payroll period.'
        );

        return view('pages.transaction.employee.benefits');
    }

    public function branches(): JsonResponse
    {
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
        $branchId = (int) $request->get('branch_id', 0);

        $query = DepartmentModel::query()
            ->orderBy('name');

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
        $validated = $request->validate([
            'branch_id'     => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'schedule_type' => 'required|string|in:regular,weekly',
            'period'        => 'required|integer',
        ]);

        [$scheduleType, $period, $storagePeriod] = $this->validatedPeriod(
            (string) $validated['schedule_type'],
            (int) $validated['period']
        );
        $branchId     = (int) ($validated['branch_id'] ?? 0);
        $departmentId = (int) ($validated['department_id'] ?? 0);

        $scheduledBenefits = BenefitScheduleModel::query()
            ->with('benefit:id,code,name')
            ->where('schedtype', $storagePeriod)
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

        $hasSchedulePeriod = Schema::hasColumn('embenefit', 'schedtype');
        $benefitRows = EmployeeBenefitModel::query()
            ->when(!empty($benefitIds), fn ($q) => $q->whereIn('benefitid', $benefitIds))
            ->when($employees->isNotEmpty(), fn ($q) => $q->whereIn('emid', $employees->pluck('id')->all()))
            ->when($hasSchedulePeriod, fn ($q) => $q->where('schedtype', $storagePeriod))
            ->get($hasSchedulePeriod ? ['emid', 'benefitid', 'schedtype', 'amt'] : ['emid', 'benefitid', 'amt'])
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
                'schedule_type' => $scheduleType,
                'period' => $period,
            ],
        ]);
    }

    public function saveCell(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employee,id',
            'benefit_id'  => 'required|integer|exists:benefit,id',
            'amount'      => 'required|numeric|min:0',
            'schedule_type' => 'required|string|in:regular,weekly',
            'period'      => 'required|integer',
        ]);

        $employeeId = (int) $validated['employee_id'];
        $benefitId  = (int) $validated['benefit_id'];
        $amount     = round((float) $validated['amount'], 2);
        [$scheduleType, $period, $storagePeriod] = $this->validatedPeriod(
            (string) $validated['schedule_type'],
            (int) $validated['period']
        );
        $hasSchedulePeriod = Schema::hasColumn('embenefit', 'schedtype');
        $employee   = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->findOrFail($employeeId);
        $benefit    = BenefitModel::query()
            ->select('id', 'code', 'name')
            ->findOrFail($benefitId);
        $existingBenefit = EmployeeBenefitModel::query()
            ->where('emid', $employeeId)
            ->where('benefitid', $benefitId)
            ->when($hasSchedulePeriod, fn ($q) => $q->where('schedtype', $storagePeriod))
            ->first($hasSchedulePeriod ? ['id', 'schedtype', 'amt'] : ['id', 'amt']);
        $oldAmount = $existingBenefit ? round((float) $existingBenefit->amt, 2) : 0.0;

        $isScheduled = BenefitScheduleModel::query()
            ->where('schedtype', $storagePeriod)
            ->where('beneid', $benefitId)
            ->exists();

        if (!$isScheduled) {
            return response()->json([
                'status'  => false,
                'message' => 'This benefit is not scheduled for the selected payroll period.',
            ], 422);
        }

        if ($amount <= 0) {
            $deleteQuery = EmployeeBenefitModel::query()
                ->where('emid', $employeeId)
                ->where('benefitid', $benefitId);

            if ($hasSchedulePeriod) {
                $deleteQuery->where('schedtype', $storagePeriod);
            }

            $deleteQuery->delete();
        } else {
            $identity = [
                'emid'      => $employeeId,
                'benefitid' => $benefitId,
            ];

            if ($hasSchedulePeriod) {
                $identity['schedtype'] = $storagePeriod;
            }

            EmployeeBenefitModel::updateOrCreate(
                $identity,
                [
                    'amt' => $amount,
                ]
            );
        }

        $scheduledBenefitIds = BenefitScheduleModel::query()
            ->where('schedtype', $storagePeriod)
            ->pluck('beneid');

        $rowTotalQuery = EmployeeBenefitModel::query()
            ->where('emid', $employeeId)
            ->whereIn('benefitid', $scheduledBenefitIds);

        if ($hasSchedulePeriod) {
            $rowTotalQuery->where('schedtype', $storagePeriod);
        }

        $rowTotal = $rowTotalQuery->sum('amt');

        $actionKey = $this->resolveActionKey($oldAmount, $amount);

        $this->logActivity(
            actionKey: $actionKey,
            activity: sprintf(
                '%s employee benefit amount: employee=%s; benefit=%s; period=%s; amount=%s -> %s; row_total=%s.',
                $this->actionVerb($actionKey),
                $this->formatEmployeeReference($employee),
                $this->formatBenefitReference($benefit),
                $this->periodLabel($scheduleType, $period),
                $this->formatAmountForAudit($oldAmount),
                $this->formatAmountForAudit($amount > 0 ? $amount : null),
                $this->formatAmountForAudit(round((float) $rowTotal, 2))
            ),
            employeeId: $employeeId
        );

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

    private function resolveActionKey(float $oldAmount, float $newAmount): string
    {
        if ($newAmount <= 0) {
            return $oldAmount > 0 ? 'delete' : 'update';
        }

        if ($oldAmount <= 0) {
            return 'create';
        }

        return 'update';
    }

    private function actionVerb(string $actionKey): string
    {
        return match ($actionKey) {
            'create' => 'Created',
            'delete' => 'Removed',
            default => 'Updated',
        };
    }

    private function validatedPeriod(string $scheduleType, int $period): array
    {
        if ($scheduleType === 'regular' && in_array($period, [1, 2, 3], true)) {
            return [$scheduleType, $period, $period];
        }

        if ($scheduleType === 'weekly' && in_array($period, [1, 2, 3, 4, 5], true)) {
            return [$scheduleType, $period, $period + 3];
        }

        abort(422, 'Invalid payroll period for the selected payroll type.');
    }

    private function periodLabel(string $scheduleType, int $period): string
    {
        if ($scheduleType === 'weekly') {
            return match ($period) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown Period',
            };
        }

        return match ($period) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            default => 'Unknown Period',
        };
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->formatEmployeeName($employee))
        );
    }

    private function formatBenefitReference(BenefitModel $benefit): string
    {
        return sprintf(
            'id=%d, code=%s, name=%s',
            (int) $benefit->id,
            $this->formatAuditValue($benefit->code),
            $this->formatAuditValue($benefit->name)
        );
    }

    private function formatAmountForAudit(?float $value): string
    {
        if ($value === null) {
            return 'null';
        }

        return number_format($value, 2, '.', '');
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
            // Keep logging non-blocking so employee benefits actions still work.
        }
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
