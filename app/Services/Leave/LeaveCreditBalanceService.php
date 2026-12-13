<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Support\Leave\LeaveCreditActiveLifecycleScope;
use App\Support\Leave\LeaveCreditBucketBalanceCalculator;
use App\Support\Leave\LeaveCreditDomainVersion;
use App\Support\Leave\LeaveTypeBucketResolver;
use App\Support\Leave\LeaveTypeCatalog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

class LeaveCreditBalanceService
{
    public const BUCKET_VL = 'vl';
    public const BUCKET_SL = 'sl';
    public const BUCKET_SIL = 'sil';

    private const SCALE = 1000;

    public function __construct(
        private readonly LeaveCreditBucketBalanceCalculator $bucketBalances,
        private readonly LeaveCreditActiveLifecycleScope $activeLifecycle,
    ) {
    }

    /**
     * Calculate the authoritative leave-credit position for one employee/year.
     *
     * Monetary values are informational; leave-day comparisons use the integer
     * *_units fields so a half or quarter day is never rounded to a whole day.
     *
     * @return array<string, mixed>
     */
    public function calculate(
        EmployeeModel $employee,
        int $creditYear,
        CarbonInterface|string $asOfDate,
        ?int $excludeLeaveRequestId = null,
        bool $includeReservations = true,
        bool $lock = false,
        ?int $excludeLateRecordId = null
    ): array {
        $asOf = $asOfDate instanceof CarbonInterface
            ? CarbonImmutable::instance($asOfDate)
            : CarbonImmutable::parse($asOfDate);

        // Once the revision/reconciliation schema is present, an employee's
        // current authority revision is the balance boundary. Keep the
        // legacy path below for employees/fixtures that predate the control
        // tables so existing compatibility tests remain useful.
        if (LeaveCreditReconciliationService::hasSchema()
            && app(LeaveCreditReconciliationService::class)->current((int) $employee->id, $creditYear) !== null) {
            if ($lock) {
                EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            }

            return $this->completeAuthorityBalance(
                $employee,
                $creditYear,
                $asOf,
                $excludeLeaveRequestId,
                $includeReservations,
            );
        }

        if ($lock) {
            EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
        }

        $warnings = [];

        if (empty($employee->dtrid)) {
            return $this->unconfiguredResult($creditYear, $asOf, [
                'Employee has no DTR identity for leave-credit configuration.',
            ]);
        }

        $creditQuery = DB::table('emleaverec')
            ->where('emid', $employee->dtrid)
            ->where('yrleave', $creditYear)
            ->orderBy('id');

        if ($lock) {
            $creditQuery->lockForUpdate();
        }

        $creditRows = $creditQuery->limit(2)->get();

        if ($creditRows->isEmpty()) {
            return $this->unconfiguredResult($creditYear, $asOf, [
                sprintf('Leave credits are not configured for %d.', $creditYear),
            ]);
        }

        if ($creditRows->count() !== 1) {
            return $this->unconfiguredResult($creditYear, $asOf, [
                sprintf('Multiple leave-credit records exist for employee and year %d.', $creditYear),
            ], true);
        }

        $credit = $creditRows->first();
        [$snapshot, $snapshotWarning] = $this->resolveSnapshot(
            (int) $employee->id,
            (int) $credit->id,
            $creditYear,
            $lock,
        );

        if ($snapshotWarning !== null) {
            return $this->unconfiguredResult($creditYear, $asOf, [$snapshotWarning], true);
        }

        $configuration = $this->resolveConfiguration($credit, $snapshot, $creditYear, $asOf);
        if ($configuration['warning'] !== null) {
            return $this->unconfiguredResult($creditYear, $asOf, [$configuration['warning']], true);
        }
        extract($configuration, EXTR_OVERWRITE);

        $enrollment = app(AcademicEnrollmentCreditService::class);
        if ($enrollment->available()) {
            foreach ($enrollment->replacedBuckets($employee, $creditYear) as $bucket) {
                ${'accrued'.ucfirst($bucket)} = 0;
                ${'projectedYear'.ucfirst($bucket)} = 0;
                ${'monthly'.ucfirst($bucket)} = 0;
            }
            foreach ($enrollment->postedUnits((int) $employee->id, $creditYear, $asOf) as $bucket => $units) {
                ${'accrued'.ucfirst($bucket)} += $units;
            }
        }

        if ($lock) {
            $this->lockBalanceInputs(
                (int) $employee->id,
                (int) $employee->dtrid,
                $creditYear,
                $asOf,
                $snapshot === null ? null : (int) $snapshot->id,
            );
        }

        [$adjustmentVl, $adjustmentSl, $adjustmentSil] = $snapshot === null
            ? [0, 0, 0]
            : $this->effectiveAdjustments((int) $snapshot->id, $asOf);

        [$leaveConsumedVl, $leaveConsumedSl, $leaveConsumedSil] = $this->finalLeaveConsumption(
            (int) $employee->id,
            $creditYear,
            $asOf,
            $excludeLeaveRequestId
        );
        [$lateConsumedVl, $lateConsumedSl, $lateConsumedSil, $lateWarnings] = $this->lateConversionConsumption(
            (int) $employee->dtrid,
            $creditYear,
            $asOf,
            $excludeLateRecordId
        );
        $warnings = array_merge($warnings, $lateWarnings);

        $consumedVl = $leaveConsumedVl + $lateConsumedVl;
        $consumedSl = $leaveConsumedSl + $lateConsumedSl;
        $consumedSil = $leaveConsumedSil + $lateConsumedSil;
        [$monetizedVl, $monetizedSl, $monetizedSil] = $this->monetizedConsumption(
            (int) $employee->id,
            $creditYear,
            $asOf,
        );
        if ($domainVersion !== LeaveCreditDomainVersion::SIL_AWARE) {
            $monetizedVl = 0;
            $monetizedSl = 0;
            $monetizedSil = 0;
        }
        $consumedVl += $monetizedVl;
        $consumedSl += $monetizedSl;
        $consumedSil += $monetizedSil;

        [$reservedVl, $reservedSl, $reservedSil] = $includeReservations
            ? $this->pendingReservations((int) $employee->id, $creditYear, $asOf, $excludeLeaveRequestId)
            : [0, 0, 0];

        return $this->buildResult(
            $creditYear,
            $asOf,
            $effectivityMonth,
            $storedEffectivityMonth,
            $accrualMethod,
            $snapshot,
            $earnedMonths,
            $openingVl,
            $openingSl,
            $openingSil,
            $monthlyVl,
            $monthlySl,
            $monthlySil,
            $accruedVl,
            $accruedSl,
            $accruedSil,
            $adjustmentVl,
            $adjustmentSl,
            $adjustmentSil,
            $consumedVl,
            $consumedSl,
            $consumedSil,
            $reservedVl,
            $reservedSl,
            $reservedSil,
            $monetizedVl,
            $monetizedSl,
            $monetizedSil,
            $annualGrantVl,
            $annualGrantSl,
            $annualGrantSil,
            $projectedYearVl,
            $projectedYearSl,
            $projectedYearSil,
            $domainVersion,
            $remainingValueEligibleVl,
            $remainingValueEligibleSl,
            $remainingValueEligibleSil,
            $dtrConversionEnabled,
            $dtrConversionBucket,
            $dtrConversionEligibleVl,
            $dtrConversionEligibleSl,
            $dtrConversionEligibleSil,
            $this->dailySalary((int) $employee->id),
            $warnings,
        );
    }

    /** @return array<string, int|string|null> */
    private function resolveConfiguration(
        object $credit,
        ?object $snapshot,
        int $creditYear,
        CarbonImmutable $asOf
    ): array {
        if ($snapshot !== null) {
            $configuration = $this->snapshotConfiguration($snapshot, $creditYear);
            if ($configuration['warning'] !== null) {
                return $configuration;
            }

            $effectivityMonth = (int) $configuration['effectivity_month'];
            $storedEffectivityMonth = $effectivityMonth;
            $accrualMethod = (string) $configuration['accrual_method'];
            $openingVl = (int) $configuration['opening_vl'];
            $openingSl = (int) $configuration['opening_sl'];
            $openingSil = (int) $configuration['opening_sil'];
            $domainVersion = (int) $configuration['domain_version'];
            $annualGrantVl = $configuration['annual_grant_vl'] === null
                ? null
                : (int) $configuration['annual_grant_vl'];
            $annualGrantSl = $configuration['annual_grant_sl'] === null
                ? null
                : (int) $configuration['annual_grant_sl'];
            $annualGrantSil = $configuration['annual_grant_sil'] === null
                ? null
                : (int) $configuration['annual_grant_sil'];
            $monthlyVl = $accrualMethod === 'monthly' ? (int) $configuration['monthly_vl'] : 0;
            $monthlySl = $accrualMethod === 'monthly' ? (int) $configuration['monthly_sl'] : 0;
            $monthlySil = $accrualMethod === 'monthly' ? (int) $configuration['monthly_sil'] : 0;
            $remainingValueEligibleVl = (bool) ($configuration['remaining_value_eligible_vl'] ?? true);
            $remainingValueEligibleSl = (bool) ($configuration['remaining_value_eligible_sl'] ?? true);
            $remainingValueEligibleSil = (bool) ($configuration['remaining_value_eligible_sil'] ?? true);
            $dtrConversionEnabled = (bool) ($configuration['dtr_leave_credit_conversion_enabled'] ?? false);
            $dtrConversionBucket = $configuration['dtr_leave_credit_conversion_bucket'] ?? null;
            $dtrConversionEligibleVl = (bool) ($configuration['dtr_leave_credit_conversion_eligible_vl'] ?? false);
            $dtrConversionEligibleSl = (bool) ($configuration['dtr_leave_credit_conversion_eligible_sl'] ?? false);
            $dtrConversionEligibleSil = (bool) ($configuration['dtr_leave_credit_conversion_eligible_sil'] ?? false);
        } else {
            $effectivityMonth = $credit->montheffect === null ? 1 : (int) $credit->montheffect;
            if ($effectivityMonth < 1 || $effectivityMonth > 12) {
                return ['warning' => sprintf('Leave-credit effectivity month is invalid for %d.', $creditYear)];
            }
            $storedEffectivityMonth = $credit->montheffect === null ? null : $effectivityMonth;
            $accrualMethod = 'monthly';
            $annualGrantVl = null;
            $annualGrantSl = null;
            $annualGrantSil = null;
            $domainVersion = LeaveCreditDomainVersion::LEGACY;
            $openingVl = $this->toUnits($credit->remvleave ?? 0);
            $openingSl = $this->toUnits($credit->remsleave ?? 0);
            $openingSil = 0;
            $monthlyVl = $this->toUnits($credit->vacleave ?? 0);
            $monthlySl = $this->toUnits($credit->sickleave ?? 0);
            $monthlySil = 0;
            $remainingValueEligibleVl = true;
            $remainingValueEligibleSl = true;
            $remainingValueEligibleSil = false;
            $dtrConversionEnabled = false;
            $dtrConversionBucket = null;
            $dtrConversionEligibleVl = false;
            $dtrConversionEligibleSl = false;
            $dtrConversionEligibleSil = false;
        }

        $earnedMonths = $this->earnedMonths($creditYear, $asOf, $effectivityMonth);
        $accruedVl = $accrualMethod === 'annual_upfront'
            ? ($earnedMonths > 0 ? (int) $annualGrantVl : 0)
            : $monthlyVl * $earnedMonths;
        $accruedSl = $accrualMethod === 'annual_upfront'
            ? ($earnedMonths > 0 ? (int) $annualGrantSl : 0)
            : $monthlySl * $earnedMonths;
        $accruedSil = $domainVersion === LeaveCreditDomainVersion::SIL_AWARE
            ? ($accrualMethod === 'annual_upfront'
                ? ($earnedMonths > 0 ? (int) $annualGrantSil : 0)
                : $monthlySil * $earnedMonths)
            : 0;
        $projectedYearVl = $accrualMethod === 'annual_upfront'
            ? ($earnedMonths > 0 ? (int) $annualGrantVl : 0)
            : $monthlyVl * (13 - $effectivityMonth);
        $projectedYearSl = $accrualMethod === 'annual_upfront'
            ? ($earnedMonths > 0 ? (int) $annualGrantSl : 0)
            : $monthlySl * (13 - $effectivityMonth);
        $projectedYearSil = $domainVersion === LeaveCreditDomainVersion::SIL_AWARE
            ? ($accrualMethod === 'annual_upfront'
                ? ($earnedMonths > 0 ? (int) $annualGrantSil : 0)
                : $monthlySil * (13 - $effectivityMonth))
            : 0;

        return compact(
            'effectivityMonth',
            'storedEffectivityMonth',
            'accrualMethod',
            'openingVl',
            'openingSl',
            'openingSil',
            'domainVersion',
            'annualGrantVl',
            'annualGrantSl',
            'annualGrantSil',
            'monthlyVl',
            'monthlySl',
            'monthlySil',
            'earnedMonths',
            'accruedVl',
            'accruedSl',
            'accruedSil',
            'projectedYearVl',
            'projectedYearSl',
            'projectedYearSil',
            'remainingValueEligibleVl',
            'remainingValueEligibleSl',
            'remainingValueEligibleSil',
            'dtrConversionEnabled',
            'dtrConversionBucket',
            'dtrConversionEligibleVl',
            'dtrConversionEligibleSl',
            'dtrConversionEligibleSil'
        ) + ['warning' => null];
    }

    /**
     * Calculate multiple employee/year positions using one request-local batch
     * of authoritative inputs. The returned values use the exact same
     * configuration and composition path as calculate().
     *
     * @param iterable<EmployeeModel> $employees
     * @return array<int, array<string, mixed>>
     */
    public function calculateMany(
        iterable $employees,
        int $creditYear,
        CarbonInterface|string $asOfDate,
        bool $includeReservations = true
    ): array {
        $asOf = $asOfDate instanceof CarbonInterface
            ? CarbonImmutable::instance($asOfDate)
            : CarbonImmutable::parse($asOfDate);
        $employees = collect($employees)->values();
        if ($employees->isEmpty()) {
            return [];
        }

        if (LeaveCreditReconciliationService::hasSchema()) {
            $authoritative = [];
            $authorityIds = [];
            foreach ($employees as $employee) {
                if (app(LeaveCreditReconciliationService::class)->current((int) $employee->id, $creditYear) === null) {
                    continue;
                }
                $authorityIds[(int) $employee->id] = true;
                $authoritative[(int) $employee->id] = $this->completeAuthorityBalance(
                    $employee,
                    $creditYear,
                    $asOf,
                    null,
                    $includeReservations,
                );
            }
            if ($authorityIds !== []) {
                foreach ($employees as $employee) {
                    if (isset($authorityIds[(int) $employee->id])) {
                        continue;
                    }
                    $authoritative[(int) $employee->id] = $this->calculate(
                        $employee,
                        $creditYear,
                        $asOf,
                        null,
                        $includeReservations,
                    );
                }
                return $authoritative;
            }
        }

        $employeeIds = $employees
            ->map(fn ($employee) => $employee->id ?? $employee->employee_id ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $dtrIds = $employees->pluck('dtrid')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $hasSilTransactionSchema = $this->hasSilTransactionSchema();
        $hasLeavefileModleave = Schema::hasColumn('leavefile', 'modleave');
        $hasNormalizedFundingSchema = Schema::hasTable('leave_request_funding_allocations');
        $credits = $dtrIds->isEmpty()
            ? collect()
            : DB::table('emleaverec')->whereIn('emid', $dtrIds)->where('yrleave', $creditYear)->get();
        $creditsByDtr = $credits->groupBy(fn ($row) => (string) $row->emid);

        $snapshotsByCredit = collect();
        $snapshotsByEmployeeYear = collect();
        if (Schema::hasTable('leave_credit_year_snapshots')) {
            $snapshotCreditIds = $credits->pluck('id')->filter()->values();
            if ($snapshotCreditIds->isNotEmpty()) {
                $snapshotsByCredit = DB::table('leave_credit_year_snapshots')
                    ->whereIn('emleaverec_id', $snapshotCreditIds)
                    ->get()
                    ->groupBy(fn ($row) => (string) $row->emleaverec_id);
            }
            if ($employeeIds->isNotEmpty()) {
                $snapshotsByEmployeeYear = DB::table('leave_credit_year_snapshots')
                    ->whereIn('employee_id', $employeeIds)
                    ->where('credit_year', $creditYear)
                    ->get()
                    ->groupBy(fn ($row) => (string) $row->employee_id . '|' . $creditYear);
            }
        }

        $adjustmentsBySnapshot = collect();
        $snapshotIds = $snapshotsByCredit->flatten(1)->pluck('id')->filter()->values();
        if (Schema::hasTable('leave_credit_adjustments') && $snapshotIds->isNotEmpty()) {
            $silAdjustmentSelect = Schema::hasColumn('leave_credit_adjustments', 'sil_amount')
                ? ', COALESCE(SUM(sil_amount), 0) AS sil'
                : ', 0 AS sil';
            $adjustmentsBySnapshot = DB::table('leave_credit_adjustments')
                ->whereIn('snapshot_id', $snapshotIds)
                ->whereDate('effective_date', '<=', $asOf->toDateString())
                ->selectRaw('snapshot_id, COALESCE(SUM(vl_amount), 0) AS vl, COALESCE(SUM(sl_amount), 0) AS sl'.$silAdjustmentSelect)
                ->groupBy('snapshot_id')
                ->get()
                ->keyBy(fn ($row) => (string) $row->snapshot_id);
        }

        $consumptionThrough = $asOf->year > $creditYear
            ? CarbonImmutable::create($creditYear, 12, 31)
            : $asOf;
        $consumedByEmployee = collect();
        if ($employeeIds->isNotEmpty()) {
            if ($hasSilTransactionSchema) {
                $consumptionQuery = DB::table('leaveconsume as consumed')
                    ->leftJoin('leavefile as filing', 'filing.id', '=', 'consumed.leavefile');
                if ($hasNormalizedFundingSchema) {
                    $activeFinalFunding = DB::table('leave_request_funding_allocations')
                        ->select('leavefile_id')
                        ->where('stage', 'final')
                        ->where('status', 'active')
                        ->distinct();
                    $consumptionQuery->leftJoinSub($activeFinalFunding, 'normalized_final', function ($join): void {
                        $join->on('normalized_final.leavefile_id', '=', 'filing.id');
                    });
                }

                $consumedByEmployee = $consumptionQuery
                    ->whereIn('consumed.emid', $employeeIds)
                    ->whereDate('consumed.dateeffect', '>=', sprintf('%d-01-01', $creditYear))
                    ->whereDate('consumed.dateeffect', '<=', $consumptionThrough->toDateString())
                    ->selectRaw($this->consumptionAggregateSql('consumed', 'filing', true, $hasLeavefileModleave, $hasNormalizedFundingSchema))
                    ->groupBy('consumed.emid')
                    ->get()
                    ->keyBy(fn ($row) => (string) $row->emid);
            } else {
                $consumedByEmployee = DB::table('leaveconsume')
                    ->whereIn('emid', $employeeIds)
                    ->whereDate('dateeffect', '>=', sprintf('%d-01-01', $creditYear))
                    ->whereDate('dateeffect', '<=', $consumptionThrough->toDateString())
                    ->selectRaw('emid, COALESCE(SUM(vl), 0) AS vl, COALESCE(SUM(sl), 0) AS sl, 0 AS sil')
                    ->groupBy('emid')->get()->keyBy(fn ($row) => (string) $row->emid);
            }
        }

        $monetizedByEmployee = collect();
        if ($this->hasMonetizationSchema() && $employeeIds->isNotEmpty()) {
            $monetizedByEmployee = DB::table('leave_credit_monetizations')
                ->whereIn('employee_id', $employeeIds)
                ->where('credit_year', $creditYear)
                ->whereIn('status', ['active', 'reversal'])
                ->whereDate('cutoff_date', '<=', $asOf->toDateString())
                ->selectRaw('employee_id, COALESCE(SUM(CASE WHEN bucket = \'vl\' THEN monetized_units ELSE 0 END),0) AS vl, COALESCE(SUM(CASE WHEN bucket = \'sl\' THEN monetized_units ELSE 0 END),0) AS sl, COALESCE(SUM(CASE WHEN bucket = \'sil\' THEN monetized_units ELSE 0 END),0) AS sil')
                ->groupBy('employee_id')
                ->get()
                ->keyBy(fn ($row) => (string) $row->employee_id);
        }

        $lateByDtr = collect();
        $hasLegacyDtrAmounts = Schema::hasColumn('leavecreditrec', 'vacrec')
            && Schema::hasColumn('leavecreditrec', 'sickrec');
        if (Schema::hasTable('leavecreditrec') && Schema::hasTable('laterecordpost') && $dtrIds->isNotEmpty() && $hasLegacyDtrAmounts) {
            $lateRows = DB::table('leavecreditrec as lc')
                ->join('laterecordpost as lp', 'lp.id', '=', 'lc.recid')
                ->whereIn('lc.emdtrid', $dtrIds)
                ->where('lc.typerec', 5)
                ->where('lc.yrlv', $creditYear)
                ->whereNotNull('lp.postdate')
                ->whereDate('lp.postdate', '<=', $consumptionThrough->toDateString())
                ->orderBy('lc.id')
                ->get(['lc.emdtrid', 'lc.recid', 'lc.vacrec', 'lc.sickrec']);
            $lateByDtr = $lateRows->groupBy(fn ($row) => (string) $row->emdtrid)->map(function (Collection $rows) {
                $unique = $rows->unique(fn ($row) => (string) $row->recid);
                return [
                    'vl' => $unique->sum(fn ($row) => $this->toUnits($row->vacrec ?? 0)),
                    'sl' => $unique->sum(fn ($row) => $this->toUnits($row->sickrec ?? 0)),
                    'warnings' => $unique->count() !== $rows->count()
                        ? ['Duplicate late-conversion leave-credit records were deduplicated by source record.']
                        : [],
                ];
            });

        }

        if (Schema::hasTable('dtr_leave_credit_conversions') && $dtrIds->isNotEmpty()) {
            $conversionRows = DB::table('dtr_leave_credit_conversions')
                ->whereIn('employee_dtr_id', $dtrIds->map(fn ($id) => (string) $id)->all())
                ->where('credit_year', $creditYear)
                ->where('status', 'active')
                ->whereDate('source_date', '<=', $consumptionThrough->toDateString())
                ->get(['employee_dtr_id', 'source_record_id', 'bucket', 'leave_units']);

            foreach ($conversionRows->groupBy(fn ($row) => (string) $row->employee_dtr_id) as $dtrId => $rows) {
                $current = $lateByDtr->get($dtrId, ['vl' => 0, 'sl' => 0, 'sil' => 0, 'warnings' => []]);
                foreach (['vl', 'sl', 'sil'] as $bucket) {
                    $current[$bucket] = (int) ($current[$bucket] ?? 0) + $rows
                        ->where('bucket', $bucket)
                        ->sum(fn ($row) => $this->toUnits($row->leave_units ?? 0));
                }
                $lateByDtr->put($dtrId, $current);
            }
        }

        $reservationsByEmployee = collect();
        if ($includeReservations && $employeeIds->isNotEmpty()) {
            $reservationsByEmployee = $this->pendingReservationsMany(
                $employeeIds->map(fn ($id): int => (int) $id)->all(),
                $creditYear,
                $asOf,
                null,
                $hasSilTransactionSchema,
                $hasLeavefileModleave,
                $hasNormalizedFundingSchema,
            );
        }

        $salaryByEmployee = collect();
        if (Schema::hasTable('emsalary') && Schema::hasTable('salarygrade') && $employeeIds->isNotEmpty()) {
            $salaryByEmployee = DB::table('emsalary as es')
                ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
                ->whereIn('es.emid', $employeeIds)
                ->orderByDesc('es.id')
                ->get(['es.emid', 'sg.dayamt'])
                ->unique(fn ($row) => (string) $row->emid)
                ->keyBy(fn ($row) => (string) $row->emid);
        }

        $results = [];
        foreach ($employees as $employee) {
            $employeeId = (int) ($employee->id ?? $employee->employee_id ?? 0);
            if (empty($employee->dtrid)) {
                $results[$employeeId] = $this->unconfiguredResult($creditYear, $asOf, [
                    'Employee has no DTR identity for leave-credit configuration.',
                ]);
                continue;
            }

            $creditRows = $creditsByDtr->get((string) $employee->dtrid, collect());
            if ($creditRows->isEmpty()) {
                $results[$employeeId] = $this->unconfiguredResult($creditYear, $asOf, [
                    sprintf('Leave credits are not configured for %d.', $creditYear),
                ]);
                continue;
            }
            if ($creditRows->count() !== 1) {
                $results[$employeeId] = $this->unconfiguredResult($creditYear, $asOf, [
                    sprintf('Multiple leave-credit records exist for employee and year %d.', $creditYear),
                ], true);
                continue;
            }

            $credit = $creditRows->first();
            [$snapshot, $snapshotWarning] = $this->resolveSnapshotFromBatch(
                $employeeId,
                (int) $credit->id,
                $creditYear,
                $snapshotsByCredit,
                $snapshotsByEmployeeYear,
            );
            if ($snapshotWarning !== null) {
                $results[$employeeId] = $this->unconfiguredResult($creditYear, $asOf, [$snapshotWarning], true);
                continue;
            }

            $configuration = $this->resolveConfiguration($credit, $snapshot, $creditYear, $asOf);
            if ($configuration['warning'] !== null) {
                $results[$employeeId] = $this->unconfiguredResult($creditYear, $asOf, [$configuration['warning']], true);
                continue;
            }
            $adjustmentRow = $snapshot === null ? null : $adjustmentsBySnapshot->get((string) $snapshot->id);
            $consumed = $consumedByEmployee->get((string) $employeeId);
            $late = $lateByDtr->get((string) $employee->dtrid, ['vl' => 0, 'sl' => 0, 'warnings' => []]);
            $reservation = $reservationsByEmployee->get((string) $employeeId);
            $monetized = $monetizedByEmployee->get((string) $employeeId);
            $monetizedValues = ((int) $configuration['domainVersion'] === LeaveCreditDomainVersion::SIL_AWARE)
                ? ($monetized === null ? [0, 0, 0] : [
                    $this->toUnits($monetized->vl ?? 0),
                    $this->toUnits($monetized->sl ?? 0),
                    $this->toUnits($monetized->sil ?? 0),
                ])
                : [0, 0, 0];

            $results[$employeeId] = $this->buildResultFromConfiguration(
                $creditYear,
                $asOf,
                $snapshot,
                $configuration,
                $adjustmentRow === null ? [0, 0, 0] : [
                    $this->toUnits($adjustmentRow->vl ?? 0),
                    $this->toUnits($adjustmentRow->sl ?? 0),
                    $this->toUnits($adjustmentRow->sil ?? 0),
                ],
                [
                    $this->toUnits($consumed?->vl ?? 0) + (int) ($late['vl'] ?? 0),
                    $this->toUnits($consumed?->sl ?? 0) + (int) ($late['sl'] ?? 0),
                    $this->toUnits($consumed?->sil ?? 0) + (int) ($late['sil'] ?? 0),
                ],
                $late['warnings'] ?? [],
                $reservation === null ? [0, 0, 0] : [
                    $this->toUnits($reservation->vl ?? 0),
                    $this->toUnits($reservation->sl ?? 0),
                    $this->toUnits($reservation->sil ?? 0),
                ],
                $monetizedValues,
                round((float) ($salaryByEmployee->get((string) $employeeId)->dayamt ?? 0), 2),
            );
        }

        if (app(AcademicEnrollmentCreditService::class)->available()) {
            $postedIds = DB::table('academic_enrollment_awards as a')
                ->join('academic_enrollment_dates as d', 'd.id', '=', 'a.date_id')
                ->whereYear('d.event_date', $creditYear)
                ->whereIn('a.employee_id', $employeeIds)
                ->pluck('a.employee_id')
                ->all();
            $affected = array_fill_keys(array_map('intval', $postedIds), true);
            $ruleBranches = DB::table('academic_enrollment_credit_rules')
                ->where('credit_year', $creditYear)
                ->pluck('branch_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            foreach ($employees as $employee) {
                if (! in_array((int) $employee->branch, $ruleBranches, true)) continue;
                $employee->loadMissing('department');
                if ($employee->department?->category === 'academic') {
                    $affected[(int) $employee->id] = true;
                }
            }
            foreach ($employees as $employee) {
                if (isset($affected[(int) $employee->id])) {
                    $results[(int) $employee->id] = $this->calculate($employee, $creditYear, $asOf, null, $includeReservations);
                }
            }
        }

        return $results;
    }

    /** @return array{0: object|null, 1: string|null} */
    private function resolveSnapshotFromBatch(
        int $employeeId,
        int $emleaverecId,
        int $creditYear,
        Collection $snapshotsByCredit,
        Collection $snapshotsByEmployeeYear
    ): array {
        $exactRows = $snapshotsByCredit->get((string) $emleaverecId, collect());
        if ($exactRows->count() > 1) {
            return [null, sprintf('Multiple leave-credit snapshots exist for leave-credit record %d.', $emleaverecId)];
        }
        if ($exactRows->isNotEmpty()) {
            $snapshot = $exactRows->first();
            if ((int) $snapshot->employee_id !== $employeeId || (int) $snapshot->credit_year !== $creditYear) {
                return [null, 'Leave-credit snapshot identity does not match the exact employee/year record.'];
            }
            return [$snapshot, null];
        }

        if ($snapshotsByEmployeeYear->get((string) $employeeId . '|' . $creditYear, collect())->isNotEmpty()) {
            return [null, 'Leave-credit snapshot exists for a different exact legacy leave-credit record.'];
        }

        return [null, null];
    }

    /** @return array<string, mixed> */
    private function buildResultFromConfiguration(
        int $creditYear,
        CarbonImmutable $asOf,
        ?object $snapshot,
        array $configuration,
        array $adjustment,
        array $consumed,
        array $lateWarnings,
        array $reserved,
        array $monetized,
        float $dailySalary
    ): array {
        return $this->buildResult(
            $creditYear,
            $asOf,
            (int) $configuration['effectivityMonth'],
            $configuration['storedEffectivityMonth'] === null ? null : (int) $configuration['storedEffectivityMonth'],
            (string) $configuration['accrualMethod'],
            $snapshot,
            (int) $configuration['earnedMonths'],
            (int) $configuration['openingVl'],
            (int) $configuration['openingSl'],
            (int) $configuration['openingSil'],
            (int) $configuration['monthlyVl'],
            (int) $configuration['monthlySl'],
            (int) $configuration['monthlySil'],
            (int) $configuration['accruedVl'],
            (int) $configuration['accruedSl'],
            (int) $configuration['accruedSil'],
            (int) $adjustment[0],
            (int) $adjustment[1],
            (int) $adjustment[2],
            (int) $consumed[0],
            (int) $consumed[1],
            (int) $consumed[2],
            (int) $reserved[0],
            (int) $reserved[1],
            (int) $reserved[2],
            (int) $monetized[0],
            (int) $monetized[1],
            (int) $monetized[2],
            $configuration['annualGrantVl'] === null ? null : (int) $configuration['annualGrantVl'],
            $configuration['annualGrantSl'] === null ? null : (int) $configuration['annualGrantSl'],
            $configuration['annualGrantSil'] === null ? null : (int) $configuration['annualGrantSil'],
            (int) $configuration['projectedYearVl'],
            (int) $configuration['projectedYearSl'],
            (int) $configuration['projectedYearSil'],
            (int) $configuration['domainVersion'],
            (bool) ($configuration['remainingValueEligibleVl'] ?? true),
            (bool) ($configuration['remainingValueEligibleSl'] ?? true),
            (bool) ($configuration['remainingValueEligibleSil'] ?? true),
            (bool) ($configuration['dtrConversionEnabled'] ?? false),
            $configuration['dtrConversionBucket'] ?? null,
            (bool) ($configuration['dtrConversionEligibleVl'] ?? false),
            (bool) ($configuration['dtrConversionEligibleSl'] ?? false),
            (bool) ($configuration['dtrConversionEligibleSil'] ?? false),
            $dailySalary,
            $lateWarnings,
        );
    }

    /** @return array<string, mixed> */
    private function buildResult(
        int $creditYear,
        CarbonImmutable $asOf,
        int $effectivityMonth,
        ?int $storedEffectivityMonth,
        string $accrualMethod,
        ?object $snapshot,
        int $earnedMonths,
        int $openingVl,
        int $openingSl,
        int $openingSil,
        int $monthlyVl,
        int $monthlySl,
        int $monthlySil,
        int $accruedVl,
        int $accruedSl,
        int $accruedSil,
        int $adjustmentVl,
        int $adjustmentSl,
        int $adjustmentSil,
        int $consumedVl,
        int $consumedSl,
        int $consumedSil,
        int $reservedVl,
        int $reservedSl,
        int $reservedSil,
        int $monetizedVl,
        int $monetizedSl,
        int $monetizedSil,
        ?int $annualGrantVl,
        ?int $annualGrantSl,
        ?int $annualGrantSil,
        int $projectedYearVl,
        int $projectedYearSl,
        int $projectedYearSil,
        int $domainVersion,
        bool $remainingValueEligibleVl,
        bool $remainingValueEligibleSl,
        bool $remainingValueEligibleSil,
        bool $dtrConversionEnabled,
        ?string $dtrConversionBucket,
        bool $dtrConversionEligibleVl,
        bool $dtrConversionEligibleSl,
        bool $dtrConversionEligibleSil,
        float $dailySalary,
        array $warnings
    ): array {
        $isSilAware = $domainVersion === LeaveCreditDomainVersion::SIL_AWARE;
        if (! $isSilAware) {
            $openingSil = 0;
            $monthlySil = 0;
            $accruedSil = 0;
            $adjustmentSil = 0;
            $consumedSil = 0;
            $reservedSil = 0;
            $annualGrantSil = null;
            $projectedYearSil = 0;
            $monetizedVl = 0;
            $monetizedSl = 0;
            $monetizedSil = 0;
            $remainingValueEligibleVl = true;
            $remainingValueEligibleSl = true;
            $remainingValueEligibleSil = false;
            $dtrConversionEnabled = false;
            $dtrConversionBucket = null;
            $dtrConversionEligibleVl = false;
            $dtrConversionEligibleSl = false;
            $dtrConversionEligibleSil = false;
        }

        $vl = $this->bucketBalances->calculate($openingVl, $accruedVl, $adjustmentVl, $consumedVl, $reservedVl);
        $sl = $this->bucketBalances->calculate($openingSl, $accruedSl, $adjustmentSl, $consumedSl, $reservedSl);
        $sil = $this->bucketBalances->calculate($openingSil, $accruedSil, $adjustmentSil, $consumedSil, $reservedSil);
        $earnedVl = $vl['earned'];
        $earnedSl = $sl['earned'];
        $earnedSil = $sil['earned'];
        $remainingVl = $vl['remaining'];
        $remainingSl = $sl['remaining'];
        $remainingSil = $sil['remaining'];
        $availableVl = $vl['available'];
        $availableSl = $sl['available'];
        $availableSil = $sil['available'];
        $displayRemainingVl = max(0, $remainingVl);
        $displayRemainingSl = max(0, $remainingSl);
        $displayRemainingSil = max(0, $remainingSil);

        if ($remainingVl < 0 || $remainingSl < 0 || $remainingSil < 0 || $availableVl < 0 || $availableSl < 0 || $availableSil < 0) {
            $warnings[] = 'Authoritative leave-credit balance is negative.';
        }

        return [
            'configured' => true,
            'integrity_error' => false,
            'credit_year' => $creditYear,
            'as_of_date' => $asOf->toDateString(),
            'effectivity_month' => $effectivityMonth,
            'stored_effectivity_month' => $storedEffectivityMonth,
            'accrual_method' => $accrualMethod,
            'snapshot_id' => $snapshot?->id,
            'snapshot_source' => $snapshot?->source,
            'domain_version' => $domainVersion,
            'is_sil_aware' => $isSilAware,
            'remaining_value_eligible_vl' => $remainingValueEligibleVl,
            'remaining_value_eligible_sl' => $remainingValueEligibleSl,
            'remaining_value_eligible_sil' => $remainingValueEligibleSil,
            'dtr_leave_credit_conversion_enabled' => $dtrConversionEnabled,
            'dtr_leave_credit_conversion_bucket' => $dtrConversionBucket,
            'dtr_leave_credit_conversion_eligible_vl' => $dtrConversionEligibleVl,
            'dtr_leave_credit_conversion_eligible_sl' => $dtrConversionEligibleSl,
            'dtr_leave_credit_conversion_eligible_sil' => $dtrConversionEligibleSil,
            'earned_months' => $earnedMonths,
            'opening_vl' => $this->fromUnits($openingVl),
            'opening_sl' => $this->fromUnits($openingSl),
            'opening_sil' => $this->fromUnits($openingSil),
            'monthly_accrual_vl' => $this->fromUnits($monthlyVl),
            'monthly_accrual_sl' => $this->fromUnits($monthlySl),
            'monthly_accrual_sil' => $this->fromUnits($monthlySil),
            'accrued_vl' => $this->fromUnits($accruedVl),
            'accrued_sl' => $this->fromUnits($accruedSl),
            'accrued_sil' => $this->fromUnits($accruedSil),
            'adjustment_vl' => $this->fromUnits($adjustmentVl),
            'adjustment_sl' => $this->fromUnits($adjustmentSl),
            'adjustment_sil' => $this->fromUnits($adjustmentSil),
            'earned_vl' => $this->fromUnits($earnedVl),
            'earned_sl' => $this->fromUnits($earnedSl),
            'earned_sil' => $this->fromUnits($earnedSil),
            'consumed_vl' => $this->fromUnits($consumedVl),
            'consumed_sl' => $this->fromUnits($consumedSl),
            'consumed_sil' => $this->fromUnits($consumedSil),
            'reserved_vl' => $this->fromUnits($reservedVl),
            'reserved_sl' => $this->fromUnits($reservedSl),
            'reserved_sil' => $this->fromUnits($reservedSil),
            'monetized_vl' => $this->fromUnits($monetizedVl),
            'monetized_sl' => $this->fromUnits($monetizedSl),
            'monetized_sil' => $this->fromUnits($monetizedSil),
            'remaining_vl' => $this->fromUnits($remainingVl),
            'remaining_sl' => $this->fromUnits($remainingSl),
            'remaining_sil' => $this->fromUnits($remainingSil),
            'available_vl' => $this->fromUnits($availableVl),
            'available_sl' => $this->fromUnits($availableSl),
            'available_sil' => $this->fromUnits($availableSil),
            'display_remaining_vl' => $this->fromUnits($displayRemainingVl),
            'display_remaining_sl' => $this->fromUnits($displayRemainingSl),
            'display_remaining_sil' => $this->fromUnits($displayRemainingSil),
            'display_available_vl' => $this->fromUnits(max(0, $availableVl)),
            'display_available_sl' => $this->fromUnits(max(0, $availableSl)),
            'display_available_sil' => $this->fromUnits(max(0, $availableSil)),
            'annual_grant_vl' => $annualGrantVl === null ? null : $this->fromUnits($annualGrantVl),
            'annual_grant_sl' => $annualGrantSl === null ? null : $this->fromUnits($annualGrantSl),
            'annual_grant_sil' => $annualGrantSil === null ? null : $this->fromUnits($annualGrantSil),
            'projected_year_vl' => $this->fromUnits($projectedYearVl),
            'projected_year_sl' => $this->fromUnits($projectedYearSl),
            'projected_year_sil' => $this->fromUnits($projectedYearSil),
            'projected_year_total' => $this->fromUnits($projectedYearVl + $projectedYearSl),
            'projected_year_entitlement' => $this->fromUnits($openingVl + $openingSl + $projectedYearVl + $projectedYearSl),
            'projected_year_total_all_buckets' => $this->fromUnits($projectedYearVl + $projectedYearSl + $projectedYearSil),
            'projected_year_entitlement_all_buckets' => $this->fromUnits($openingVl + $openingSl + $openingSil + $projectedYearVl + $projectedYearSl + $projectedYearSil),
            'earned_total' => $this->fromUnits($earnedVl + $earnedSl + $earnedSil),
            'consumed_total' => $this->fromUnits($consumedVl + $consumedSl + $consumedSil),
            'reserved_total' => $this->fromUnits($reservedVl + $reservedSl + $reservedSil),
            'remaining_total' => $this->fromUnits($remainingVl + $remainingSl + $remainingSil),
            'available_total' => $this->fromUnits($availableVl + $availableSl + $availableSil),
            'available_to_file' => $this->fromUnits($availableVl + $availableSl + $availableSil),
            'daily_salary' => $dailySalary,
            'remaining_leave_value' => round(
                (($remainingValueEligibleVl ? $this->fromUnits($displayRemainingVl) : 0.0)
                    + ($remainingValueEligibleSl ? $this->fromUnits($displayRemainingSl) : 0.0)
                    + ($remainingValueEligibleSil ? $this->fromUnits($displayRemainingSil) : 0.0)) * $dailySalary,
                2
            ),
            'integrity_warnings' => array_values(array_unique($warnings)),
            'opening_vl_units' => $openingVl,
            'opening_sl_units' => $openingSl,
            'opening_sil_units' => $openingSil,
            'earned_vl_units' => $earnedVl,
            'earned_sl_units' => $earnedSl,
            'earned_sil_units' => $earnedSil,
            'consumed_vl_units' => $consumedVl,
            'consumed_sl_units' => $consumedSl,
            'consumed_sil_units' => $consumedSil,
            'reserved_vl_units' => $reservedVl,
            'reserved_sl_units' => $reservedSl,
            'reserved_sil_units' => $reservedSil,
            'remaining_vl_units' => $remainingVl,
            'remaining_sl_units' => $remainingSl,
            'remaining_sil_units' => $remainingSil,
            'available_vl_units' => $availableVl,
            'available_sl_units' => $availableSl,
            'available_sil_units' => $availableSil,
            'monetized_vl_units' => $monetizedVl,
            'monetized_sl_units' => $monetizedSl,
            'monetized_sil_units' => $monetizedSil,
        ];
    }

    public function bucketForLeaveType(string $leaveType): ?string
    {
        return match ($leaveType) {
            'Vacation Leave', 'Forced Leave' => self::BUCKET_VL,
            'Sick Leave' => self::BUCKET_SL,
            default => null,
        };
    }

    /**
     * Resolve a newly filed leave type against the initialized domain.
     *
     * Historical callers intentionally retain bucketForLeaveType()'s legacy
     * behavior. New filing writes must use this domain-aware resolver so a
     * v2 Forced Leave is SIL while a v1 Forced Leave remains VL.
     */
    public function bucketForFilingType(string $leaveType, array $balance): ?string
    {
        $leaveTypeCode = match ($leaveType) {
            'Vacation Leave' => LeaveTypeCatalog::VACATION,
            'Sick Leave' => LeaveTypeCatalog::SICK,
            'Maternity/Paternity' => LeaveTypeCatalog::MATERNITY_PATERNITY,
            'Forced Leave' => LeaveTypeCatalog::FORCED,
            'Others' => LeaveTypeCatalog::OTHERS,
            'Service Incentive Leave' => LeaveTypeCatalog::SERVICE_INCENTIVE,
            default => LeaveTypeCatalog::OTHERS,
        };

        $domainVersion = (int) ($balance['domain_version'] ?? LeaveCreditDomainVersion::LEGACY);
        if (! LeaveCreditDomainVersion::isSupported($domainVersion)) {
            $domainVersion = LeaveCreditDomainVersion::LEGACY;
        }

        return LeaveTypeBucketResolver::resolve($leaveTypeCode, $domainVersion);
    }

    /**
     * Validate a new filing using the balance's frozen domain and return the
     * canonical server-owned bucket allocation.
     *
     * @return array{sl: float, vl: float, sil: float, total: float, bucket: string|null}
     */
    public function validateFilingAllocationWithSil(
        string $leaveType,
        mixed $workingDays,
        mixed $submittedVl,
        mixed $submittedSl,
        mixed $submittedSil,
        array $balance,
        mixed $submittedTotal = null
    ): array {
        $requestedUnits = $this->toUnits($workingDays);
        $submittedVlUnits = $this->toUnits($submittedVl);
        $submittedSlUnits = $this->toUnits($submittedSl);
        $submittedSilUnits = $this->toUnits($submittedSil);

        if ($requestedUnits <= 0) {
            throw new \DomainException('Number of working days must be greater than zero.');
        }

        if (
            $submittedTotal !== null
            && trim((string) $submittedTotal) !== ''
            && $this->toUnits($submittedTotal) !== $requestedUnits
        ) {
            throw new \DomainException('Applied leave total must equal the working-day amount requested.');
        }

        if ($leaveType === 'Service Incentive Leave'
            && ((int) ($balance['domain_version'] ?? LeaveCreditDomainVersion::LEGACY) !== LeaveCreditDomainVersion::SIL_AWARE
                || ! ($balance['configured'] ?? false))) {
            throw new \DomainException('Service Incentive Leave is available only for an initialized SIL-aware year.');
        }

        $bucket = $this->bucketForFilingType($leaveType, $balance);
        if ($bucket === null) {
            if ($submittedVlUnits !== 0 || $submittedSlUnits !== 0 || $submittedSilUnits !== 0) {
                throw new \DomainException('This leave type cannot consume leave credits.');
            }

            return [
                'sl' => 0.0,
                'vl' => 0.0,
                'sil' => 0.0,
                'total' => $this->fromUnits($requestedUnits),
                'bucket' => null,
            ];
        }

        if (! ($balance['configured'] ?? false) || ($balance['integrity_error'] ?? false)) {
            throw new \DomainException(
                $balance['integrity_warnings'][0]
                    ?? sprintf('Leave credits are not configured for %d.', $balance['credit_year'])
            );
        }

        $submittedByBucket = [
            self::BUCKET_VL => $submittedVlUnits,
            self::BUCKET_SL => $submittedSlUnits,
            self::BUCKET_SIL => $submittedSilUnits,
        ];
        foreach (array_keys($submittedByBucket) as $candidate) {
            if ($candidate !== $bucket && $submittedByBucket[$candidate] !== 0) {
                throw new \DomainException('A leave filing may consume exactly one server-selected leave-credit bucket.');
            }
        }

        if ($submittedByBucket[$bucket] !== $requestedUnits) {
            throw new \DomainException(sprintf(
                '%s must apply the exact working-day amount to %s only.',
                $leaveType,
                strtoupper($bucket)
            ));
        }

        $availableKey = 'available_' . $bucket . '_units';
        if ($requestedUnits > (int) ($balance[$availableKey] ?? 0)) {
            throw new \DomainException(sprintf(
                'Requested %s exceeds the available balance of %.3f day(s).',
                strtoupper($bucket),
                (float) ($balance['display_available_' . $bucket] ?? 0)
            ));
        }

        return [
            'sl' => $bucket === self::BUCKET_SL ? $this->fromUnits($requestedUnits) : 0.0,
            'vl' => $bucket === self::BUCKET_VL ? $this->fromUnits($requestedUnits) : 0.0,
            'sil' => $bucket === self::BUCKET_SIL ? $this->fromUnits($requestedUnits) : 0.0,
            'total' => $this->fromUnits($requestedUnits),
            'bucket' => $bucket,
        ];
    }

    /**
     * Validate browser/stored allocation against the server-owned leave mapping.
     *
     * @param array<string, mixed> $balance
     * @return array{float, float, float}
     */
    public function validateFilingAllocation(
        string $leaveType,
        mixed $workingDays,
        mixed $submittedVl,
        mixed $submittedSl,
        array $balance,
        mixed $submittedTotal = null
    ): array {
        $bucket = $this->bucketForLeaveType($leaveType);
        $requestedUnits = $this->toUnits($workingDays);
        $submittedVlUnits = $this->toUnits($submittedVl);
        $submittedSlUnits = $this->toUnits($submittedSl);

        if ($requestedUnits <= 0) {
            throw new \DomainException('Number of working days must be greater than zero.');
        }

        if (
            $submittedTotal !== null
            && trim((string) $submittedTotal) !== ''
            && $this->toUnits($submittedTotal) !== $requestedUnits
        ) {
            throw new \DomainException('Applied leave total must equal the working-day amount requested.');
        }

        if ($bucket === null) {
            if ($submittedVlUnits !== 0 || $submittedSlUnits !== 0) {
                throw new \DomainException('This leave type cannot consume Vacation or Sick Leave credits.');
            }

            return [0.0, 0.0, $this->fromUnits($requestedUnits)];
        }

        if (! $balance['configured'] || $balance['integrity_error']) {
            throw new \DomainException(
                $balance['integrity_warnings'][0]
                    ?? sprintf('Leave credits are not configured for %d.', $balance['credit_year'])
            );
        }

        if ($bucket === self::BUCKET_VL) {
            if ($submittedVlUnits !== $requestedUnits || $submittedSlUnits !== 0) {
                throw new \DomainException('Vacation and Forced Leave must apply the exact working-day amount to VL only.');
            }

            if ($requestedUnits > (int) $balance['available_vl_units']) {
                throw new \DomainException(sprintf(
                    'Requested VL exceeds the available balance of %.3f day(s).',
                    $balance['display_available_vl']
                ));
            }

            return [0.0, $this->fromUnits($requestedUnits), $this->fromUnits($requestedUnits)];
        }

        if ($submittedSlUnits !== $requestedUnits || $submittedVlUnits !== 0) {
            throw new \DomainException('Sick Leave must apply the exact working-day amount to SL only.');
        }

        if ($requestedUnits > (int) $balance['available_sl_units']) {
            throw new \DomainException(sprintf(
                'Requested SL exceeds the available balance of %.3f day(s).',
                $balance['display_available_sl']
            ));
        }

        return [$this->fromUnits($requestedUnits), 0.0, $this->fromUnits($requestedUnits)];
    }

    public function toUnits(mixed $value): int
    {
        $normalized = trim((string) ($value ?? '0'));
        if ($normalized === '' || ! preg_match('/^(-?)(\d*)(?:\.(\d+))?$/', $normalized, $matches)) {
            return 0;
        }

        if (($matches[2] ?? '') === '' && ($matches[3] ?? '') === '') {
            return 0;
        }

        $fraction = str_pad(substr($matches[3] ?? '', 0, 4), 4, '0');
        $units = ((int) ($matches[2] ?: 0) * self::SCALE) + (int) substr($fraction, 0, 3);
        if ((int) $fraction[3] >= 5) {
            $units++;
        }

        return ($matches[1] ?? '') === '-' ? -$units : $units;
    }

    public function fromUnits(int $units): float
    {
        return round($units / self::SCALE, 3);
    }

    /** @return array{0: object|null, 1: string|null} */
    private function resolveSnapshot(
        int $employeeId,
        int $emleaverecId,
        int $creditYear,
        bool $lock
    ): array {
        if (! Schema::hasTable('leave_credit_year_snapshots')) {
            return [null, null];
        }

        $query = DB::table('leave_credit_year_snapshots')
            ->where('emleaverec_id', $emleaverecId)
            ->limit(2);
        if ($lock) {
            $query->lockForUpdate();
        }
        $exactRows = $query->get();

        if ($exactRows->count() > 1) {
            return [null, sprintf('Multiple leave-credit snapshots exist for leave-credit record %d.', $emleaverecId)];
        }

        if ($exactRows->isNotEmpty()) {
            $snapshot = $exactRows->first();
            if ((int) $snapshot->employee_id !== $employeeId || (int) $snapshot->credit_year !== $creditYear) {
                return [null, 'Leave-credit snapshot identity does not match the exact employee/year record.'];
            }

            return [$snapshot, null];
        }

        // A row for the employee/year but a different legacy record is a
        // conflict, not permission to fall back to live legacy values.
        $conflictQuery = DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employeeId)
            ->where('credit_year', $creditYear)
            ->limit(2);
        if ($lock) {
            $conflictQuery->lockForUpdate();
        }
        $conflicts = $conflictQuery->get();

        if ($conflicts->isNotEmpty()) {
            return [null, 'Leave-credit snapshot exists for a different exact legacy leave-credit record.'];
        }

        return [null, null];
    }

    /** @return array<string, int|string|null> */
    private function snapshotConfiguration(object $snapshot, int $creditYear): array
    {
        $source = (string) ($snapshot->source ?? '');
        $domainVersion = (int) ($snapshot->domain_version ?? LeaveCreditDomainVersion::LEGACY);
        $isSilAware = $domainVersion === LeaveCreditDomainVersion::SIL_AWARE;
        $accrualMethod = (string) ($snapshot->accrual_method ?? '');
        $effectivityBasis = (string) ($snapshot->effectivity_basis ?? '');
        $effectivityMonth = (int) ($snapshot->resolved_effectivity_month ?? 0);
        $openingVl = $this->toUnits($snapshot->opening_vl ?? 0);
        $openingSl = $this->toUnits($snapshot->opening_sl ?? 0);
        $openingSil = $isSilAware ? $this->toUnits($snapshot->opening_sil ?? 0) : 0;
        $monthlyVl = $this->toUnits($snapshot->vl_credit_amount ?? 0);
        $monthlySl = $this->toUnits($snapshot->sl_credit_amount ?? 0);
        $monthlySil = $isSilAware ? $this->toUnits($snapshot->sil_credit_amount ?? 0) : 0;
        $annualGrantVl = $snapshot->calculated_annual_grant_vl === null
            ? null
            : $this->toUnits($snapshot->calculated_annual_grant_vl);
        $annualGrantSl = $snapshot->calculated_annual_grant_sl === null
            ? null
            : $this->toUnits($snapshot->calculated_annual_grant_sl);
        $annualGrantSil = ! $isSilAware || $snapshot->calculated_annual_grant_sil === null
            ? null
            : $this->toUnits($snapshot->calculated_annual_grant_sil);
        $remainingValueEligibleVl = $isSilAware
            ? (bool) ($snapshot->remaining_value_eligible_vl ?? true)
            : true;
        $remainingValueEligibleSl = $isSilAware
            ? (bool) ($snapshot->remaining_value_eligible_sl ?? true)
            : true;
        $remainingValueEligibleSil = $isSilAware
            ? (bool) ($snapshot->remaining_value_eligible_sil ?? true)
            : false;
        $dtrConversionEnabled = $isSilAware
            ? (bool) ($snapshot->dtr_leave_credit_conversion_enabled ?? false)
            : false;
        $dtrConversionBucket = $dtrConversionEnabled
            ? strtolower(trim((string) ($snapshot->dtr_leave_credit_conversion_bucket ?? '')))
            : null;
        if (! in_array($dtrConversionBucket, [self::BUCKET_VL, self::BUCKET_SL, self::BUCKET_SIL], true)) {
            $dtrConversionBucket = null;
        }
        $dtrFlagColumns = [
            'dtr_leave_credit_conversion_eligible_vl',
            'dtr_leave_credit_conversion_eligible_sl',
            'dtr_leave_credit_conversion_eligible_sil',
        ];
        $hasExplicitDtrFlags = collect($dtrFlagColumns)->contains(
            fn (string $column): bool => array_key_exists($column, (array) $snapshot) && $snapshot->{$column} !== null
        );
        $dtrConversionEligibleVl = $hasExplicitDtrFlags
            ? (bool) ($snapshot->dtr_leave_credit_conversion_eligible_vl ?? false)
            : $dtrConversionEnabled && $dtrConversionBucket === self::BUCKET_VL;
        $dtrConversionEligibleSl = $hasExplicitDtrFlags
            ? (bool) ($snapshot->dtr_leave_credit_conversion_eligible_sl ?? false)
            : $dtrConversionEnabled && $dtrConversionBucket === self::BUCKET_SL;
        $dtrConversionEligibleSil = $hasExplicitDtrFlags
            ? (bool) ($snapshot->dtr_leave_credit_conversion_eligible_sil ?? false)
            : $dtrConversionEnabled && $dtrConversionBucket === self::BUCKET_SIL;

        $warning = null;
        if (! LeaveCreditDomainVersion::isSupported($domainVersion)) {
            $warning = sprintf('Leave-credit snapshot domain version is invalid for %d.', $creditYear);
        } elseif (! in_array($source, ['legacy', 'policy'], true)) {
            $warning = sprintf('Leave-credit snapshot source is invalid for %d.', $creditYear);
        } elseif (! in_array($accrualMethod, ['monthly', 'annual_upfront'], true)) {
            $warning = sprintf('Leave-credit snapshot strategy is invalid for %d.', $creditYear);
        } elseif (! in_array($effectivityBasis, ['calendar_year', 'hire_month', 'configured_month'], true)) {
            $warning = sprintf('Leave-credit snapshot effectivity basis is invalid for %d.', $creditYear);
        } elseif ($effectivityMonth < 1 || $effectivityMonth > 12) {
            $warning = sprintf('Leave-credit snapshot effectivity month is invalid for %d.', $creditYear);
        } elseif ($openingVl < 0 || $openingSl < 0 || $openingSil < 0 || $monthlyVl < 0 || $monthlySl < 0 || $monthlySil < 0) {
            $warning = sprintf('Leave-credit snapshot contains a negative amount for %d.', $creditYear);
        } elseif ($accrualMethod === 'monthly' && ($annualGrantVl !== null || $annualGrantSl !== null || $annualGrantSil !== null)) {
            $warning = 'Monthly leave-credit snapshots cannot contain annual grant values.';
        } elseif ($accrualMethod === 'annual_upfront'
            && ($annualGrantVl === null || $annualGrantSl === null || $annualGrantVl < 0 || $annualGrantSl < 0
                || ($isSilAware && ($annualGrantSil === null || $annualGrantSil < 0)))) {
            $warning = 'Annual-upfront leave-credit snapshots must contain nonnegative annual grants.';
        }

        return [
            'warning' => $warning,
            'domain_version' => $domainVersion,
            'effectivity_month' => $effectivityMonth,
            'accrual_method' => $accrualMethod,
            'opening_vl' => $openingVl,
            'opening_sl' => $openingSl,
            'opening_sil' => $openingSil,
            'monthly_vl' => $monthlyVl,
            'monthly_sl' => $monthlySl,
            'monthly_sil' => $monthlySil,
            'annual_grant_vl' => $annualGrantVl,
            'annual_grant_sl' => $annualGrantSl,
            'annual_grant_sil' => $annualGrantSil,
            'remaining_value_eligible_vl' => $remainingValueEligibleVl,
            'remaining_value_eligible_sl' => $remainingValueEligibleSl,
            'remaining_value_eligible_sil' => $remainingValueEligibleSil,
            'dtr_leave_credit_conversion_enabled' => $dtrConversionEnabled,
            'dtr_leave_credit_conversion_bucket' => $dtrConversionBucket,
            'dtr_leave_credit_conversion_eligible_vl' => $dtrConversionEligibleVl,
            'dtr_leave_credit_conversion_eligible_sl' => $dtrConversionEligibleSl,
            'dtr_leave_credit_conversion_eligible_sil' => $dtrConversionEligibleSil,
        ];
    }

    /** @return array{int, int, int} */
    private function effectiveAdjustments(int $snapshotId, CarbonImmutable $asOf): array
    {
        if (! Schema::hasTable('leave_credit_adjustments')) {
            return [0, 0, 0];
        }

        $silSelect = Schema::hasColumn('leave_credit_adjustments', 'sil_amount')
            ? ', COALESCE(SUM(sil_amount), 0) AS sil'
            : ', 0 AS sil';
        $row = DB::table('leave_credit_adjustments')
            ->where('snapshot_id', $snapshotId)
            ->whereDate('effective_date', '<=', $asOf->toDateString())
            ->selectRaw('COALESCE(SUM(vl_amount), 0) AS vl, COALESCE(SUM(sl_amount), 0) AS sl'.$silSelect)
            ->first();

        return [$this->toUnits($row->vl ?? 0), $this->toUnits($row->sl ?? 0), $this->toUnits($row->sil ?? 0)];
    }

    private function earnedMonths(int $creditYear, CarbonImmutable $asOf, int $effectivityMonth): int
    {
        if ($asOf->year < $creditYear) {
            return 0;
        }

        $asOfMonth = $asOf->year > $creditYear ? 12 : $asOf->month;

        return $asOfMonth < $effectivityMonth ? 0 : $asOfMonth - $effectivityMonth + 1;
    }

    /** @return array{int, int, int} */
    private function finalLeaveConsumption(
        int $employeeId,
        int $creditYear,
        CarbonImmutable $asOf,
        ?int $excludeLeaveRequestId
    ): array {
        $consumptionThrough = $asOf->year > $creditYear
            ? CarbonImmutable::create($creditYear, 12, 31)
            : $asOf;
        if (! $this->hasSilTransactionSchema()) {
            $legacy = DB::table('leaveconsume')
                ->where('emid', $employeeId)
                ->whereDate('dateeffect', '>=', sprintf('%d-01-01', $creditYear))
                ->whereDate('dateeffect', '<=', $consumptionThrough->toDateString())
                ->when($excludeLeaveRequestId !== null, fn ($query) => $query->where(function ($rows) use ($excludeLeaveRequestId): void {
                    $rows->whereNull('leavefile')->orWhere('leavefile', '!=', $excludeLeaveRequestId);
                }))
                ->selectRaw('COALESCE(SUM(vl), 0) AS vl, COALESCE(SUM(sl), 0) AS sl')
                ->first();

            return [$this->toUnits($legacy->vl ?? 0), $this->toUnits($legacy->sl ?? 0), 0];
        }

        $hasNormalizedFundingSchema = Schema::hasTable('leave_request_funding_allocations');
        $query = DB::table('leaveconsume as consumed')
            ->leftJoin('leavefile as filing', 'filing.id', '=', 'consumed.leavefile')
            ->where('consumed.emid', $employeeId)
            ->whereDate('consumed.dateeffect', '>=', sprintf('%d-01-01', $creditYear))
            ->whereDate('consumed.dateeffect', '<=', $consumptionThrough->toDateString());

        if ($hasNormalizedFundingSchema) {
            $activeFinalFunding = DB::table('leave_request_funding_allocations')
                ->select('leavefile_id')
                ->where('stage', 'final')
                ->where('status', 'active')
                ->distinct();
            $query->leftJoinSub($activeFinalFunding, 'normalized_final', function ($join): void {
                $join->on('normalized_final.leavefile_id', '=', 'filing.id');
            });
        }

        if ($excludeLeaveRequestId !== null) {
            $query->where(function ($rows) use ($excludeLeaveRequestId): void {
                $rows->whereNull('consumed.leavefile')->orWhere('consumed.leavefile', '!=', $excludeLeaveRequestId);
            });
        }

        $row = $query->selectRaw($this->consumptionAggregateSql(
            'consumed',
            'filing',
            false,
            null,
            $hasNormalizedFundingSchema,
        ))->first();

        return [$this->toUnits($row->vl ?? 0), $this->toUnits($row->sl ?? 0), $this->toUnits($row->sil ?? 0)];
    }

    /** @return array{int, int, int, array<int, string>} */
    private function lateConversionConsumption(
        int $employeeDtrId,
        int $creditYear,
        CarbonImmutable $asOf,
        ?int $excludeLateRecordId = null
    ): array
    {
        if (! Schema::hasTable('leavecreditrec') || ! Schema::hasTable('laterecordpost')
            || ! Schema::hasColumn('leavecreditrec', 'vacrec')
            || ! Schema::hasColumn('leavecreditrec', 'sickrec')) {
            return [0, 0, 0, []];
        }

        $consumptionThrough = $asOf->year > $creditYear
            ? CarbonImmutable::create($creditYear, 12, 31)
            : $asOf;
        $rows = DB::table('leavecreditrec as lc')
            ->join('laterecordpost as lp', 'lp.id', '=', 'lc.recid')
            ->where('lc.emdtrid', $employeeDtrId)
            ->where('lc.typerec', 5)
            ->where('lc.yrlv', $creditYear)
            ->whereNotNull('lp.postdate')
            ->whereDate('lp.postdate', '<=', $consumptionThrough->toDateString())
            ->when($excludeLateRecordId !== null, fn ($query) => $query->where('lp.id', '!=', $excludeLateRecordId))
            ->orderBy('lc.id')
            ->get(['lc.recid', 'lc.vacrec', 'lc.sickrec']);

        $unique = $rows->unique(static fn ($row) => (string) $row->recid);
        $warnings = $unique->count() !== $rows->count()
            ? ['Duplicate late-conversion leave-credit records were deduplicated by source record.']
            : [];

        $vl = $unique->sum(fn ($row) => $this->toUnits($row->vacrec ?? 0));
        $sl = $unique->sum(fn ($row) => $this->toUnits($row->sickrec ?? 0));
        $sil = 0;

        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            $conversionQuery = DB::table('dtr_leave_credit_conversions')
                ->where('employee_dtr_id', (string) $employeeDtrId)
                ->where('credit_year', $creditYear)
                ->where('status', 'active')
                ->whereDate('source_date', '<=', $consumptionThrough->toDateString());

            if ($excludeLateRecordId !== null) {
                $conversionQuery->where('source_record_id', '!=', $excludeLateRecordId);
            }

            $conversionRows = $conversionQuery->get(['bucket', 'leave_units']);
            $vl += $conversionRows->where('bucket', 'vl')->sum(fn ($row) => $this->toUnits($row->leave_units ?? 0));
            $sl += $conversionRows->where('bucket', 'sl')->sum(fn ($row) => $this->toUnits($row->leave_units ?? 0));
            $sil += $conversionRows->where('bucket', 'sil')->sum(fn ($row) => $this->toUnits($row->leave_units ?? 0));
        }

        return [$vl, $sl, $sil, $warnings];
    }

    /** @return array{int, int, int} */
    private function pendingReservations(
        int $employeeId,
        int $creditYear,
        CarbonImmutable $asOf,
        ?int $excludeLeaveRequestId
    ): array {
        $row = $this->pendingReservationsMany(
            [$employeeId],
            $creditYear,
            $asOf,
            $excludeLeaveRequestId,
            null,
            null,
            null,
        )->get((string) $employeeId);

        return [
            $this->toUnits($row->vl ?? 0),
            $this->toUnits($row->sl ?? 0),
            $this->toUnits($row->sil ?? 0),
        ];
    }

    /** @param array<int, int> $employeeIds @return Collection<string, object> */
    private function pendingReservationsMany(
        array $employeeIds,
        int $creditYear,
        CarbonImmutable $asOf,
        ?int $excludeLeaveRequestId = null,
        ?bool $hasSilTransactionSchema = null,
        ?bool $hasLeavefileModleave = null,
        ?bool $hasNormalizedFundingSchema = null,
    ): Collection {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        $reservations = collect();
        foreach ($employeeIds as $employeeId) {
            $reservations->put((string) $employeeId, (object) [
                'emid' => $employeeId,
                'vl' => 0.0,
                'sl' => 0.0,
                'sil' => 0.0,
            ]);
        }

        if ($employeeIds === []) {
            return $reservations;
        }

        $query = DB::table('leavefile as filing')
            ->whereIn('filing.emid', $employeeIds)
            ->whereYear('filing.filingdate', $creditYear)
            ->whereNotExists(function ($finalized) use ($asOf) {
                $finalized->selectRaw('1')
                    ->from('leaveconsume as finalized')
                    ->whereColumn('finalized.leavefile', 'filing.id')
                    ->whereDate('finalized.dateeffect', '<=', $asOf->toDateString());
            });
        $this->activeLifecycle->apply($query, $asOf, 'filing');

        if ($excludeLeaveRequestId !== null) {
            $query->where('filing.id', '!=', $excludeLeaveRequestId);
        }

        $hasSilTransactionSchema ??= $this->hasSilTransactionSchema();
        $hasLeavefileModleave ??= Schema::hasColumn('leavefile', 'modleave');
        $hasNormalizedFundingSchema ??= Schema::hasTable('leave_request_funding_allocations');
        $filingColumns = [
            'filing.id',
            'filing.emid',
            'filing.vlnoday',
            'filing.slnoday',
        ];
        if ($hasLeavefileModleave) {
            $filingColumns[] = 'filing.modleave';
        }
        if ($hasSilTransactionSchema) {
            $filingColumns[] = 'filing.leave_credit_bucket';
            $filingColumns[] = 'filing.silnoday';
        }

        $filings = $query->orderBy('filing.id')->get($filingColumns);

        $normalizedByLeave = collect();
        if ($hasNormalizedFundingSchema && $filings->isNotEmpty()) {
            $normalizedByLeave = DB::table('leave_request_funding_allocations')
                ->whereIn('leavefile_id', $filings->pluck('id')->all())
                ->where('stage', 'requested')
                ->where('status', 'active')
                ->where('funding_kind', 'leave_credit')
                ->selectRaw('leavefile_id, bucket, COALESCE(SUM(days), 0) AS days')
                ->groupBy('leavefile_id', 'bucket')
                ->get()
                ->groupBy(fn ($row) => (string) $row->leavefile_id);
        }

        $reserved = [];
        foreach ($employeeIds as $employeeId) {
            $reserved[(string) $employeeId] = [self::BUCKET_VL => 0, self::BUCKET_SL => 0, self::BUCKET_SIL => 0];
        }
        $hasSil = $hasSilTransactionSchema;

        foreach ($filings as $filing) {
            $employeeKey = (string) $filing->emid;
            if (! isset($reserved[$employeeKey])) {
                $reserved[$employeeKey] = [self::BUCKET_VL => 0, self::BUCKET_SL => 0, self::BUCKET_SIL => 0];
            }
            $explicit = $normalizedByLeave->get((string) $filing->id, collect());
            if ($explicit->isNotEmpty()) {
                foreach ($explicit as $row) {
                    if (isset($reserved[$employeeKey][$row->bucket])) {
                        $reserved[$employeeKey][$row->bucket] += $this->toUnits($row->days);
                    }
                }
                continue;
            }

            $legacyBucket = $filing->leave_credit_bucket ?? null;
            $legacyType = $hasLeavefileModleave ? (int) ($filing->modleave ?? 0) : null;
            $legacyVl = ! $hasSil
                || $legacyBucket === self::BUCKET_VL
                || ($hasLeavefileModleave && $legacyBucket === null && in_array($legacyType, [1, 4], true));
            $legacySl = ! $hasSil
                || $legacyBucket === self::BUCKET_SL
                || ($hasLeavefileModleave && $legacyBucket === null && $legacyType === 2);
            $legacySil = $hasSil && $legacyBucket === self::BUCKET_SIL;

            if ($legacyVl) {
                $reserved[$employeeKey][self::BUCKET_VL] += $this->toUnits($filing->vlnoday ?? 0);
            }
            if ($legacySl) {
                $reserved[$employeeKey][self::BUCKET_SL] += $this->toUnits($filing->slnoday ?? 0);
            }
            if ($legacySil && $hasSil) {
                $reserved[$employeeKey][self::BUCKET_SIL] += $this->toUnits($filing->silnoday ?? 0);
            }
        }

        if (Schema::hasTable('leave_monetization_reservations')) {
            $claims = DB::table('leave_monetization_reservations')->whereIn('employee_id', $employeeIds)
                ->where('credit_year', $creditYear)->where('state', 'active')
                ->get(['employee_id', 'bucket', 'days']);
            foreach ($claims as $claim) {
                $key = (string) $claim->employee_id;
                if (isset($reserved[$key][$claim->bucket])) {
                    $reserved[$key][$claim->bucket] += $this->toUnits($claim->days);
                }
            }
        }
        foreach ($reserved as $employeeKey => $values) {
            $reservations->put($employeeKey, (object) [
                'emid' => (int) $employeeKey,
                'vl' => $this->fromUnits($values[self::BUCKET_VL]),
                'sl' => $this->fromUnits($values[self::BUCKET_SL]),
                'sil' => $this->fromUnits($values[self::BUCKET_SIL]),
            ]);
        }

        return $reservations;
    }

    private function consumptionAggregateSql(
        string $consumed,
        string $filing,
        bool $includeEmployee = true,
        ?bool $hasLegacyTypeMapping = null,
        ?bool $hasNormalizedFundingSchema = null,
    ): string
    {
        $prefix = $includeEmployee ? $consumed.'.emid AS emid, ' : '';
        $legacyTypeMapping = $hasLegacyTypeMapping ?? Schema::hasColumn('leavefile', 'modleave');
        $normalizedFunding = $hasNormalizedFundingSchema ?? Schema::hasTable('leave_request_funding_allocations');
        $hasActiveFinalAllocation = $normalizedFunding
            ? 'normalized_final.leavefile_id IS NOT NULL'
            : '0 = 1';
        $legacyVl = $legacyTypeMapping
            ? " OR ({$filing}.leave_credit_bucket IS NULL AND {$filing}.modleave IN (1, 4))"
            : '';
        $legacySl = $legacyTypeMapping
            ? " OR ({$filing}.leave_credit_bucket IS NULL AND {$filing}.modleave = 2)"
            : '';

        return $prefix
            ."COALESCE(SUM(CASE WHEN {$filing}.id IS NULL OR {$hasActiveFinalAllocation} OR {$filing}.leave_credit_bucket = 'vl'{$legacyVl} THEN {$consumed}.vl ELSE 0 END), 0) AS vl, "
            ."COALESCE(SUM(CASE WHEN {$filing}.id IS NULL OR {$hasActiveFinalAllocation} OR {$filing}.leave_credit_bucket = 'sl'{$legacySl} THEN {$consumed}.sl ELSE 0 END), 0) AS sl, "
            ."COALESCE(SUM(CASE WHEN {$filing}.id IS NOT NULL AND ({$hasActiveFinalAllocation} OR {$filing}.leave_credit_bucket = 'sil') THEN {$consumed}.sil ELSE 0 END), 0) AS sil";
    }

    private function reservationAggregateSql(string $filing, bool $includeEmployee = true, ?bool $hasLegacyTypeMapping = null): string
    {
        $prefix = $includeEmployee ? $filing.'.emid AS emid, ' : '';
        $legacyTypeMapping = $hasLegacyTypeMapping ?? Schema::hasColumn('leavefile', 'modleave');
        $legacyVl = $legacyTypeMapping
            ? " OR ({$filing}.leave_credit_bucket IS NULL AND {$filing}.modleave IN (1, 4))"
            : '';
        $legacySl = $legacyTypeMapping
            ? " OR ({$filing}.leave_credit_bucket IS NULL AND {$filing}.modleave = 2)"
            : '';

        return $prefix
            ."COALESCE(SUM(CASE WHEN {$filing}.leave_credit_bucket = 'vl'{$legacyVl} THEN {$filing}.vlnoday ELSE 0 END), 0) AS vl, "
            ."COALESCE(SUM(CASE WHEN {$filing}.leave_credit_bucket = 'sl'{$legacySl} THEN {$filing}.slnoday ELSE 0 END), 0) AS sl, "
            ."COALESCE(SUM(CASE WHEN {$filing}.leave_credit_bucket = 'sil' THEN {$filing}.silnoday ELSE 0 END), 0) AS sil";
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function monetizedConsumption(int $employeeId, int $creditYear, CarbonImmutable $asOf): array
    {
        if (! $this->hasMonetizationSchema()) {
            return [0, 0, 0];
        }

        $row = DB::table('leave_credit_monetizations')
            ->where('employee_id', $employeeId)
            ->where('credit_year', $creditYear)
            ->whereIn('status', ['active', 'reversal'])
            ->whereDate('cutoff_date', '<=', $asOf->toDateString())
            ->selectRaw("COALESCE(SUM(CASE WHEN bucket = 'vl' THEN monetized_units ELSE 0 END), 0) AS vl, COALESCE(SUM(CASE WHEN bucket = 'sl' THEN monetized_units ELSE 0 END), 0) AS sl, COALESCE(SUM(CASE WHEN bucket = 'sil' THEN monetized_units ELSE 0 END), 0) AS sil")
            ->first();

        return [
            $this->toUnits($row->vl ?? 0),
            $this->toUnits($row->sl ?? 0),
            $this->toUnits($row->sil ?? 0),
        ];
    }

    private function hasMonetizationSchema(): bool
    {
        if (! Schema::hasTable('leave_credit_monetizations')) {
            return false;
        }

        foreach (['employee_id', 'credit_year', 'cutoff_date', 'bucket', 'monetized_units', 'status'] as $column) {
            if (! Schema::hasColumn('leave_credit_monetizations', $column)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Freeze the rows that contribute to an Available-at-cutoff calculation.
     * The caller already holds the employee -> emleaverec -> snapshot locks;
     * these child reads therefore use the same deterministic order for the
     * monetization cutoff path without introducing table-wide locks.
     */
    private function lockBalanceInputs(
        int $employeeId,
        int $employeeDtrId,
        int $creditYear,
        CarbonImmutable $asOf,
        ?int $snapshotId,
    ): void {
        if ($snapshotId !== null && Schema::hasTable('leave_credit_adjustments')) {
            DB::table('leave_credit_adjustments')
                ->where('snapshot_id', $snapshotId)
                ->whereDate('effective_date', '<=', $asOf->toDateString())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        if (Schema::hasTable('leavefile')) {
            $filings = DB::table('leavefile')
                ->where('emid', $employeeId)
                ->whereYear('filingdate', $creditYear)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            if (Schema::hasTable('leavehrapp') && $filings->isNotEmpty()) {
                DB::table('leavehrapp')
                    ->whereIn('leavefile', $filings->pluck('id')->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            if (Schema::hasTable('leave_request_funding_allocations') && $filings->isNotEmpty()) {
                DB::table('leave_request_funding_allocations')
                    ->whereIn('leavefile_id', $filings->pluck('id')->all())
                    ->whereIn('status', ['active', 'superseded'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }
        }

        if (Schema::hasTable('leaveconsume')) {
            DB::table('leaveconsume')
                ->where('emid', $employeeId)
                ->whereDate('dateeffect', '>=', sprintf('%d-01-01', $creditYear))
                ->whereDate('dateeffect', '<=', ($asOf->year > $creditYear
                    ? sprintf('%d-12-31', $creditYear)
                    : $asOf->toDateString()))
                ->orderBy('int')
                ->lockForUpdate()
                ->get();
        }

        if (Schema::hasTable('leavecreditrec')) {
            $lateRows = DB::table('leavecreditrec')
                ->where('emdtrid', $employeeDtrId)
                ->where('yrlv', $creditYear)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['recid']);

            if (Schema::hasTable('laterecordpost') && $lateRows->isNotEmpty()) {
                DB::table('laterecordpost')
                    ->whereIn('id', $lateRows->pluck('recid')->filter()->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }
        }

        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            DB::table('dtr_leave_credit_conversions')
                ->where('employee_dtr_id', (string) $employeeDtrId)
                ->where('credit_year', $creditYear)
                ->whereDate('source_date', '<=', ($asOf->year > $creditYear
                    ? sprintf('%d-12-31', $creditYear)
                    : $asOf->toDateString()))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        if ($this->hasMonetizationSchema()) {
            DB::table('leave_credit_monetizations')
                ->where('employee_id', $employeeId)
                ->where('credit_year', $creditYear)
                ->whereDate('cutoff_date', '<=', $asOf->toDateString())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }
    }

    /** @return array<string, mixed> */
    private function completeAuthorityBalance(
        EmployeeModel $employee,
        int $creditYear,
        CarbonImmutable $asOf,
        ?int $excludeLeaveRequestId = null,
        bool $includeReservations = true,
    ): array {
        $balance = app(LeaveCreditReconciliationService::class)->balance(
            $employee,
            $creditYear,
            $asOf,
            $excludeLeaveRequestId,
            $includeReservations,
        );
        $dailySalary = $this->dailySalary((int) $employee->id);
        $remainingLeaveValue = round(
            ((($balance['remaining_value_eligible_vl'] ?? true) ? (float) ($balance['display_remaining_vl'] ?? 0) : 0)
                + (($balance['remaining_value_eligible_sl'] ?? true) ? (float) ($balance['display_remaining_sl'] ?? 0) : 0)
                + (($balance['remaining_value_eligible_sil'] ?? false) ? (float) ($balance['display_remaining_sil'] ?? 0) : 0)
                + (($balance['remaining_value_eligible_birthday'] ?? false) ? max(0.0, (float) ($balance['remaining_birthday'] ?? 0)) : 0))
                * $dailySalary,
            2,
        );

        return array_replace($balance, [
            'daily_salary' => $dailySalary,
            'remaining_leave_value' => $remainingLeaveValue,
        ]);
    }

    private function hasSilTransactionSchema(): bool
    {
        return Schema::hasColumn('leavefile', 'leave_credit_bucket')
            && Schema::hasColumn('leavefile', 'silnoday')
            && Schema::hasColumn('leaveconsume', 'sil');
    }

    private function dailySalary(int $employeeId): float
    {
        if (! Schema::hasTable('emsalary') || ! Schema::hasTable('salarygrade')) {
            return 0.0;
        }

        return round((float) (DB::table('emsalary as es')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->where('es.emid', $employeeId)
            ->orderByDesc('es.id')
            ->value('sg.dayamt') ?? 0), 2);
    }

    /** @return array<string, mixed> */
    private function unconfiguredResult(
        int $creditYear,
        CarbonImmutable $asOf,
        array $warnings,
        bool $integrityError = false
    ): array {
        return [
            'configured' => false,
            'integrity_error' => $integrityError,
            'credit_year' => $creditYear,
            'as_of_date' => $asOf->toDateString(),
            'effectivity_month' => 1,
            'stored_effectivity_month' => null,
            'earned_months' => 0,
            'opening_vl' => 0.0,
            'opening_sl' => 0.0,
            'opening_sil' => 0.0,
            'monthly_accrual_vl' => 0.0,
            'monthly_accrual_sl' => 0.0,
            'monthly_accrual_sil' => 0.0,
            'accrued_vl' => 0.0,
            'accrued_sl' => 0.0,
            'accrued_sil' => 0.0,
            'adjustment_vl' => 0.0,
            'adjustment_sl' => 0.0,
            'adjustment_sil' => 0.0,
            'earned_vl' => 0.0,
            'earned_sl' => 0.0,
            'earned_sil' => 0.0,
            'consumed_vl' => 0.0,
            'consumed_sl' => 0.0,
            'consumed_sil' => 0.0,
            'reserved_vl' => 0.0,
            'reserved_sl' => 0.0,
            'reserved_sil' => 0.0,
            'monetized_vl' => 0.0,
            'monetized_sl' => 0.0,
            'monetized_sil' => 0.0,
            'remaining_vl' => 0.0,
            'remaining_sl' => 0.0,
            'remaining_sil' => 0.0,
            'available_vl' => 0.0,
            'available_sl' => 0.0,
            'available_sil' => 0.0,
            'display_remaining_vl' => 0.0,
            'display_remaining_sl' => 0.0,
            'display_remaining_sil' => 0.0,
            'display_available_vl' => 0.0,
            'display_available_sl' => 0.0,
            'display_available_sil' => 0.0,
            'projected_year_vl' => 0.0,
            'projected_year_sl' => 0.0,
            'projected_year_sil' => 0.0,
            'projected_year_total' => 0.0,
            'projected_year_entitlement' => 0.0,
            'projected_year_total_all_buckets' => 0.0,
            'projected_year_entitlement_all_buckets' => 0.0,
            'annual_grant_vl' => null,
            'annual_grant_sl' => null,
            'annual_grant_sil' => null,
            'accrual_method' => null,
            'snapshot_id' => null,
            'snapshot_source' => null,
            'domain_version' => null,
            'is_sil_aware' => false,
            'remaining_value_eligible_vl' => true,
            'remaining_value_eligible_sl' => true,
            'remaining_value_eligible_sil' => false,
            'dtr_leave_credit_conversion_enabled' => false,
            'dtr_leave_credit_conversion_bucket' => null,
            'daily_salary' => 0.0,
            'remaining_leave_value' => 0.0,
            'integrity_warnings' => $warnings,
            'opening_vl_units' => 0,
            'opening_sl_units' => 0,
            'opening_sil_units' => 0,
            'earned_vl_units' => 0,
            'earned_sl_units' => 0,
            'earned_sil_units' => 0,
            'consumed_vl_units' => 0,
            'consumed_sl_units' => 0,
            'consumed_sil_units' => 0,
            'reserved_vl_units' => 0,
            'reserved_sl_units' => 0,
            'reserved_sil_units' => 0,
            'remaining_vl_units' => 0,
            'remaining_sl_units' => 0,
            'remaining_sil_units' => 0,
            'available_vl_units' => 0,
            'available_sl_units' => 0,
            'available_sil_units' => 0,
            'monetized_vl_units' => 0,
            'monetized_sl_units' => 0,
            'monetized_sil_units' => 0,
        ];
    }
}
