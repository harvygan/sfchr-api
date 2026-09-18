<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\System\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LeaveCreditController extends Controller
{
    private const MODULE_KEY = 'employee_leave_credit';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly LeaveCreditBalanceService $leaveCreditBalanceService
    )
    {
        $this->middleware('permission:view leave credit')->only([
            'index',
            'branches',
            'departments',
            'list',
        ]);

        $this->middleware('permission:update leave credit')->only([
            'save',
        ]);
    }

    public function index()
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed leave credit page for maintaining employee leave credit balances and monthly accrual values.'
        );

        return view('pages.transaction.employee.leave_credit');
    }

    public function branches(): JsonResponse
    {
        $rows = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function departments(Request $request): JsonResponse
    {
        $rows = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id'     => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'year'          => ['required', 'integer', 'min:2000', 'max:2100'],
            'mode'          => ['nullable', 'in:annually,monthly'],
            'as_of_date'    => ['nullable', 'date'],
        ]);

        $year = (int) $validated['year'];
        $today = CarbonImmutable::today();
        $asOf = ! empty($validated['as_of_date'])
            ? CarbonImmutable::parse($validated['as_of_date'])
            : ($year < $today->year
                ? CarbonImmutable::create($year, 12, 31)
                : ($year > $today->year ? CarbonImmutable::create($year, 1, 1) : $today));

        $employees = EmployeeModel::query()
            ->select([
                'id',
                'dtrid',
                'lname',
                'fname',
                'mname',
                'branch',
                'dept',
            ])
            ->when(!empty($validated['branch_id']), function ($query) use ($validated) {
                $query->where('branch', $validated['branch_id']);
            })
            ->when(!empty($validated['department_id']), function ($query) use ($validated) {
                $query->where('dept', $validated['department_id']);
            })
            ->orderBy('lname')
            ->orderBy('fname')
            ->orderBy('mname')
            ->get();

        $rows = $employees->map(function ($employee, $index) use ($year, $asOf) {
            $balance = $this->leaveCreditBalanceService->calculate($employee, $year, $asOf);

            return [
                'no'            => $index + 1,
                'employee_id'   => (int) $employee->id,
                'employee_name' => $this->employeeName($employee),
                'configured'    => $balance['configured'],
                'integrity_error' => $balance['integrity_error'],
                'rem_vl'        => $balance['opening_vl'],
                'rem_sl'        => $balance['opening_sl'],
                'rem_sil'       => $balance['opening_sil'],
                'monthly_vl'    => $balance['monthly_accrual_vl'],
                'monthly_sl'    => $balance['monthly_accrual_sl'],
                'monthly_sil'   => $balance['monthly_accrual_sil'],
                'annually'      => $balance['projected_year_total'],
                'total'         => $balance['projected_year_entitlement'],
                'total_all_buckets' => $balance['projected_year_entitlement_all_buckets'],
                'remaining_vl'  => $balance['display_remaining_vl'],
                'remaining_sl'  => $balance['display_remaining_sl'],
                'remaining_sil' => $balance['display_remaining_sil'],
                'available_vl'  => $balance['display_available_vl'],
                'available_sl'  => $balance['display_available_sl'],
                'available_sil' => $balance['display_available_sil'],
                'salary_day'    => $balance['daily_salary'],
                'peso_equivalent' => $balance['remaining_leave_value'],
                'effectivity'   => $this->monthName($balance['stored_effectivity_month']),
                'montheffect'   => $balance['effectivity_month'],
                'as_of_date'    => $balance['as_of_date'],
                'warnings'      => $balance['integrity_warnings'],
                'snapshot_id'   => $balance['snapshot_id'],
                'snapshot_source' => $balance['snapshot_source'],
                'accrual_method' => $balance['accrual_method'],
                'domain_version' => $balance['domain_version'],
                'is_sil_aware' => $balance['is_sil_aware'],
                'earned_vl'     => $balance['earned_vl'],
                'earned_sl'     => $balance['earned_sl'],
                'earned_sil'    => $balance['earned_sil'],
                'consumed_vl'   => $balance['consumed_vl'],
                'consumed_sl'   => $balance['consumed_sl'],
                'consumed_sil'  => $balance['consumed_sil'],
                'adjustment_vl' => $balance['adjustment_vl'],
                'adjustment_sl' => $balance['adjustment_sl'],
                'adjustment_sil' => $balance['adjustment_sil'],
                'reserved_vl'   => $balance['reserved_vl'],
                'reserved_sl'   => $balance['reserved_sl'],
                'reserved_sil'  => $balance['reserved_sil'],
                'remaining_value' => $balance['remaining_leave_value'],
            ];
        });

        $employeeIds = $rows->pluck('employee_id')->filter()->unique()->values();
        $snapshots = $employeeIds->isEmpty()
            ? collect()
            : DB::table('leave_credit_year_snapshots')
                ->whereIn('employee_id', $employeeIds->all())
                ->where('credit_year', $year)
                ->get([
                    'id', 'employee_id', 'source', 'policy_id', 'policy_name_snapshot', 'accrual_method',
                    'effectivity_basis', 'resolved_effectivity_month',
                ]);
        $snapshotsById = $snapshots->keyBy('id');
        $snapshotsByEmployee = $snapshots->keyBy('employee_id');

        $rows = $rows->map(function (array $row) use ($snapshotsById, $snapshotsByEmployee): array {
            $snapshot = $row['snapshot_id'] === null
                ? $snapshotsByEmployee->get((int) $row['employee_id'])
                : ($snapshotsById->get((int) $row['snapshot_id']) ?? $snapshotsByEmployee->get((int) $row['employee_id']));
            $source = $snapshot?->source ?? $row['snapshot_source'];

            return array_merge($row, [
                'source' => $source,
                'source_label' => $source === 'policy'
                    ? 'Policy Snapshot'
                    : ($source === 'legacy' ? 'Legacy Monthly' : 'Not configured'),
                'policy_id' => $snapshot?->policy_id,
                'policy_name' => $snapshot?->policy_name_snapshot,
                'accrual_method' => $snapshot?->accrual_method ?? ($row['accrual_method'] ?? null),
                'accrual_method_label' => $this->accrualMethodLabel($snapshot?->accrual_method ?? ($row['accrual_method'] ?? null)),
                'effectivity_basis' => $snapshot?->effectivity_basis,
                'effectivity_label' => $this->effectivityLabel($snapshot?->effectivity_basis),
                'effectivity_month' => $snapshot?->resolved_effectivity_month ?? $row['montheffect'],
                'editable' => $source !== 'policy',
            ]);
        });

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year'                     => ['required', 'integer', 'min:2000', 'max:2100'],
            'items'                    => ['required', 'array'],
            'items.*.employee_id'      => ['nullable', 'integer'],
            'items.*.rem_vl'           => ['nullable', 'numeric', 'decimal:0,3', 'min:0'],
            'items.*.rem_sl'           => ['nullable', 'numeric', 'decimal:0,3', 'min:0'],
            'items.*.monthly_vl'       => ['nullable', 'numeric', 'decimal:0,3', 'min:0'],
            'items.*.monthly_sl'       => ['nullable', 'numeric', 'decimal:0,3', 'min:0'],
            'items.*.effectivity'      => ['nullable', 'string', 'in:January,February,March,April,May,June,July,August,September,October,November,December'],
        ]);

        $year = (int) $validated['year'];
        $items = $validated['items'];

        $normalizedItems = [];

        foreach ($items as $key => $item) {
            $employeeId = null;

            if (is_array($item) && isset($item['employee_id']) && !empty($item['employee_id'])) {
                $employeeId = (int) $item['employee_id'];
            } elseif (is_numeric($key)) {
                $employeeId = (int) $key;
            }

            if (empty($employeeId)) {
                continue;
            }

            $normalizedItems[$employeeId] = [
                'rem_vl'      => (float) ($item['rem_vl'] ?? 0),
                'rem_sl'      => (float) ($item['rem_sl'] ?? 0),
                'monthly_vl'  => (float) ($item['monthly_vl'] ?? 0),
                'monthly_sl'  => (float) ($item['monthly_sl'] ?? 0),
                'effectivity' => isset($item['effectivity']) ? trim((string) $item['effectivity']) : '',
            ];
        }

        if (empty($normalizedItems)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid leave credit items to save.',
            ], 422);
        }

        DB::beginTransaction();

        try {
            $employeeMap = EmployeeModel::query()
                ->select('id', 'dtrid', 'ecode', 'lname', 'fname', 'mname')
                ->whereIn('id', array_keys($normalizedItems))
                ->get()
                ->keyBy('id');

            $protectedEmployeeIds = ! Schema::hasTable('leave_credit_year_snapshots')
                ? collect()
                : $employeeMap
                ->filter(fn (EmployeeModel $employee): bool => ! empty($employee->dtrid))
                ->filter(function (EmployeeModel $employee) use ($year): bool {
                    return DB::table('emleaverec as er')
                        ->join('leave_credit_year_snapshots as snapshot', 'snapshot.emleaverec_id', '=', 'er.id')
                        ->where('er.emid', $employee->dtrid)
                        ->where('er.yrleave', $year)
                        ->where('snapshot.employee_id', $employee->id)
                        ->where('snapshot.credit_year', $year)
                        ->where('snapshot.source', 'policy')
                        ->exists();
                })
                ->keys()
                ->values();

            if ($protectedEmployeeIds->isNotEmpty()) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Policy-initialized leave-credit years cannot be changed in the legacy Leave Credit editor.',
                    'errors' => [
                        'items' => ['Use the policy snapshot and later adjustment workflow for policy-initialized years.'],
                    ],
                ], 422);
            }

            $savedCount = 0;
            $createdCount = 0;
            $updatedCount = 0;
            $skipped = [];
            $savedDetails = [];

            foreach ($normalizedItems as $employeeId => $item) {
                $employee = $employeeMap->get($employeeId);

                if (!$employee) {
                    $skipped[] = [
                        'employee_id' => $employeeId,
                        'reason' => 'employee_not_found',
                    ];
                    continue;
                }

                if (empty($employee->dtrid)) {
                    $skipped[] = [
                        'employee_id' => $employeeId,
                        'reason' => 'missing_dtrid',
                    ];
                    continue;
                }

                $monthEffect = $this->monthNumberOrNull($item['effectivity']);

                $data = [
                    'remvleave'   => $item['rem_vl'],
                    'remsleave'   => $item['rem_sl'],
                    'vacleave'    => $item['monthly_vl'],
                    'sickleave'   => $item['monthly_sl'],
                    'montheffect' => $monthEffect,
                ];

                $existingRows = DB::table('emleaverec')
                    ->where('emid', $employee->dtrid)
                    ->where('yrleave', $year)
                    ->orderBy('id')
                    ->limit(2)
                    ->get();

                if ($existingRows->count() > 1) {
                    $skipped[] = [
                        'employee_id' => $employeeId,
                        'reason' => 'duplicate_employee_year_leave_credit',
                    ];
                    continue;
                }

                $existing = $existingRows->first();

                $oldValues = [
                    'rem_vl' => round((float) ($existing->remvleave ?? 0), 3),
                    'rem_sl' => round((float) ($existing->remsleave ?? 0), 3),
                    'monthly_vl' => round((float) ($existing->vacleave ?? 0), 3),
                    'monthly_sl' => round((float) ($existing->sickleave ?? 0), 3),
                    'montheffect' => isset($existing->montheffect) ? (int) $existing->montheffect : null,
                ];

                if ($existing) {
                    $affected = DB::table('emleaverec')
                        ->where('emid', $employee->dtrid)
                        ->where('yrleave', $year)
                        ->update($data);

                    $savedCount += ($affected >= 0 ? 1 : 0);
                    $updatedCount += ($affected >= 0 ? 1 : 0);
                } else {
                    DB::table('emleaverec')->insert([
                        'emid'        => $employee->dtrid,
                        'yrleave'     => $year,
                        'remvleave'   => $item['rem_vl'],
                        'remsleave'   => $item['rem_sl'],
                        'vacleave'    => $item['monthly_vl'],
                        'sickleave'   => $item['monthly_sl'],
                        'montheffect' => $monthEffect,
                    ]);

                    $savedCount++;
                    $createdCount++;
                }

                $savedDetails[] = [
                    'employee_id' => (int) $employee->id,
                    'employee' => $employee,
                    'old' => $oldValues,
                    'new' => [
                        'rem_vl' => round((float) $item['rem_vl'], 3),
                        'rem_sl' => round((float) $item['rem_sl'], 3),
                        'monthly_vl' => round((float) $item['monthly_vl'], 3),
                        'monthly_sl' => round((float) $item['monthly_sl'], 3),
                        'montheffect' => $monthEffect,
                    ],
                ];
            }

            if ($savedCount === 0) {
                DB::rollBack();

                Log::warning('Leave credit save skipped all rows', [
                    'year' => $year,
                    'items' => $normalizedItems,
                    'skipped' => $skipped,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'No rows were saved. Check employee DTR IDs and mapping.',
                    'skipped' => $skipped,
                ], 422);
            }

            DB::commit();

            $actionKey = $this->resolveSaveActionKey($createdCount, $updatedCount);

            $this->logActivity(
                actionKey: $actionKey,
                activity: sprintf(
                    '%s leave credit records: year=%d; saved_count=%d; created=%d; updated=%d; skipped=%d; changes=%s.',
                    $this->actionVerb($actionKey),
                    $year,
                    $savedCount,
                    $createdCount,
                    $updatedCount,
                    count($skipped),
                    $this->buildSavedDetailsSummary($savedDetails)
                ),
                employeeId: $this->resolveAuditEmployeeId($savedDetails)
            );

            return response()->json([
                'success'    => true,
                'message'    => 'Leave credits updated successfully.',
                'saved_count'=> $savedCount,
                'skipped'    => $skipped,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Leave credit save failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
                'year'    => $year,
                'items'   => $normalizedItems,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to save leave credits. ' . $e->getMessage(),
            ], 500);
        }
    }

    private function employeeName($employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function monthName(?int $month): string
    {
        if (empty($month)) {
            return '';
        }

        $months = [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];

        return $months[$month] ?? '';
    }

    private function monthNumberOrNull(?string $monthName): ?int
    {
        $monthName = strtolower(trim((string) $monthName));

        if ($monthName === '') {
            return null;
        }

        $map = [
            'january'   => 1,
            'february'  => 2,
            'march'     => 3,
            'april'     => 4,
            'may'       => 5,
            'june'      => 6,
            'july'      => 7,
            'august'    => 8,
            'september' => 9,
            'october'   => 10,
            'november'  => 11,
            'december'  => 12,
        ];

        return $map[$monthName] ?? null;
    }

    private function accrualMethodLabel(?string $method): string
    {
        return match ($method) {
            'monthly' => 'Monthly',
            'annual_upfront' => 'Annual Upfront',
            default => 'Not configured',
        };
    }

    private function effectivityLabel(?string $basis): ?string
    {
        return match ($basis) {
            'calendar_year' => 'Calendar Year',
            'hire_month' => 'Hire Month',
            'configured_month' => 'Configured Month',
            default => null,
        };
    }

    private function resolveSaveActionKey(int $createdCount, int $updatedCount): string
    {
        if ($createdCount > 0 && $updatedCount === 0) {
            return 'create';
        }

        return 'update';
    }

    private function actionVerb(string $actionKey): string
    {
        return match ($actionKey) {
            'create' => 'Created',
            default => 'Updated',
        };
    }

    private function buildSavedDetailsSummary(array $savedDetails): string
    {
        if ($savedDetails === []) {
            return 'none';
        }

        $summaries = [];

        foreach (array_slice($savedDetails, 0, 3) as $detail) {
            /** @var \App\Models\EmployeeModel $employee */
            $employee = $detail['employee'];
            $old = $detail['old'];
            $new = $detail['new'];

            $summaries[] = sprintf(
                'employee=%s; rem_vl=%s -> %s; rem_sl=%s -> %s; monthly_vl=%s -> %s; monthly_sl=%s -> %s; effectivity=%s -> %s',
                $this->formatEmployeeReference($employee),
                $this->formatAmount($old['rem_vl']),
                $this->formatAmount($new['rem_vl']),
                $this->formatAmount($old['rem_sl']),
                $this->formatAmount($new['rem_sl']),
                $this->formatAmount($old['monthly_vl']),
                $this->formatAmount($new['monthly_vl']),
                $this->formatAmount($old['monthly_sl']),
                $this->formatAmount($new['monthly_sl']),
                $this->formatMonthValue($old['montheffect']),
                $this->formatMonthValue($new['montheffect'])
            );
        }

        if (count($savedDetails) > 3) {
            $summaries[] = sprintf(
                'plus %d more employee leave credit change(s)',
                count($savedDetails) - 3
            );
        }

        return implode('; ', $summaries);
    }

    private function resolveAuditEmployeeId(array $savedDetails): ?int
    {
        if (count($savedDetails) !== 1) {
            return null;
        }

        return (int) ($savedDetails[0]['employee_id'] ?? 0) ?: null;
    }

    private function formatEmployeeReference(EmployeeModel $employee): string
    {
        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->employeeName($employee))
        );
    }

    private function formatMonthValue(?int $month): string
    {
        if ($month === null) {
            return 'null';
        }

        return $this->formatAuditValue($this->monthName($month));
    }

    private function formatAmount(float $value): string
    {
        return number_format($value, 3, '.', '');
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
            // Keep logging non-blocking so leave credit actions still work.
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
