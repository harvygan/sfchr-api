<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Models\SalaryGrade;
use App\Models\SalaryGradeBenefit;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaryGradeController extends Controller
{
    private const MODULE_KEY = 'salary_grade';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view salarygrade'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed salary grade setup page for salary grade and salary grade benefit management.'
        );

        return view('pages.setup.salarygrade.index');
    }

    public function loadSalaryGrade(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view salarygrade'), 403);

        $rows = SalaryGrade::orderBy('id', 'asc')->get();
        $rows->each(function (SalaryGrade $row): void {
            // mnamt may still contain a legacy two-decimal value. Return the
            // four-decimal rate derived from the saved hourly rate instead.
            $row->setAttribute('mnamt', $this->truncatePerMinuteRate((float) ($row->hramt ?? 0)));
        });

        return response()->json([
            'success' => true,
            'data' => [
                'salarygrade' => $rows,
            ],
        ]);
    }

    public function createSalaryGrade(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create salarygrade'), 403);

        $request->merge([
            'base_days' => $this->normalizeBaseDays($request->input('base_days')),
        ]);

        $request->validate([
            'code' => 'required|string|max:15',
            'sgamount' => 'nullable|numeric|min:0',
            'base_days' => 'nullable|numeric|gt:0|max:31',
        ]);

        $dup = SalaryGrade::where('code', $request->code)->exists();

        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => 'Salary Grade code already exists.',
            ], 409);
        }

        $salaryGrade = SalaryGrade::create(array_merge(
            ['code' => $request->code],
            $this->salaryAmounts($request)
        ));

        $this->logActivity(
            actionKey: 'create',
            activity: sprintf(
                'Created salary grade: %s.',
                $this->describeSalaryGrade($salaryGrade)
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Saved successfully.',
        ]);
    }

    public function updateSalaryGrade(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update salarygrade'), 403);

        $request->merge([
            'base_days' => $this->normalizeBaseDays($request->input('base_days')),
        ]);

        $request->validate([
            'id' => 'required|integer',
            'code' => 'required|string|max:15',
            'sgamount' => 'nullable|numeric|min:0',
            'base_days' => 'nullable|numeric|gt:0|max:31',
        ]);

        $dup = SalaryGrade::where('code', $request->code)
            ->where('id', '!=', $request->id)
            ->exists();

        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => 'Salary Grade code already exists.',
            ], 409);
        }

        $salaryGrade = SalaryGrade::findOrFail($request->id);
        $old = $salaryGrade->getOriginal();

        $salaryGrade->update(array_merge(
            ['code' => $request->code],
            $this->salaryAmounts($request)
        ));

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated salary grade: %s; changes: %s.',
                $this->describeSalaryGrade($salaryGrade),
                $this->buildSalaryGradeChangeSummary($old, $salaryGrade)
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Updated successfully.',
        ]);
    }

    public function deleteSalaryGrade(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete salarygrade'), 403);

        $request->validate([
            'id' => 'required|integer',
        ]);

        DB::beginTransaction();

        try {
            $salaryGrade = SalaryGrade::findOrFail($request->id);
            $salaryGradeSummary = $this->describeSalaryGrade($salaryGrade);
            $linkedBenefitCount = SalaryGradeBenefit::where('sgid', $request->id)->count();

            SalaryGradeBenefit::where('sgid', $request->id)->delete();
            $salaryGrade->delete();

            DB::commit();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted salary grade: %s; deleted linked salary grade benefit rows=%d.',
                    $salaryGradeSummary,
                    $linkedBenefitCount
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Deleted successfully.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Delete failed.',
            ], 500);
        }
    }

    public function salaryGradeBenefits($id): JsonResponse
    {
        abort_unless(auth()->user()?->can('view salarygradebenefits'), 403);

        $sg = SalaryGrade::find($id);

        if (! $sg) {
            return response()->json([
                'success' => false,
                'message' => 'Salary Grade not found.',
            ], 404);
        }

        $benefits = BenefitModel::select(
            'benefit.id as benid',
            'benefit.name',
            DB::raw('COALESCE(salarygradebeni.sgamnt,0) as amount')
        )
            ->leftJoin('salarygradebeni', function ($join) use ($id) {
                $join->on('salarygradebeni.benid', '=', 'benefit.id')
                    ->where('salarygradebeni.sgid', '=', $id);
            })
            ->orderBy('benefit.id', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'salarygrade' => $sg,
                'benefits' => $benefits,
            ],
        ]);
    }

    public function updateSalaryGradeBenefits(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update salarygradebenefits'), 403);

        $request->validate([
            'sgid' => 'required|integer',
            'items' => 'required|array',
            'items.*.benid' => 'required|integer',
            'items.*.amount' => 'nullable|numeric',
        ]);

        DB::beginTransaction();

        try {
            $salaryGrade = SalaryGrade::findOrFail($request->sgid);

            $benefitIds = collect($request->items)
                ->pluck('benid')
                ->map(static fn ($value) => (int) $value)
                ->unique()
                ->values()
                ->all();

            $existingAmounts = SalaryGradeBenefit::query()
                ->where('sgid', $request->sgid)
                ->whereIn('benid', $benefitIds)
                ->pluck('sgamnt', 'benid');

            $benefits = BenefitModel::query()
                ->whereIn('id', $benefitIds)
                ->get(['id', 'code', 'name'])
                ->keyBy('id');

            foreach ($request->items as $item) {
                SalaryGradeBenefit::updateOrCreate(
                    [
                        'sgid' => $request->sgid,
                        'benid' => $item['benid'],
                    ],
                    [
                        'sgamnt' => $item['amount'] ?? 0,
                    ]
                );
            }

            DB::commit();

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated salary grade benefits: %s; benefit changes: %s.',
                    $this->describeSalaryGrade($salaryGrade),
                    $this->buildSalaryGradeBenefitChangeSummary($request->items, $existingAmounts->all(), $benefits->all())
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Benefits saved.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to save benefits.',
            ], 500);
        }
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so salary grade setup actions still work.
        }
    }

    private function describeSalaryGrade(SalaryGrade $salaryGrade): string
    {
        return sprintf(
            'id=%d, code=%s, sgamount=%s, base_days=%s, sghalf=%s, dayamt=%s, hramt=%s, mnamt=%s',
            (int) $salaryGrade->id,
            $this->formatAuditValue($salaryGrade->code),
            $this->formatAuditValue($salaryGrade->sgamount),
            $this->formatAuditValue($salaryGrade->base_days),
            $this->formatAuditValue($salaryGrade->sghalf),
            $this->formatAuditValue($salaryGrade->dayamt),
            $this->formatAuditValue($salaryGrade->hramt),
            $this->formatAuditValue($salaryGrade->mnamt)
        );
    }

    private function buildSalaryGradeChangeSummary(array $old, SalaryGrade $salaryGrade): string
    {
        $fields = ['code', 'sgamount', 'base_days', 'sghalf', 'dayamt', 'hramt', 'mnamt'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $salaryGrade->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function buildSalaryGradeBenefitChangeSummary(array $items, array $existingAmounts, array $benefits): string
    {
        $changes = [];

        foreach ($items as $item) {
            $benefitId = (int) ($item['benid'] ?? 0);
            $oldAmount = $existingAmounts[$benefitId] ?? 0;
            $newAmount = $item['amount'] ?? 0;

            if ((string) $oldAmount === (string) $newAmount) {
                continue;
            }

            $changes[] = sprintf(
                '%s amount: %s -> %s',
                $this->formatBenefitReference($benefitId, $benefits[$benefitId] ?? null),
                $this->formatAuditValue($oldAmount),
                $this->formatAuditValue($newAmount)
            );
        }

        return empty($changes)
            ? 'no benefit amounts changed'
            : implode('; ', $changes);
    }

    private function formatBenefitReference(int $benefitId, mixed $benefit = null): string
    {
        $benefit ??= BenefitModel::query()->find($benefitId);

        return sprintf(
            'benefit=id=%d, code=%s, name=%s',
            $benefitId,
            $this->formatAuditValue($benefit?->code ?? 'Unknown'),
            $this->formatAuditValue($benefit?->name ?? 'Unknown')
        );
    }

    private function salaryAmounts(Request $request): array
    {
        $monthly = round((float) ($request->input('sgamount') ?? 0), 2);
        $baseDays = $this->normalizeBaseDays($request->input('base_days'));

        $dayAmount = round($monthly / $baseDays, 2);
        $hourAmount = round($dayAmount / 8, 2);

        return [
            'sgamount' => $monthly,
            'base_days' => round($baseDays, 2),
            'sghalf' => round($monthly / 2, 2),
            'dayamt' => $dayAmount,
            'hramt' => $hourAmount,
            'mnamt' => $this->truncatePerMinuteRate($hourAmount),
        ];
    }

    private function truncatePerMinuteRate(float $hourlyRate): float
    {
        return floor((($hourlyRate / 60) * 10000) + 1e-8) / 10000;
    }

    private function normalizeBaseDays(mixed $value): float
    {
        if (! is_numeric($value)) {
            return 22.0;
        }

        $baseDays = (float) $value;

        return ($baseDays > 0 && $baseDays <= 31) ? $baseDays : 22.0;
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
