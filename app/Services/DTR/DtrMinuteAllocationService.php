<?php

declare(strict_types=1);

namespace App\Services\DTR;

use App\Models\DtrLeaveCreditConversion;
use App\Models\DtrMinuteAllocation;
use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Models\LateRecordPost;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Support\Leave\LeaveCreditBucket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class DtrMinuteAllocationService
{
    public function __construct(
        private readonly DtrLeaveCreditSourceService $sources,
        private readonly DtrLeaveCreditConversionService $conversions,
        private readonly LeaveCreditBalanceService $balances,
    ) {
    }

    public function isAvailable(): bool
    {
        return Schema::hasTable('dtr_minute_allocations');
    }

    /**
     * @return array<string, mixed>
     */
    public function frame(EmployeeModel $employee, string $from, string $to, bool $lock = false, ?int $ignoreSalaryPostId = null): array
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException('DTR minute allocation is unavailable until its migration is applied.');
        }

        $sources = $this->sources->list($employee, $from, $to)
            ->sortBy(fn (array $source): string => sprintf('%s-%010d', $source['source_date'], $source['dtr_record_id']))
            ->values();

        $ids = $sources->pluck('dtr_record_id')->map(fn ($id): int => (int) $id)->all();
        $allocations = collect();
        if ($ids !== []) {
            $query = DtrMinuteAllocation::query()
                ->where('employee_dtr_id', (string) $employee->dtrid)
                ->whereIn('dtr_record_id', $ids)
                ->where('status', 'active');
            if ($lock) {
                $query->lockForUpdate();
            }
            $allocations = $query->get();
        }

        $bySource = $allocations->groupBy('dtr_record_id');
        $conversionMap = collect();
        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            $conversionIds = $allocations->pluck('leave_conversion_id')->filter()->unique()->values()->all();
            if ($conversionIds !== []) {
                $conversionMap = DB::table('dtr_leave_credit_conversions')
                    ->whereIn('id', $conversionIds)
                    ->get(['id', 'leave_units'])
                    ->keyBy('id');
            }
        }

        $rows = $sources->map(function (array $source) use ($bySource, $conversionMap): array {
            $active = $bySource->get((int) $source['dtr_record_id'], collect());
            $leave = (int) $active->where('allocation_mode', 'leave_credit')->sum('allocated_minutes');
            $salary = (int) $active->where('allocation_mode', 'salary')->sum('allocated_minutes');
            $eligible = (int) $source['late_minutes'];
            $remaining = max(0, $eligible - $leave - $salary);

            return [
                'dtr_record_id' => (int) $source['dtr_record_id'],
                'source_date' => (string) $source['source_date'],
                'source_minutes' => $eligible,
                'scheduled_workday_minutes' => (int) $source['scheduled_workday_minutes'],
                'leave_allocated_minutes' => $leave,
                'salary_allocated_minutes' => $salary,
                'remaining_unallocated_minutes' => $remaining,
                'is_rest_day' => (bool) ($source['is_rest_day'] ?? false),
                'leave_allocation_breakdown' => $active
                    ->where('allocation_mode', 'leave_credit')
                    ->map(function ($allocation) use ($conversionMap): array {
                        $conversion = $conversionMap->get((int) $allocation->leave_conversion_id);

                        return [
                            'allocation_id' => (int) $allocation->id,
                            'batch_fingerprint' => (string) $allocation->batch_fingerprint,
                            'bucket' => (string) ($allocation->bucket ?? ''),
                            'allocated_minutes' => (int) $allocation->allocated_minutes,
                            'leave_units' => $conversion === null ? 0.0 : (float) $conversion->leave_units,
                            'status' => (string) $allocation->status,
                        ];
                    })->values()->all(),
                'salary_allocation_breakdown' => $active
                    ->where('allocation_mode', 'salary')
                    ->map(fn ($allocation): array => [
                        'allocation_id' => (int) $allocation->id,
                        'batch_fingerprint' => (string) $allocation->batch_fingerprint,
                        'allocated_minutes' => (int) $allocation->allocated_minutes,
                        'status' => (string) $allocation->status,
                    ])->values()->all(),
            ];
        });

        // Pre-allocation history predating this ledger remains protected. It
        // is conservatively projected onto the same chronological source set
        // so a new aggregate post cannot charge those minutes twice.
        $legacyLeaveByDate = [];
        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            $legacyLeaveByDate = DB::table('dtr_leave_credit_conversions')
                ->where('employee_dtr_id', (string) $employee->dtrid)
                ->where('status', 'active')
                ->whereBetween('source_date', [$from, $to])
                ->whereNotIn('id', $allocations->pluck('leave_conversion_id')->filter()->all())
                ->selectRaw('source_date, SUM(late_minutes) AS minutes')
                ->groupBy('source_date')
                ->pluck('minutes', 'source_date')
                ->map(fn ($minutes): int => max(0, (int) $minutes))
                ->all();
        }

        $legacySalaryMinutes = 0;
        if (Schema::hasTable('laterecordpost')) {
            $legacySalaryQuery = DB::table('laterecordpost')
                ->where('emid', (string) $employee->dtrid)
                ->where('crtype', 1)
                ->whereDate('basedatefr', $from)
                ->whereDate('basedateto', $to);
            $allocatedSalaryPostIds = $allocations->pluck('salary_post_id')->filter()->all();
            if ($allocatedSalaryPostIds !== []) {
                $legacySalaryQuery->whereNotIn('id', $allocatedSalaryPostIds);
            }
            if ($ignoreSalaryPostId !== null) {
                $legacySalaryQuery->where('id', '!=', $ignoreSalaryPostId);
            }
            $legacySalaryMinutes = (int) $legacySalaryQuery->sum('nolate');
        }

        $rows = $rows->map(function (array $row) use (&$legacyLeaveByDate, &$legacySalaryMinutes): array {
            $legacyLeave = (int) ($legacyLeaveByDate[$row['source_date']] ?? 0);
            $row['leave_allocated_minutes'] += $legacyLeave;
            $remaining = max(0, $row['source_minutes'] - $row['leave_allocated_minutes'] - $row['salary_allocated_minutes']);
            if ($legacySalaryMinutes > 0 && $remaining > 0) {
                $legacySalary = min($remaining, $legacySalaryMinutes);
                $row['salary_allocated_minutes'] += $legacySalary;
                $legacySalaryMinutes -= $legacySalary;
            }
            $row['remaining_unallocated_minutes'] = max(0, $row['source_minutes'] - $row['leave_allocated_minutes'] - $row['salary_allocated_minutes']);
            return $row;
        });

        $leaveAllocatedMinutes = (int) $rows->sum('leave_allocated_minutes');
        $salaryAllocatedMinutes = (int) $rows->sum('salary_allocated_minutes');
        $remainingUnallocatedMinutes = (int) $rows->sum('remaining_unallocated_minutes');
        $postedAllocatedMinutes = $leaveAllocatedMinutes + $salaryAllocatedMinutes;
        $allocationStatus = $postedAllocatedMinutes <= 0
            ? 'unposted'
            : ($remainingUnallocatedMinutes > 0 ? 'partially_posted' : 'fully_allocated');

        return [
            'base_from' => $from,
            'base_to' => $to,
            'sources' => $rows->all(),
            'source_count' => $rows->count(),
            'total_eligible_minutes' => (int) $rows->sum('source_minutes'),
            'leave_allocated_minutes' => $leaveAllocatedMinutes,
            'salary_allocated_minutes' => $salaryAllocatedMinutes,
            'posted_allocated_minutes' => $postedAllocatedMinutes,
            'remaining_unallocated_minutes' => $remainingUnallocatedMinutes,
            'allocation_status' => $allocationStatus,
        ];
    }

    /**
     * Build canonical frame state for the employee rows shown by either DTR
     * screen. The controllers use this instead of inferring posted state from
     * legacy laterecordpost rows, which can represent one aggregate operation
     * as several source rows and can have a different posting cutoff.
     *
     * @param iterable<EmployeeModel> $employees
     * @return array<string, array<string, mixed>> keyed by employee DTR id
     */
    public function framesForEmployees(iterable $employees, string $from, string $to): array
    {
        $frames = [];
        foreach ($employees as $employee) {
            $dtrId = (string) ($employee->dtrid ?? '');
            if ($dtrId === '') {
                continue;
            }

            $frames[$dtrId] = $this->frame($employee, $from, $to);
        }

        return $frames;
    }

    /**
     * Build the compact allocation totals used by DTR list screens in bulk.
     * The full frame() method resolves schedules and evaluations one source at
     * a time, which is needed for posting operations but unnecessary for list
     * rows. This method keeps the same totals and legacy-post projection while
     * limiting list loading to a small number of queries.
     *
     * @param iterable<EmployeeModel> $employees
     * @return array<string, array<string, mixed>> keyed by employee DTR id
     */
    public function summariesForEmployees(iterable $employees, string $from, string $to): array
    {
        $dtrIds = [];
        foreach ($employees as $employee) {
            $dtrId = trim((string) ($employee->dtrid ?? ''));
            if ($dtrId !== '') {
                $dtrIds[] = $dtrId;
            }
        }
        $dtrIds = array_values(array_unique($dtrIds));

        $frames = [];
        foreach ($dtrIds as $dtrId) {
            $frames[$dtrId] = $this->emptySummaryFrame($from, $to);
        }

        if ($dtrIds === [] || ! $this->isAvailable() || ! Schema::hasTable('dtrrec') || ! Schema::hasTable('evaltime')) {
            return $frames;
        }

        $latestEvaluations = DB::table('evaltime as evaluated')
            ->selectRaw(
                'evaluated.emdtrid, evaluated.ddate, '
                . '(COALESCE(evaluated.nlateam, 0) + COALESCE(evaluated.nlateoutam, 0) '
                . '+ COALESCE(evaluated.nlatepm, 0) + COALESCE(evaluated.nlateoutpm, 0)) AS late_minutes'
            )
            ->whereBetween('evaluated.ddate', [$from, $to])
            ->whereExists(function ($finalDtr): void {
                $finalDtr->selectRaw('1')
                    ->from('dtrrec as final_dtr')
                    ->whereColumn('final_dtr.emid', 'evaluated.emdtrid')
                    ->whereColumn('final_dtr.dtrdate', 'evaluated.ddate');
            })
            ->whereNotExists(function ($newer): void {
                $newer->selectRaw('1')
                    ->from('evaltime as newer_eval')
                    ->whereColumn('newer_eval.emdtrid', 'evaluated.emdtrid')
                    ->whereColumn('newer_eval.ddate', 'evaluated.ddate')
                    ->whereColumn('newer_eval.id', '>', 'evaluated.id')
                    ->whereExists(function ($newerFinalDtr): void {
                        $newerFinalDtr->selectRaw('1')
                            ->from('dtrrec as newer_dtr')
                            ->whereColumn('newer_dtr.emid', 'newer_eval.emdtrid')
                            ->whereColumn('newer_dtr.dtrdate', 'newer_eval.ddate');
                    });
            });

        $sources = DB::table('dtrrec as source_dtr')
            ->leftJoinSub($latestEvaluations, 'latest_eval', function ($join): void {
                $join->on('latest_eval.emdtrid', '=', 'source_dtr.emid')
                    ->on('latest_eval.ddate', '=', 'source_dtr.dtrdate');
            })
            ->whereIn('source_dtr.emid', $dtrIds)
            ->whereBetween('source_dtr.dtrdate', [$from, $to])
            ->whereRaw('COALESCE(latest_eval.late_minutes, 0) > 0')
            ->orderBy('source_dtr.emid')
            ->orderBy('source_dtr.dtrdate')
            ->orderBy('source_dtr.id')
            ->get([
                'source_dtr.id as dtr_record_id',
                'source_dtr.emid as employee_dtr_id',
                'source_dtr.dtrdate as source_date',
                'latest_eval.late_minutes',
            ]);

        if ($sources->isEmpty()) {
            return $frames;
        }

        $sourceIds = $sources->pluck('dtr_record_id')->map(fn ($id): int => (int) $id)->all();
        $allocations = DtrMinuteAllocation::query()
            ->whereIn('employee_dtr_id', $dtrIds)
            ->whereIn('dtr_record_id', $sourceIds)
            ->where('status', 'active')
            ->get([
                'dtr_record_id',
                'allocation_mode',
                'allocated_minutes',
                'leave_conversion_id',
                'salary_post_id',
            ]);

        $allocationsBySource = [];
        $allocatedConversionIds = [];
        $allocatedSalaryPostIds = [];
        foreach ($allocations as $allocation) {
            $sourceId = (int) $allocation->dtr_record_id;
            $mode = (string) $allocation->allocation_mode;
            $allocationsBySource[$sourceId][$mode] = ($allocationsBySource[$sourceId][$mode] ?? 0)
                + (int) $allocation->allocated_minutes;
            if ($allocation->leave_conversion_id !== null) {
                $allocatedConversionIds[(int) $allocation->leave_conversion_id] = true;
            }
            if ($allocation->salary_post_id !== null) {
                $allocatedSalaryPostIds[(int) $allocation->salary_post_id] = true;
            }
        }

        $legacyLeaveByEmployeeDate = [];
        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            $legacyLeaveRows = DB::table('dtr_leave_credit_conversions')
                ->whereIn('employee_dtr_id', $dtrIds)
                ->where('status', 'active')
                ->whereBetween('source_date', [$from, $to])
                ->get(['id', 'employee_dtr_id', 'source_date', 'late_minutes']);

            foreach ($legacyLeaveRows as $row) {
                if (isset($allocatedConversionIds[(int) $row->id])) {
                    continue;
                }
                $dtrId = (string) $row->employee_dtr_id;
                $sourceDate = (string) $row->source_date;
                $legacyLeaveByEmployeeDate[$dtrId][$sourceDate] = ($legacyLeaveByEmployeeDate[$dtrId][$sourceDate] ?? 0)
                    + max(0, (int) $row->late_minutes);
            }
        }

        $legacySalaryByEmployee = [];
        if (Schema::hasTable('laterecordpost')) {
            $legacySalaryRows = DB::table('laterecordpost')
                ->whereIn('emid', $dtrIds)
                ->where('crtype', 1)
                ->whereDate('basedatefr', $from)
                ->whereDate('basedateto', $to)
                ->get(['id', 'emid', 'nolate']);

            foreach ($legacySalaryRows as $row) {
                if (isset($allocatedSalaryPostIds[(int) $row->id])) {
                    continue;
                }
                $dtrId = (string) $row->emid;
                $legacySalaryByEmployee[$dtrId] = ($legacySalaryByEmployee[$dtrId] ?? 0)
                    + max(0, (int) $row->nolate);
            }
        }

        foreach ($sources as $source) {
            $dtrId = (string) $source->employee_dtr_id;
            $sourceDate = $source->source_date instanceof \DateTimeInterface
                ? $source->source_date->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $source->source_date));
            $sourceId = (int) $source->dtr_record_id;
            $sourceMinutes = max(0, (int) $source->late_minutes);
            $active = $allocationsBySource[$sourceId] ?? [];
            $leaveMinutes = (int) ($active['leave_credit'] ?? 0)
                + (int) ($legacyLeaveByEmployeeDate[$dtrId][$sourceDate] ?? 0);
            $salaryMinutes = (int) ($active['salary'] ?? 0);
            $remaining = max(0, $sourceMinutes - $leaveMinutes - $salaryMinutes);
            $legacySalary = (int) ($legacySalaryByEmployee[$dtrId] ?? 0);
            if ($legacySalary > 0 && $remaining > 0) {
                $projectedSalary = min($remaining, $legacySalary);
                $salaryMinutes += $projectedSalary;
                $legacySalaryByEmployee[$dtrId] -= $projectedSalary;
                $remaining -= $projectedSalary;
            }

            $frame = &$frames[$dtrId];
            $frame['source_count']++;
            $frame['total_eligible_minutes'] += $sourceMinutes;
            $frame['leave_allocated_minutes'] += $leaveMinutes;
            $frame['salary_allocated_minutes'] += $salaryMinutes;
            $frame['remaining_unallocated_minutes'] += $remaining;
            if ($leaveMinutes + $salaryMinutes > 0) {
                $frame['posted_source_count']++;
            }
            unset($frame);
        }

        foreach ($frames as &$frame) {
            $frame['posted_allocated_minutes'] = $frame['leave_allocated_minutes'] + $frame['salary_allocated_minutes'];
            $frame['allocation_status'] = $frame['posted_allocated_minutes'] <= 0
                ? 'unposted'
                : ($frame['remaining_unallocated_minutes'] > 0 ? 'partially_posted' : 'fully_allocated');
        }
        unset($frame);

        return $frames;
    }

    private function emptySummaryFrame(string $from, string $to): array
    {
        return [
            'base_from' => $from,
            'base_to' => $to,
            'source_count' => 0,
            'total_eligible_minutes' => 0,
            'leave_allocated_minutes' => 0,
            'salary_allocated_minutes' => 0,
            'posted_allocated_minutes' => 0,
            'remaining_unallocated_minutes' => 0,
            'posted_source_count' => 0,
            'allocation_status' => 'unposted',
        ];
    }

    /**
     * Return the user-level allocation batches for posted-history displays.
     * Per-source rows remain available as a drill-down, but one batch
     * fingerprint is one user posting operation.
     *
     * @return list<array<string, mixed>>
     */
    public function allocationHistory(
        EmployeeModel $employee,
        ?string $from = null,
        ?string $to = null,
        ?int $year = null,
        ?int $month = null,
        ?string $cutoff = null,
    ): array {
        if (! $this->isAvailable()) {
            return [];
        }

        $query = DtrMinuteAllocation::query()
            ->where('employee_dtr_id', (string) $employee->dtrid)
            ->whereIn('status', ['active', 'voided'])
            ->orderBy('created_at')
            ->orderBy('id');

        if ($from !== null && $to !== null) {
            $query->whereDate('base_date_from', $from)->whereDate('base_date_to', $to);
        }
        if ($year !== null) {
            $query->where('credit_year', $year);
        }
        if ($month !== null) {
            $query->where('credit_month', $month);
        }
        if ($cutoff !== null) {
            $query->where('credit_cutoff', $cutoff);
        }

        $allocations = $query->get();
        if ($allocations->isEmpty()) {
            return [];
        }

        $conversionIds = $allocations->pluck('leave_conversion_id')->filter()->unique()->values()->all();
        $conversions = $conversionIds === []
            ? collect()
            : DB::table('dtr_leave_credit_conversions')
                ->whereIn('id', $conversionIds)
                ->get(['id', 'source_record_id', 'leave_units', 'status']);
        $conversionMap = $conversions->keyBy('id');

        return $allocations
            ->groupBy('batch_fingerprint')
            ->map(function ($rows, string $batchFingerprint) use ($conversionMap): array {
                $activeCount = $rows->where('status', 'active')->count();
                $first = $rows->sortBy(fn ($row) => sprintf('%s-%010d', (string) $row->created_at, (int) $row->id))->first();
                $conversionRows = $rows
                    ->pluck('leave_conversion_id')
                    ->filter()
                    ->unique()
                    ->map(fn ($id) => $conversionMap->get((int) $id))
                    ->filter();
                $modeValues = $rows->pluck('allocation_mode')->unique()->values();
                $allocationMode = $modeValues->count() === 1 ? (string) $modeValues->first() : 'mixed';
                $bucketValues = $rows->pluck('bucket')->filter()->unique()->values();
                $bucket = $allocationMode === 'salary'
                    ? null
                    : ($bucketValues->count() === 1 ? (string) $bucketValues->first() : 'mixed');
                $sourcePostIds = $conversionRows->pluck('source_record_id')
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->all();
                $sourcePostIds = array_values(array_unique(array_merge(
                    $sourcePostIds,
                    $rows->pluck('salary_post_id')->filter()->map(fn ($id): int => (int) $id)->all(),
                )));

                return [
                    // Legacy delete/history endpoints use the source post id;
                    // allocation ids remain exposed separately for drill-down.
                    'id' => $sourcePostIds[0] ?? (int) $rows->min('id'),
                    'history_type' => 'allocation',
                    'batch_fingerprint' => $batchFingerprint,
                    'allocation_mode' => $allocationMode,
                    'bucket' => $bucket,
                    'allocated_minutes' => (int) $rows->sum('allocated_minutes'),
                    'leave_units' => $allocationMode === 'salary'
                        ? 0.0
                        : (float) $conversionRows->sum(fn ($row): float => (float) $row->leave_units),
                    'credit_year' => $first?->credit_year,
                    'credit_month' => $first?->credit_month,
                    'credit_cutoff' => $first?->credit_cutoff,
                    'base_from' => (string) ($first?->base_date_from ?? ''),
                    'base_to' => (string) ($first?->base_date_to ?? ''),
                    'first_source_date' => (string) $rows->min('source_date'),
                    'last_source_date' => (string) $rows->max('source_date'),
                    'created_at' => $first?->created_at,
                    'actor_id' => $first?->actor_id,
                    'status' => $activeCount > 0 ? 'active' : 'voided',
                    'allocation_ids' => $rows->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                    'conversion_ids' => $rows->pluck('leave_conversion_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all(),
                    'source_post_ids' => $sourcePostIds,
                    'source_breakdown' => $rows->map(function ($row) use ($conversionMap): array {
                        $conversion = $conversionMap->get((int) $row->leave_conversion_id);

                        return [
                            'allocation_id' => (int) $row->id,
                            'dtr_record_id' => (int) $row->dtr_record_id,
                            'source_date' => (string) $row->source_date,
                            'source_minutes' => (int) $row->source_minutes,
                            'allocated_minutes' => (int) $row->allocated_minutes,
                            'bucket' => $row->bucket,
                            'leave_conversion_id' => $row->leave_conversion_id === null ? null : (int) $row->leave_conversion_id,
                            'leave_units' => $conversion === null ? 0.0 : (float) $conversion->leave_units,
                            'status' => (string) $row->status,
                        ];
                    })->values()->all(),
                ];
            })
            ->sortBy('created_at')
            ->values()
            ->all();
    }

    /**
     * Resolve the legacy source-post ids represented by one allocation batch.
     * The caller may request row locks before voiding the linked history.
     *
     * @return list<int>
     */
    public function allocationBatchSourcePostIds(EmployeeModel $employee, string $batchFingerprint, bool $lock = false): array
    {
        if (! $this->isAvailable() || trim($batchFingerprint) === '') {
            return [];
        }

        $query = DtrMinuteAllocation::query()
            ->where('employee_dtr_id', (string) $employee->dtrid)
            ->where('batch_fingerprint', $batchFingerprint)
            ->whereIn('status', ['active', 'voided']);
        if ($lock) {
            $query->lockForUpdate();
        }

        $rows = $query->get(['leave_conversion_id', 'salary_post_id']);
        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('salary_post_id')->filter()->map(fn ($id): int => (int) $id)->all();
        $conversionIds = $rows->pluck('leave_conversion_id')->filter()->map(fn ($id): int => (int) $id)->unique()->all();
        if ($conversionIds !== [] && Schema::hasTable('dtr_leave_credit_conversions')) {
            $ids = array_merge($ids, DB::table('dtr_leave_credit_conversions')
                ->whereIn('id', $conversionIds)
                ->pluck('source_record_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->all());
        }

        return array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
    }

    /**
     * Source post ids represented by allocation-backed history. They must be
     * excluded from the legacy history query so the same operation is not
     * shown once per legacy source row and again as a grouped allocation.
     *
     * @return list<int>
     */
    public function allocationSourcePostIds(
        EmployeeModel $employee,
        ?string $from = null,
        ?string $to = null,
        ?int $year = null,
        ?int $month = null,
        ?string $cutoff = null,
    ): array {
        return collect($this->allocationHistory($employee, $from, $to, $year, $month, $cutoff))
            ->pluck('source_post_ids')
            ->flatten()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Allocate an aggregate Leave Credit request oldest-source-first.
     *
     * @return array<string, mixed>
     */
    public function allocateLeave(
        EmployeeModel $employee,
        string $from,
        string $to,
        int $minutes,
        ?string $bucket,
        int $creditYear,
        int $creditMonth,
        string $creditCutoff,
        ?int $actorId = null,
        ?string $postingToken = null,
    ): array {
        $this->assertPositiveMinutes($minutes);
        if ($bucket !== null) {
            $this->assertBucket($bucket);
        }
        $this->assertPostingPeriod($creditYear, $creditMonth, $creditCutoff);

        return DB::transaction(function () use (
            $employee,
            $from,
            $to,
            $minutes,
            $bucket,
            $creditYear,
            $creditMonth,
            $creditCutoff,
            $actorId,
            $postingToken,
        ): array {
            $this->lockEmployee($employee);
            $frame = $this->frame($employee, $from, $to, true);
            $batch = $this->batchFingerprint('leave_credit', $employee, $from, $to, $minutes, $bucket ?? 'pooled', $creditYear, $creditMonth, $creditCutoff, $postingToken);
            $existing = DtrMinuteAllocation::query()
                ->where('employee_dtr_id', (string) $employee->dtrid)
                ->where('batch_fingerprint', $batch)
                ->where('status', 'active')
                ->get();
            if ($existing->isNotEmpty()) {
                return $this->allocationResult($frame, $existing);
            }

            $plan = $this->planLeave(
                employee: $employee,
                from: $from,
                to: $to,
                minutes: $minutes,
                bucket: $bucket,
                creditYear: $creditYear,
                lock: true,
            );
            $planned = $plan['planned'];

            $created = collect();
            foreach ($planned as [$source, $portion, $units, $plannedBucket]) {
                $latePost = $this->createSourcePost(
                    $employee,
                    $source,
                    $portion,
                    $from,
                    $to,
                    $creditYear,
                    $creditMonth,
                    $creditCutoff,
                    2,
                );
                $result = $this->conversions->post(
                    employee: $employee,
                    source: $latePost,
                    sourceDate: (string) $source['source_date'],
                    creditYear: $creditYear,
                    creditMonth: $creditMonth,
                    creditCutoff: $creditCutoff,
                    bucket: $plannedBucket,
                    lateMinutes: $portion,
                    actorId: $actorId,
                );
                $fingerprint = hash('sha256', implode('|', [
                    $batch,
                    (string) $source['dtr_record_id'],
                    (string) $portion,
                    (string) $result['conversion']->id,
                ]));
                $created->push(DtrMinuteAllocation::query()->create([
                    'employee_id' => $employee->getKey(),
                    'employee_dtr_id' => (string) $employee->dtrid,
                    'dtr_record_id' => (int) $source['dtr_record_id'],
                    'source_date' => (string) $source['source_date'],
                    'base_date_from' => $from,
                    'base_date_to' => $to,
                    'source_minutes' => (int) $source['source_minutes'],
                    'allocated_minutes' => $portion,
                    'allocation_mode' => 'leave_credit',
                    'bucket' => $plannedBucket,
                    'leave_conversion_id' => $result['conversion']->id,
                    'credit_year' => $creditYear,
                    'credit_month' => $creditMonth,
                    'credit_cutoff' => $creditCutoff,
                    'batch_fingerprint' => $batch,
                    'posting_fingerprint' => $fingerprint,
                    'actor_id' => $actorId,
                    'status' => 'active',
                ]));
            }

            return $this->allocationResult($frame, $created);
        });
    }

    /**
     * Return the read-only, server-authoritative Leave Credit conversion
     * preview used by the Post Form. This deliberately shares the exact
     * planning algorithm used by allocateLeave(), but performs no writes.
     *
     * @return array<string, mixed>
     */
    public function previewLeave(
        EmployeeModel $employee,
        string $from,
        string $to,
        int $minutes,
        ?string $bucket,
        int $creditYear,
    ): array {
        $minutes = max(0, $minutes);
        $balance = $this->balances->calculate($employee, $creditYear, CarbonImmutable::parse($to), null, true, true);
        $availableUnits = $this->conversions->eligibleAvailableUnits($balance);

        try {
            $plan = $this->planLeave(
                employee: $employee,
                from: $from,
                to: $to,
                minutes: $minutes,
                bucket: $bucket,
                creditYear: $creditYear,
                lock: false,
                allowPartial: true,
            );
            $allocatedMinutes = (int) $plan['allocated_minutes'];
            $allocatedUnits = (int) $plan['allocated_units'];
            $message = $plan['remaining_minutes'] > 0
                ? ($plan['remaining_source_minutes'] > 0
                    ? 'Available Leave Credit is insufficient for the requested conversion.'
                    : 'The requested conversion exceeds the currently unallocated eligible DTR minutes.')
                : null;
        } catch (RuntimeException $exception) {
            $allocatedMinutes = 0;
            $allocatedUnits = 0;
            $message = $exception->getMessage();
        }

        $available = $this->fromUnits($availableUnits);
        $toUse = $this->fromUnits($allocatedUnits);
        $after = $this->fromUnits(max(0, $availableUnits - $allocatedUnits));

        return [
            'requested_minutes' => $minutes,
            'coverable_minutes' => $allocatedMinutes,
            'uncovered_minutes' => max(0, $minutes - $allocatedMinutes),
            'available_units' => $available,
            'credit_units_to_use' => $toUse,
            'remaining_units_after_posting' => $after,
            'total_available_leave_credit' => $available,
            'leave_credit_to_use' => $toUse,
            'remaining_after_posting' => $after,
            'can_post' => $minutes > 0 && $message === null && $allocatedMinutes === $minutes && $allocatedUnits > 0,
            'message' => $message,
        ];
    }

    /**
     * Allocate Salary against only the remaining source minutes. The caller
     * creates the legacy aggregate salary row and supplies its id.
     *
     * @return array<string, mixed>
     */
    public function allocateSalary(
        EmployeeModel $employee,
        string $from,
        string $to,
        int $minutes,
        int $salaryPostId,
        int $creditYear,
        int $creditMonth,
        string $creditCutoff,
        ?int $actorId = null,
        ?string $postingToken = null,
    ): array {
        $this->assertPositiveMinutes($minutes);
        $this->assertPostingPeriod($creditYear, $creditMonth, $creditCutoff);

        return DB::transaction(function () use (
            $employee,
            $from,
            $to,
            $minutes,
            $salaryPostId,
            $creditYear,
            $creditMonth,
            $creditCutoff,
            $actorId,
            $postingToken,
        ): array {
            $this->lockEmployee($employee);
            $salaryPost = LateRecordPost::query()
                ->whereKey($salaryPostId)
                ->lockForUpdate()
                ->first();
            $salaryBaseFrom = $salaryPost?->getRawOriginal('basedatefr');
            $salaryBaseTo = $salaryPost?->getRawOriginal('basedateto');
            if ($salaryPost === null
                || (string) $salaryPost->emid !== (string) $employee->dtrid
                || ($salaryBaseFrom !== null && (string) $salaryBaseFrom !== $from)
                || ($salaryBaseTo !== null && (string) $salaryBaseTo !== $to)) {
                throw new RuntimeException('Salary allocation source does not belong to the selected employee and base-date frame.');
            }
            $frame = $this->frame($employee, $from, $to, true, $salaryPostId);
            $batch = $this->batchFingerprint('salary', $employee, $from, $to, $minutes, '', $creditYear, $creditMonth, $creditCutoff, $postingToken);
            $existing = DtrMinuteAllocation::query()
                ->where('employee_dtr_id', (string) $employee->dtrid)
                ->where('batch_fingerprint', $batch)
                ->where('status', 'active')
                ->get();
            if ($existing->isNotEmpty()) {
                return $this->allocationResult($frame, $existing);
            }

            $remaining = (int) $frame['remaining_unallocated_minutes'];
            if ($minutes > $remaining) {
                throw new RuntimeException(sprintf(
                    'Requested Salary allocation of %d minutes exceeds the remaining unallocated eligible minutes of %d.',
                    $minutes,
                    $remaining,
                ));
            }

            $created = collect();
            $remainingMinutes = $minutes;
            foreach ($frame['sources'] as $source) {
                if ($remainingMinutes <= 0) {
                    break;
                }
                $portion = min($remainingMinutes, (int) $source['remaining_unallocated_minutes']);
                if ($portion <= 0) {
                    continue;
                }
                $fingerprint = hash('sha256', implode('|', [
                    $batch,
                    (string) $source['dtr_record_id'],
                    (string) $portion,
                    (string) $salaryPostId,
                ]));
                $created->push(DtrMinuteAllocation::query()->create([
                    'employee_id' => $employee->getKey(),
                    'employee_dtr_id' => (string) $employee->dtrid,
                    'dtr_record_id' => (int) $source['dtr_record_id'],
                    'source_date' => (string) $source['source_date'],
                    'base_date_from' => $from,
                    'base_date_to' => $to,
                    'source_minutes' => (int) $source['source_minutes'],
                    'allocated_minutes' => $portion,
                    'allocation_mode' => 'salary',
                    'salary_post_id' => $salaryPostId,
                    'credit_year' => $creditYear,
                    'credit_month' => $creditMonth,
                    'credit_cutoff' => $creditCutoff,
                    'batch_fingerprint' => $batch,
                    'posting_fingerprint' => $fingerprint,
                    'actor_id' => $actorId,
                    'status' => 'active',
                ]));
                $remainingMinutes -= $portion;
            }

            if ($remainingMinutes > 0) {
                throw new RuntimeException('Salary allocation could not be fully matched to unallocated source minutes.');
            }

            return $this->allocationResult($frame, $created);
        });
    }

    public function voidForSalaryPost(int $salaryPostId): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        DtrMinuteAllocation::query()
            ->where('salary_post_id', $salaryPostId)
            ->where('allocation_mode', 'salary')
            ->where('status', 'active')
            ->update(['status' => 'voided', 'voided_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Permanently remove the active Salary allocation for a deleted post.
     * Unlike a mode transition, deleting posted history must not leave a
     * visible voided allocation behind.
     */
    public function deleteForSalaryPost(int $salaryPostId): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        DtrMinuteAllocation::query()
            ->where('salary_post_id', $salaryPostId)
            ->where('allocation_mode', 'salary')
            ->where('status', 'active')
            ->delete();
    }

    /**
     * Void the normalized Leave Credit allocations for the supplied source
     * posting rows. The conversion ledger remains immutable history; balance
     * calculation sees the units restored because the conversion is no longer
     * active.
     *
     * @param array<int, int> $sourcePostIds
     */
    public function voidForLeaveSourcePosts(array $sourcePostIds): void
    {
        if (! $this->isAvailable() || $sourcePostIds === []) {
            return;
        }

        $allocations = DtrMinuteAllocation::query()
            ->where('allocation_mode', 'leave_credit')
            ->where('status', 'active')
            ->whereIn('leave_conversion_id', function ($query) use ($sourcePostIds): void {
                $query->select('id')
                    ->from('dtr_leave_credit_conversions')
                    ->whereIn('source_record_id', $sourcePostIds)
                    ->where('status', 'active');
            })
            ->lockForUpdate()
            ->get(['id', 'leave_conversion_id']);

        if ($allocations->isEmpty()) {
            return;
        }

        $conversionIds = $allocations->pluck('leave_conversion_id')->filter()->all();
        DB::table('dtr_leave_credit_conversions')
            ->whereIn('id', $conversionIds)
            ->where('status', 'active')
            ->update(['status' => 'voided', 'voided_at' => now(), 'updated_at' => now()]);

        DtrMinuteAllocation::query()
            ->whereIn('id', $allocations->pluck('id')->all())
            ->update(['status' => 'voided', 'voided_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Permanently remove active Leave Credit allocations and their active
     * conversion rows for deleted posted history. The balance service then
     * recalculates the used units and the source frame exposes the minutes
     * as unallocated again.
     *
     * @param array<int, int> $sourcePostIds
     */
    public function deleteForLeaveSourcePosts(array $sourcePostIds): void
    {
        if ($sourcePostIds === [] || ! Schema::hasTable('dtr_leave_credit_conversions')) {
            return;
        }

        $sourcePostIds = array_values(array_unique(array_filter(
            array_map('intval', $sourcePostIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($sourcePostIds === []) {
            return;
        }

        $conversionIds = DB::table('dtr_leave_credit_conversions')
            ->whereIn('source_record_id', $sourcePostIds)
            ->where('status', 'active')
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($conversionIds === []) {
            return;
        }

        if ($this->isAvailable()) {
            DtrMinuteAllocation::query()
                ->where('allocation_mode', 'leave_credit')
                ->whereIn('leave_conversion_id', $conversionIds)
                ->where('status', 'active')
                ->delete();
        }

        DB::table('dtr_leave_credit_conversions')
            ->whereIn('id', $conversionIds)
            ->where('status', 'active')
            ->delete();
    }

    /** @return array<string, mixed> */
    private function allocationResult(array $frame, $allocations): array
    {
        $conversionIds = $allocations->pluck('leave_conversion_id')->filter()->all();
        $units = $conversionIds === [] || ! Schema::hasTable('dtr_leave_credit_conversions')
            ? 0
            : (int) round(((float) DB::table('dtr_leave_credit_conversions')
                ->whereIn('id', $conversionIds)
                ->where('status', 'active')
                ->sum('leave_units')) * 1000, 0, PHP_ROUND_HALF_UP);

        return [
            'frame' => $frame,
            'allocations' => $allocations->values()->all(),
            'allocated_minutes' => (int) $allocations->sum('allocated_minutes'),
            'allocated_units' => $units,
        ];
    }

    private function createSourcePost(
        EmployeeModel $employee,
        array $source,
        int $minutes,
        string $baseFrom,
        string $baseTo,
        int $year,
        int $month,
        string $cutoff,
        int $crtype,
    ): LateRecordPost {
        return LateRecordPost::query()->create([
            'emid' => (string) $employee->dtrid,
            'nolate' => $minutes,
            'nod' => 0,
            'nohr' => 0,
            'nomin' => $minutes,
            'recmon' => str_pad((string) $month, 2, '0', STR_PAD_LEFT),
            'recyr' => (string) $year,
            'rtype' => $cutoff,
            'crtype' => $crtype,
            'postdate' => (string) $source['source_date'],
            'postad' => 0,
            'postype' => $crtype,
            'basedatefr' => $baseFrom,
            'basedateto' => $baseTo,
        ]);
    }

    /**
     * Resolve the frozen eligible source order without exposing it as a
     * browser-selectable allocation. A configured preferred bucket remains
     * first; the remaining frozen buckets are deterministic fallbacks.
     *
     * @param array<string, mixed> $balance
     * @param list<string> $eligibleBuckets
     * @return list<string>
     */
    private function pooledBucketOrder(array $balance, array $eligibleBuckets): array
    {
        $preferred = strtolower(trim((string) ($balance['dtr_leave_credit_conversion_bucket'] ?? '')));
        $order = [];
        if ($preferred !== '' && in_array($preferred, $eligibleBuckets, true)) {
            $order[] = $preferred;
        }

        foreach (LeaveCreditBucket::all() as $bucket) {
            if (in_array($bucket, $eligibleBuckets, true) && ! in_array($bucket, $order, true)) {
                $order[] = $bucket;
            }
        }

        return $order;
    }

    /**
     * Plan a Leave Credit allocation without writing anything. The strict
     * path is used by allocateLeave(); the preview path keeps the coverable
     * portion so the UI can explain a whole-conversion rejection.
     *
     * @return array<string, mixed>
     */
    private function planLeave(
        EmployeeModel $employee,
        string $from,
        string $to,
        int $minutes,
        ?string $bucket,
        int $creditYear,
        bool $lock,
        bool $allowPartial = false,
    ): array {
        $frame = $this->frame($employee, $from, $to, $lock);
        $balance = $this->balances->calculate($employee, $creditYear, CarbonImmutable::parse($to), null, true, true);
        $eligibleBuckets = $this->conversions->eligibleBuckets($balance);
        if ($bucket !== null && ! in_array($bucket, $eligibleBuckets, true)) {
            throw new RuntimeException('Leave Credit allocation is restricted to the frozen eligible bucket set.');
        }

        $bucketOrder = $bucket === null
            ? $this->pooledBucketOrder($balance, $eligibleBuckets)
            : [$bucket];
        if ($bucketOrder === []) {
            throw new RuntimeException('Leave Credit allocation has no eligible pooled source.');
        }

        $availableUnits = array_fill_keys($bucketOrder, 0);
        foreach ($bucketOrder as $eligibleBucket) {
            $availableUnits[$eligibleBucket] = max(0, (int) ($balance['available_' . $eligibleBucket . '_units'] ?? 0));
        }

        $remainingMinutes = max(0, $minutes);
        $planned = [];
        $poolShortfall = false;
        foreach ($frame['sources'] as $source) {
            if ($remainingMinutes <= 0) {
                break;
            }

            $portion = min($remainingMinutes, (int) $source['remaining_unallocated_minutes']);
            $scheduledMinutes = (int) ($source['scheduled_workday_minutes'] ?? 0);
            if ($portion <= 0 || $scheduledMinutes <= 0) {
                continue;
            }

            $remainingSourceMinutes = $portion;
            foreach ($bucketOrder as $eligibleBucket) {
                if ($remainingSourceMinutes <= 0) {
                    break;
                }

                $bucketMinutes = $this->minutesWithinUnits(
                    $remainingSourceMinutes,
                    $scheduledMinutes,
                    $availableUnits[$eligibleBucket],
                );
                if ($bucketMinutes <= 0) {
                    continue;
                }

                $units = $this->conversions->minutesToUnits($bucketMinutes, $scheduledMinutes);
                if ($units <= 0 || $units > $availableUnits[$eligibleBucket]) {
                    continue;
                }

                $planned[] = [$source, $bucketMinutes, $units, $eligibleBucket];
                $availableUnits[$eligibleBucket] -= $units;
                $remainingSourceMinutes -= $bucketMinutes;
            }

            if ($remainingSourceMinutes > 0) {
                $poolShortfall = true;
                if (! $allowPartial) {
                    throw new RuntimeException('Requested Leave Credit minutes exceed the available pooled leave-credit balance.');
                }
            }

            $remainingMinutes -= ($portion - $remainingSourceMinutes);
        }

        if ($remainingMinutes > 0 && ! $allowPartial) {
            throw new RuntimeException('Requested Leave Credit minutes exceed the currently unallocated eligible minutes.');
        }

        $allocatedMinutes = (int) collect($planned)->sum(fn (array $item): int => (int) $item[1]);
        $allocatedUnits = (int) collect($planned)->sum(fn (array $item): int => (int) $item[2]);

        return [
            'frame' => $frame,
            'balance' => $balance,
            'eligible_buckets' => $eligibleBuckets,
            'bucket_order' => $bucketOrder,
            'planned' => $planned,
            'allocated_minutes' => $allocatedMinutes,
            'allocated_units' => $allocatedUnits,
            'remaining_minutes' => max(0, $remainingMinutes),
            'remaining_source_minutes' => $poolShortfall ? max(0, $remainingMinutes) : 0,
        ];
    }

    private function minutesWithinUnits(int $minutes, int $scheduledMinutes, int $capacityUnits): int
    {
        if ($minutes <= 0 || $scheduledMinutes <= 0 || $capacityUnits <= 0) {
            return 0;
        }

        $candidate = min($minutes, (int) floor(($capacityUnits * $scheduledMinutes) / 1000));
        while ($candidate > 0
            && $this->conversions->minutesToUnits($candidate, $scheduledMinutes) > $capacityUnits) {
            $candidate--;
        }
        while ($candidate < $minutes
            && $this->conversions->minutesToUnits($candidate + 1, $scheduledMinutes) <= $capacityUnits) {
            $candidate++;
        }

        return $candidate;
    }

    private function fromUnits(int $units): float
    {
        return round($units / 1000, 3);
    }

    private function batchFingerprint(
        string $mode,
        EmployeeModel $employee,
        string $from,
        string $to,
        int $minutes,
        string $bucket,
        int $year,
        int $month,
        string $cutoff,
        ?string $postingToken = null,
    ): string {
        return hash('sha256', implode('|', [
            'dtr-minute-allocation-v1',
            $mode,
            (string) $employee->getKey(),
            (string) $employee->dtrid,
            $from,
            $to,
            (string) $minutes,
            $bucket,
            (string) $year,
            (string) $month,
            $cutoff,
            (string) ($postingToken ?? ''),
        ]));
    }

    private function assertPositiveMinutes(int $minutes): void
    {
        if ($minutes < 1) {
            throw new RuntimeException('Allocation minutes must be at least 1.');
        }
    }

    private function assertBucket(string $bucket): void
    {
        if (! in_array($bucket, LeaveCreditBucket::all(), true)) {
            throw new RuntimeException('Leave Credit allocation requires exactly one canonical bucket.');
        }
    }

    private function assertPostingPeriod(int $year, int $month, string $cutoff): void
    {
        if ($year < 2000 || $year > 2100) {
            throw new RuntimeException('DTR allocation posting year must be between 2000 and 2100.');
        }

        if ($month < 1 || $month > 12) {
            throw new RuntimeException('DTR allocation posting month must be between 1 and 12.');
        }

        if (! in_array($cutoff, ['1', '2', '3', '4', '5', '6', '7', '8'], true)) {
            throw new RuntimeException('DTR allocation posting cutoff must be 1, 2, 3, or a weekly period from 4 to 8.');
        }
    }

    private function lockEmployee(EmployeeModel $employee): void
    {
        EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
    }
}
