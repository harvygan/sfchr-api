<?php

declare(strict_types=1);

namespace App\Services\DTR;

use App\Models\DtrLeaveCreditConversion;
use App\Models\EmployeeModel;
use App\Models\LateRecordPost;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Leave\LeaveCreditReconciliationService;
use App\Support\Leave\LeaveCreditBucket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class DtrLeaveCreditConversionService
{
    public function __construct(
        private readonly LeaveCreditBalanceService $balances,
        private readonly EmployeeScheduleResolver $scheduleResolver,
    ) {
    }

    public function isAvailable(): bool
    {
        return Schema::hasTable('dtr_leave_credit_conversions');
    }

    /**
     * Post one atomic, immutable Leave Credit conversion for a legacy late
     * record. Reposting voids the previous active version while retaining it.
     * The parent late-record row is the serialization point for retries.
     *
     * @return array<string, mixed>
     */
    public function post(
        EmployeeModel $employee,
        LateRecordPost $source,
        string $sourceDate,
        int $creditYear,
        int $creditMonth,
        string $creditCutoff,
        string $bucket,
        int $lateMinutes,
        ?int $actorId = null
    ): array {
        if (! $this->isAvailable()) {
            throw new RuntimeException('DTR Leave Credit conversion is unavailable until its migration is applied.');
        }

        if (! in_array($bucket, LeaveCreditBucket::all(), true)) {
            throw new RuntimeException('DTR Leave Credit conversion requires exactly one canonical bucket.');
        }

        // The persisted source row is authoritative. The request value is
        // retained in the method signature for compatibility with existing
        // callers, but it must never control the conversion amount.
        $lateMinutes = max(0, (int) $source->getAttribute('nolate'));
        if ($lateMinutes <= 0) {
            throw new RuntimeException('DTR Leave Credit conversion requires positive late or undertime minutes.');
        }

        $scheduledMinutes = $this->scheduledWorkdayMinutes($employee, $sourceDate);
        if ($scheduledMinutes === null) {
            throw new RuntimeException('Leave Credit mode is unavailable because the authoritative schedule has no workday minutes.');
        }

        $leaveUnits = $this->minutesToUnits($lateMinutes, $scheduledMinutes);
        if ($leaveUnits <= 0) {
            throw new RuntimeException('The conversion rounds to zero leave-credit units.');
        }

        return DB::transaction(function () use (
            $employee,
            $source,
            $sourceDate,
            $creditYear,
            $creditMonth,
            $creditCutoff,
            $bucket,
            $lateMinutes,
            $scheduledMinutes,
            $leaveUnits,
            $actorId,
        ): array {
            $this->lockEmployee($employee);
            $lockedSource = LateRecordPost::query()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();

            $lateMinutes = max(0, (int) $lockedSource->getAttribute('nolate'));
            if ($lateMinutes <= 0) {
                throw new RuntimeException('DTR Leave Credit conversion requires positive late or undertime minutes.');
            }

            $leaveUnits = $this->minutesToUnits($lateMinutes, $scheduledMinutes);
            if ($leaveUnits <= 0) {
                throw new RuntimeException('The conversion rounds to zero leave-credit units.');
            }

            if ((string) $lockedSource->emid !== (string) $employee->dtrid) {
                throw new RuntimeException('DTR Leave Credit conversion source does not belong to the selected employee.');
            }

            $balance = $this->balances->calculate(
                $employee,
                $creditYear,
                CarbonImmutable::parse($sourceDate),
                null,
                true,
                true
            );

            // Once the policy-driven DTR conversion fields exist, the yearly
            // snapshot is the authority. A client may select exactly one
            // bucket from the frozen eligible set; it may not add another
            // bucket or use current mutable policy values. Older schemas
            // without these fields retain their compatibility behavior.
            $hasSnapshotAuthority = Schema::hasColumn('leave_credit_year_snapshots', 'dtr_leave_credit_conversion_enabled');
            if ($hasSnapshotAuthority) {
                if (($balance['snapshot_id'] ?? null) === null) {
                    throw new RuntimeException('DTR Leave Credit conversion requires an initialized yearly snapshot.');
                }
                if (! ($balance['dtr_leave_credit_conversion_enabled'] ?? false)) {
                    throw new RuntimeException('DTR Leave Credit conversion is disabled for this yearly snapshot.');
                }

                $eligibleBuckets = $this->eligibleBuckets($balance);
                if (! in_array($bucket, $eligibleBuckets, true)) {
                    $restriction = count($eligibleBuckets) === 1
                        ? 'the frozen '.strtoupper($eligibleBuckets[0]).' bucket'
                        : 'the frozen eligible buckets: '.implode(', ', array_map('strtoupper', $eligibleBuckets));
                    throw new RuntimeException(sprintf(
                        'DTR Leave Credit conversion is restricted to %s.',
                        $restriction
                    ));
                }
            }

            if ($bucket === LeaveCreditBucket::SIL
                && (int) ($balance['domain_version'] ?? 1) !== 2) {
                throw new RuntimeException('SIL DTR Leave Credit mode is available only for an initialized SIL-aware year.');
            }

            $active = DtrLeaveCreditConversion::query()
                ->where('source_record_id', $lockedSource->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $fingerprintMaterial = [
                'leave_credit',
                (string) $lockedSource->getKey(),
                (string) $employee->getKey(),
                (string) $creditYear,
                $creditCutoff,
                $bucket,
                (string) $lateMinutes,
                (string) $scheduledMinutes,
                (string) $leaveUnits,
            ];
            $retryFingerprint = hash('sha256', implode('|', [
                ...$fingerprintMaterial,
                (string) ($active?->reversal_of_id ?? 0),
            ]));

            if ($active && hash_equals((string) $active->posting_fingerprint, $retryFingerprint)) {
                return [
                    'conversion' => $active,
                    'balance' => $balance,
                    'scheduled_workday_minutes' => $scheduledMinutes,
                    'leave_units' => $this->fromUnits($this->toUnits($active->leave_units)),
                ];
            }

            $availableUnits = (int) ($balance['available_' . $bucket . '_units'] ?? 0);
            if ($active && $active->bucket === $bucket) {
                $availableUnits += $this->toUnits($active->leave_units);
            }

            if ($leaveUnits > $availableUnits) {
                throw new RuntimeException(sprintf(
                    'Requested %s conversion of %.3f day(s) exceeds the available balance of %.3f day(s).',
                    strtoupper($bucket),
                    $this->fromUnits($leaveUnits),
                    $this->fromUnits(max(0, $availableUnits))
                ));
            }

            if ($active) {
                $active->update([
                    'status' => 'voided',
                    'voided_at' => now(),
                ]);
            }

            $snapshotId = $balance['snapshot_id'] === null ? null : (int) $balance['snapshot_id'];
            $conversion = DtrLeaveCreditConversion::query()->create([
                'source_record_id' => $lockedSource->getKey(),
                'employee_id' => $employee->getKey(),
                'employee_dtr_id' => (string) $employee->dtrid,
                'source_date' => CarbonImmutable::parse($sourceDate)->toDateString(),
                'credit_year' => $creditYear,
                'credit_month' => $creditMonth,
                'credit_cutoff' => $creditCutoff,
                'posting_mode' => 'leave_credit',
                'bucket' => $bucket,
                'late_minutes' => $lateMinutes,
                'scheduled_workday_minutes' => $scheduledMinutes,
                'leave_units' => $this->fromUnits($leaveUnits),
                'domain_version' => $balance['domain_version'] === null ? null : (int) $balance['domain_version'],
                'snapshot_id' => $snapshotId,
                'actor_id' => $actorId,
                'status' => 'active',
                'reversal_of_id' => $active?->getKey(),
                'posting_fingerprint' => hash('sha256', implode('|', [
                    ...$fingerprintMaterial,
                    (string) ($active?->getKey() ?? 0),
                ])),
            ]);

            return [
                'conversion' => $conversion,
                'balance' => $balance,
                'scheduled_workday_minutes' => $scheduledMinutes,
                'leave_units' => $this->fromUnits($leaveUnits),
            ];
        });
    }

    /**
     * Return the frozen DTR bucket authority exposed by the balance result.
     * The legacy single-bucket field remains a compatibility fallback until
     * the multi-bucket snapshot columns are available.
     *
     * @param array<string, mixed> $balance
     * @return array<int, string>
     */
    public function eligibleBuckets(array $balance): array
    {
        if (array_key_exists('dtr_leave_credit_conversion_enabled', $balance)
            && ! (bool) $balance['dtr_leave_credit_conversion_enabled']) {
            return [];
        }

        $flags = [
            'vl' => 'dtr_leave_credit_conversion_eligible_vl',
            'sl' => 'dtr_leave_credit_conversion_eligible_sl',
            'sil' => 'dtr_leave_credit_conversion_eligible_sil',
        ];
        $hasExplicitFlags = false;
        foreach (array_values($flags) as $key) {
            if (array_key_exists($key, $balance)) {
                $hasExplicitFlags = true;
                break;
            }
        }

        if ($hasExplicitFlags) {
            return array_keys(array_filter($flags, fn (string $key): bool => (bool) ($balance[$key] ?? false)));
        }

        $legacyBucket = strtolower(trim((string) ($balance['dtr_leave_credit_conversion_bucket'] ?? '')));

        return ($balance['dtr_leave_credit_conversion_enabled'] ?? false)
            && in_array($legacyBucket, LeaveCreditBucket::all(), true)
            ? [$legacyBucket]
            : [];
    }

    /**
     * Return the current authority's pooled DTR-eligible available credit.
     *
     * This is deliberately kept beside eligibleBuckets() so controllers,
     * previews, and posting all apply the same frozen source set.
     *
     * @param array<string, mixed> $balance
     */
    public function eligibleAvailableUnits(array $balance): int
    {
        $available = 0;
        foreach ($this->eligibleBuckets($balance) as $bucket) {
            $available += max(0, (int) ($balance['available_'.$bucket.'_units'] ?? 0));
        }

        return $available;
    }

    /**
     * @param array<string, mixed> $balance
     */
    public function eligibleAvailableTotal(array $balance): float
    {
        return $this->fromUnits($this->eligibleAvailableUnits($balance));
    }

    /**
     * Remove an unfinalized salary posting before creating a Leave Credit
     * posting for the same DTR source. The caller owns the surrounding
     * transaction; this method only locks and reconciles the source rows.
     */
    public function clearSalaryPostingForLeaveCredit(
        string $dtrid,
        string $month,
        string $year,
        string $type,
        ?string $baseFrom = null,
        ?string $baseTo = null,
    ): void {
        $salaryIds = [];

        if (Schema::hasTable('emlatededuc')) {
            $salaryQuery = DB::table('emlatededuc')
                ->where('emdtrid', $dtrid)
                ->where('paymon', $month)
                ->where('payyr', $year)
                ->where('paytype', $type);
            $this->applyBaseDateScope($salaryQuery, $baseFrom, $baseTo, 'emlatededuc');

            // emlatededuc is a legacy table whose real schema has no id
            // column. The payroll flag is the only value needed to protect
            // finalized salary postings during a mode transition.
            $salaryRows = $salaryQuery->lockForUpdate()->get(['payroll']);
            if ($salaryRows->contains(fn ($row): bool => (int) ($row->payroll ?? 0) === 1)) {
                throw new RuntimeException('This DTR posting has already entered payroll and cannot be changed to Leave Credit mode.');
            }

            $salaryQuery->delete();
        }

        $postQuery = LateRecordPost::query()
            ->where('emid', $dtrid)
            ->where('recmon', $month)
            ->where('recyr', $year)
            ->where('rtype', $type)
            ->where('crtype', 1);
        $this->applyBaseDateScope($postQuery, $baseFrom, $baseTo, 'laterecordpost');
        $salaryIds = $postQuery->lockForUpdate()->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($salaryIds !== []) {
            if (Schema::hasTable('dtr_minute_allocations')) {
                DB::table('dtr_minute_allocations')
                    ->whereIn('salary_post_id', $salaryIds)
                    ->where('allocation_mode', 'salary')
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->update([
                        'status' => 'voided',
                        'voided_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            DB::table('laterecordpost')->whereIn('id', $salaryIds)->delete();
        }
    }

    /**
     * Remove an unfinalized Leave Credit posting before creating a salary
     * posting for the same DTR source. Historical/finalized rows are retained
     * and make the mode transition fail instead of losing audit state.
     */
    public function clearLeaveCreditPostingForSalary(
        string $dtrid,
        string $month,
        string $year,
        string $type,
        ?string $baseFrom = null,
        ?string $baseTo = null,
    ): void {
        $postQuery = LateRecordPost::query()
            ->where('emid', $dtrid)
            ->where('recmon', $month)
            ->where('recyr', $year)
            ->where('rtype', $type)
            ->where('crtype', 2);
        $this->applyBaseDateScope($postQuery, $baseFrom, $baseTo, 'laterecordpost');
        $leavePosts = $postQuery->lockForUpdate()->get(['id', 'postad']);
        $leaveIds = $leavePosts->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($leaveIds === []) {
            return;
        }

        if (Schema::hasTable('leavecreditrec')) {
            $legacyQuery = DB::table('leavecreditrec')
                ->where('emdtrid', $dtrid)
                ->whereIn('recid', $leaveIds)
                ->where('typerec', 5);
            $legacySelect = ['id', 'recid'];
            if (Schema::hasColumn('leavecreditrec', 'postad')) {
                $legacySelect[] = 'postad';
            }
            $legacyRows = $legacyQuery->lockForUpdate()->get($legacySelect);

            if ($leavePosts->contains(fn ($row): bool => (int) ($row->postad ?? 0) === 1)
                || $legacyRows->contains(fn ($row): bool => (int) ($row->postad ?? 0) === 1)) {
                throw new RuntimeException('This DTR Leave Credit posting has been finalized and cannot be changed to Salary mode.');
            }

            DB::table('leavecreditrec')
                ->whereIn('id', $legacyRows->pluck('id')->all())
                ->delete();
        }

        if (Schema::hasTable('dtr_leave_credit_conversions')) {
            $active = DB::table('dtr_leave_credit_conversions')
                ->whereIn('source_record_id', $leaveIds)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get(['id']);

            if ($active->isNotEmpty()) {
                $conversionIds = $active->pluck('id')->all();
                DB::table('dtr_leave_credit_conversions')
                    ->whereIn('id', $conversionIds)
                    ->update([
                        'status' => 'voided',
                        'voided_at' => now(),
                        'updated_at' => now(),
                    ]);

                if (Schema::hasTable('dtr_minute_allocations')) {
                    DB::table('dtr_minute_allocations')
                        ->whereIn('leave_conversion_id', $conversionIds)
                        ->where('allocation_mode', 'leave_credit')
                        ->where('status', 'active')
                        ->lockForUpdate()
                        ->update([
                            'status' => 'voided',
                            'voided_at' => now(),
                            'updated_at' => now(),
                        ]);
                }
            }
        }

        DB::table('laterecordpost')->whereIn('id', $leaveIds)->delete();

        if (LeaveCreditReconciliationService::hasSchema()) {
            $employee = EmployeeModel::query()->where('dtrid', $dtrid)->first();
            if ($employee !== null) {
                app(LeaveCreditReconciliationService::class)->reconcileCurrent(
                    $employee,
                    (int) $year,
                    LeaveCreditReconciliationService::TRIGGER_DTR_REVERSAL,
                    0,
                    'DTR Leave Credit posting reversed during mode change.',
                );
            }
        }
    }

    public function scheduledWorkdayMinutes(EmployeeModel $employee, string $date): ?int
    {
        $schedule = $this->scheduleResolver->resolve($employee, $date);
        if (($schedule['is_rest_day'] ?? false) === true) {
            return null;
        }

        $minutes = 0;
        foreach ([['am_in', 'am_out'], ['pm_in', 'pm_out']] as [$start, $end]) {
            $from = $this->minutesOfDay($schedule[$start] ?? null);
            $to = $this->minutesOfDay($schedule[$end] ?? null);
            if ($from === null || $to === null) {
                continue;
            }
            if ($to < $from) {
                $to += 24 * 60;
            }
            $minutes += max(0, $to - $from);
        }

        return $minutes > 0 ? $minutes : null;
    }

    public function minutesToUnits(int $lateMinutes, int $scheduledMinutes): int
    {
        if ($lateMinutes <= 0 || $scheduledMinutes <= 0) {
            return 0;
        }

        return (int) round(($lateMinutes * 1000) / $scheduledMinutes, 0, PHP_ROUND_HALF_UP);
    }

    private function minutesOfDay(mixed $time): ?int
    {
        $value = trim((string) ($time ?? ''));
        if ($value === '') {
            return null;
        }

        $format = preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $value) === 1
            ? 'H:i:s'
            : (preg_match('/^\d{1,2}:\d{2}$/', $value) === 1 ? 'H:i' : null);
        if ($format === null) {
            return null;
        }

        try {
            $parsed = CarbonImmutable::createFromFormat($format, $value);
        } catch (\Throwable) {
            return null;
        }

        return $parsed?->hour * 60 + $parsed?->minute;
    }

    private function toUnits(mixed $value): int
    {
        return (int) round(((float) $value) * 1000, 0, PHP_ROUND_HALF_UP);
    }

    private function fromUnits(int $units): float
    {
        return round($units / 1000, 3);
    }

    private function lockEmployee(EmployeeModel $employee): void
    {
        EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
    }

    private function applyBaseDateScope(
        object $query,
        ?string $baseFrom,
        ?string $baseTo,
        ?string $table = null,
    ): void
    {
        if ($table !== null
            && (! Schema::hasColumn($table, 'basedatefr') || ! Schema::hasColumn($table, 'basedateto'))) {
            if ($baseFrom !== null || $baseTo !== null) {
                throw new RuntimeException(sprintf(
                    'Cannot safely reconcile DTR posting because %s lacks its base-date identity columns.',
                    $table
                ));
            }

            return;
        }

        if ($baseFrom === null && $baseTo === null) {
            $query->whereNull('basedatefr')->whereNull('basedateto');
            return;
        }

        $query->whereDate('basedatefr', $baseFrom)->whereDate('basedateto', $baseTo);
    }
}
