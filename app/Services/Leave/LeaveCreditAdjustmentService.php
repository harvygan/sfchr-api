<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Exceptions\LeaveCreditAdjustmentException;
use App\Models\EmployeeModel;
use App\Models\LeaveCreditAdjustment;
use App\Models\LeaveCreditYearSnapshot;
use App\Services\System\ActivityLogger;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeaveCreditAdjustmentService
{
    private const STALE_MESSAGE = 'Leave-credit adjustment details changed after preview. Review the updated values before confirming again.';
    private const RESERVATION_BLOCKER = "Resolve pending leave requests before posting an adjustment that would over-reserve the employee's available leave credits.";

    public function __construct(
        private readonly LeaveCreditBalanceService $balances,
        private readonly ActivityLogger $logger,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function history(): array
    {
        return LeaveCreditAdjustment::query()
            ->with(['snapshot.employee', 'creator', 'reversal'])
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (LeaveCreditAdjustment $adjustment): array => $this->presentAdjustment($adjustment))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function currentYearTargets(): array
    {
        return LeaveCreditYearSnapshot::query()
            ->with('employee')
            ->where('credit_year', $this->today()->year)
            ->orderBy('employee_id')
            ->get()
            ->map(function (LeaveCreditYearSnapshot $snapshot): ?array {
                try {
                    return $this->presentTarget($this->target((int) $snapshot->id));
                } catch (LeaveCreditAdjustmentException) {
                    return null;
                }
            })
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public function preview(
        int $snapshotId,
        mixed $vlAmount,
        mixed $slAmount,
        mixed $silAmount,
        string $effectiveDate,
        string $reason,
    ): array {
        [$vlUnits, $slUnits, $silUnits] = $this->deltas($vlAmount, $slAmount, $silAmount);
        $date = $this->effectiveDate($effectiveDate);
        $reason = $this->reason($reason);
        $target = $this->target($snapshotId);

        return $this->publicPreview($this->buildPreview(
            'add',
            $target,
            $vlUnits,
            $slUnits,
            $silUnits,
            $date,
            $reason,
        ));
    }

    /** @return array<string, mixed> */
    public function post(
        int $snapshotId,
        mixed $vlAmount,
        mixed $slAmount,
        mixed $silAmount,
        string $effectiveDate,
        string $reason,
        string $fingerprint,
        int $actorUserId,
    ): array {
        [$vlUnits, $slUnits, $silUnits] = $this->deltas($vlAmount, $slAmount, $silAmount);
        $date = $this->effectiveDate($effectiveDate);
        $reason = $this->reason($reason);
        $expectedHash = $this->decryptFingerprint($fingerprint);

        return DB::transaction(function () use (
            $snapshotId,
            $vlUnits,
            $slUnits,
            $silUnits,
            $date,
            $reason,
            $expectedHash,
            $actorUserId,
        ): array {
            $target = $this->lockedTarget($snapshotId);
            $ledger = $this->lockBalanceInputs($target);
            $preview = $this->buildPreview('add', $target, $vlUnits, $slUnits, $silUnits, $date, $reason, null, $ledger);
            $this->assertFreshAndPostable($expectedHash, $preview);
            $this->assertActor($actorUserId);

            $adjustment = $this->insertAdjustment(
                $target['snapshot'],
                $vlUnits,
                $slUnits,
                $silUnits,
                $date,
                $reason,
                $actorUserId,
            );

            $this->writeActivity($adjustment, $target, $actorUserId, 'create');

            return [
                'adjustment' => $this->presentAdjustment($adjustment->fresh(['snapshot.employee', 'creator', 'reversal'])),
                'balance' => $this->balancePresentation($this->authoritativeBalance($target)),
            ];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function reversalPreview(int $adjustmentId, string $reason): array
    {
        $reason = $this->reason($reason);
        $original = $this->reversibleOriginal($adjustmentId);
        $target = $this->target((int) $original->snapshot_id);
        [$vlUnits, $slUnits, $silUnits] = $this->inverse($original);

        return $this->publicPreview($this->buildPreview(
            'reverse',
            $target,
            $vlUnits,
            $slUnits,
            $silUnits,
            $this->today(),
            $reason,
            $original,
        ));
    }

    /** @return array<string, mixed> */
    public function reverse(
        int $adjustmentId,
        string $reason,
        string $fingerprint,
        int $actorUserId,
    ): array {
        $reason = $this->reason($reason);
        $expectedHash = $this->decryptFingerprint($fingerprint);
        $hint = LeaveCreditAdjustment::query()->find($adjustmentId);
        if ($hint === null) {
            throw new LeaveCreditAdjustmentException('adjustment_missing', 'Select an existing leave-credit adjustment.');
        }

        try {
            return DB::transaction(function () use ($adjustmentId, $hint, $reason, $expectedHash, $actorUserId): array {
                $target = $this->lockedTarget((int) $hint->snapshot_id);
                $ledger = $this->lockBalanceInputs($target);
                $original = $ledger->firstWhere('id', $adjustmentId);
                if (! $original instanceof LeaveCreditAdjustment) {
                    throw new LeaveCreditAdjustmentException('adjustment_missing', 'Select an existing leave-credit adjustment.');
                }
                $this->assertReversible($original, $ledger);
                [$vlUnits, $slUnits, $silUnits] = $this->inverse($original);
                $preview = $this->buildPreview(
                    'reverse',
                    $target,
                    $vlUnits,
                    $slUnits,
                    $silUnits,
                    $this->today(),
                    $reason,
                    $original,
                    $ledger,
                );
                $this->assertFreshAndPostable($expectedHash, $preview);
                $this->assertActor($actorUserId);

                $reversal = $this->insertAdjustment(
                    $target['snapshot'],
                    $vlUnits,
                    $slUnits,
                    $silUnits,
                    $this->today(),
                    $reason,
                    $actorUserId,
                    (int) $original->id,
                );
                $this->writeActivity($reversal, $target, $actorUserId, 'reverse');

                return [
                    'original' => $this->presentAdjustment($original->fresh(['snapshot.employee', 'creator', 'reversal'])),
                    'reversal' => $this->presentAdjustment($reversal->fresh(['snapshot.employee', 'creator', 'reversal'])),
                    'balance' => $this->balancePresentation($this->authoritativeBalance($target)),
                ];
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isDuplicateReversal($exception)) {
                throw new LeaveCreditAdjustmentException(
                    'already_reversed',
                    'This leave-credit adjustment has already been reversed.',
                    409,
                );
            }
            throw $exception;
        }
    }

    /**
     * @param array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} $target
     * @param Collection<int, LeaveCreditAdjustment>|null $ledger
     * @return array<string, mixed>
     */
    private function buildPreview(
        string $kind,
        array $target,
        int $vlUnits,
        int $slUnits,
        int $silUnits,
        CarbonImmutable $effectiveDate,
        string $reason,
        ?LeaveCreditAdjustment $original = null,
        ?Collection $ledger = null,
    ): array {
        $balance = $this->authoritativeBalance($target);
        $ledger ??= LeaveCreditAdjustment::query()
            ->where('snapshot_id', $target['snapshot']->id)
            ->orderBy('id')
            ->get();

        $projectedRemainingVl = (int) $balance['remaining_vl_units'] + $vlUnits;
        $projectedRemainingSl = (int) $balance['remaining_sl_units'] + $slUnits;
        $projectedRemainingSil = (int) $balance['remaining_sil_units'] + $silUnits;
        $projectedAvailableVl = (int) $balance['available_vl_units'] + $vlUnits;
        $projectedAvailableSl = (int) $balance['available_sl_units'] + $slUnits;
        $projectedAvailableSil = (int) $balance['available_sil_units'] + $silUnits;
        $warnings = [];
        $blockers = [];

        if ($effectiveDate->lt($this->today())) {
            $warnings[] = 'This adjustment is backdated and will change prior as-of balances within the current year.';
        }
        if ($projectedRemainingVl < 0 || $projectedRemainingSl < 0 || $projectedRemainingSil < 0) {
            $warnings[] = 'This adjustment creates a negative leave-credit balance because finalized consumption exceeds the corrected entitlement.';
        }
        if ($vlUnits < 0 && (int) $balance['reserved_vl_units'] > 0 && $projectedAvailableVl < 0) {
            $blockers['vl_amount'] = self::RESERVATION_BLOCKER;
        }
        if ($slUnits < 0 && (int) $balance['reserved_sl_units'] > 0 && $projectedAvailableSl < 0) {
            $blockers['sl_amount'] = self::RESERVATION_BLOCKER;
        }
        if ($silUnits < 0 && (int) $balance['reserved_sil_units'] > 0 && $projectedAvailableSil < 0) {
            $blockers['sil_amount'] = self::RESERVATION_BLOCKER;
        }
        if ((int) $target['snapshot']->domain_version !== 2 && $silUnits !== 0) {
            $blockers['sil_amount'] = 'SIL adjustments require a SIL-aware leave-credit year.';
        }

        $material = [
            'kind' => $kind,
            'snapshot_id' => (int) $target['snapshot']->id,
            'employee_id' => (int) $target['employee']->id,
            'employee_dtr_id' => (int) $target['employee']->dtrid,
            'emleaverec_id' => (int) $target['credit']->id,
            'credit_year' => (int) $target['snapshot']->credit_year,
            'effective_date' => $effectiveDate->toDateString(),
            'vl_units' => $vlUnits,
            'sl_units' => $slUnits,
            'sil_units' => $silUnits,
            'reason_hash' => hash('sha256', $reason),
            'original_adjustment_id' => $original?->id === null ? null : (int) $original->id,
            'balance' => $this->balanceMaterial($balance),
            'ledger' => $ledger->map(fn (LeaveCreditAdjustment $row): array => [
                'id' => (int) $row->id,
                'effective_date' => $row->effective_date?->format('Y-m-d'),
                'vl_units' => $this->balances->toUnits($row->vl_amount),
                'sl_units' => $this->balances->toUnits($row->sl_amount),
                'sil_units' => $this->balances->toUnits($row->sil_amount),
                'reverses_adjustment_id' => $row->reverses_adjustment_id === null ? null : (int) $row->reverses_adjustment_id,
                'created_at' => $row->created_at?->format('Y-m-d H:i:s.u'),
            ])->values()->all(),
        ];

        return [
            'kind' => $kind,
            'status' => $blockers === [] ? 'ready' : 'blocked',
            'can_post' => $blockers === [],
            'target' => $this->presentTarget($target),
            'current' => $this->balancePresentation($balance),
            'entered' => [
                'vl_amount' => $this->decimal($vlUnits),
                'sl_amount' => $this->decimal($slUnits),
                'sil_amount' => $this->decimal($silUnits),
                'effective_date' => $effectiveDate->toDateString(),
                'reason' => $reason,
            ],
            'projected' => [
                'remaining_vl' => $this->decimal($projectedRemainingVl),
                'remaining_sl' => $this->decimal($projectedRemainingSl),
                'remaining_sil' => $this->decimal($projectedRemainingSil),
                'available_vl' => $this->decimal($projectedAvailableVl),
                'available_sl' => $this->decimal($projectedAvailableSl),
                'available_sil' => $this->decimal($projectedAvailableSil),
                'remaining_vl_units' => $projectedRemainingVl,
                'remaining_sl_units' => $projectedRemainingSl,
                'remaining_sil_units' => $projectedRemainingSil,
                'available_vl_units' => $projectedAvailableVl,
                'available_sl_units' => $projectedAvailableSl,
                'available_sil_units' => $projectedAvailableSil,
            ],
            'warnings' => $warnings,
            'blockers' => $blockers,
            'original' => $original === null ? null : $this->presentAdjustment($original->fresh(['snapshot.employee', 'creator', 'reversal'])),
            'fingerprint' => $blockers === [] ? Crypt::encryptString($this->materialHash($material)) : null,
            'material' => $material,
        ];
    }

    /** @param array<string, mixed> $preview */
    private function assertFreshAndPostable(string $expectedHash, array $preview): void
    {
        if (! hash_equals($expectedHash, $this->materialHash($preview['material']))) {
            throw $this->stale($this->publicPreview($preview));
        }
        if (! $preview['can_post']) {
            throw new LeaveCreditAdjustmentException(
                'pending_reservation',
                (string) reset($preview['blockers']),
                422,
                $this->publicPreview($preview),
            );
        }
    }

    /** @return array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} */
    private function target(int $snapshotId): array
    {
        $snapshot = LeaveCreditYearSnapshot::query()->find($snapshotId);
        if ($snapshot === null) {
            throw new LeaveCreditAdjustmentException('uninitialized_year', "Initialize the employee's leave-credit year before posting an adjustment.");
        }
        $employee = EmployeeModel::query()->find((int) $snapshot->employee_id);
        $credit = DB::table('emleaverec')->where('id', $snapshot->emleaverec_id)->first();

        return $this->validateTarget($snapshot, $employee, $credit);
    }

    /** @return array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} */
    private function lockedTarget(int $snapshotId): array
    {
        $hint = DB::table('leave_credit_year_snapshots')->where('id', $snapshotId)->first();
        if ($hint === null) {
            throw new LeaveCreditAdjustmentException('uninitialized_year', "Initialize the employee's leave-credit year before posting an adjustment.");
        }

        $employee = EmployeeModel::query()->whereKey((int) $hint->employee_id)->lockForUpdate()->first();
        $credit = DB::table('emleaverec')->where('id', (int) $hint->emleaverec_id)->lockForUpdate()->first();
        $snapshot = LeaveCreditYearSnapshot::query()->whereKey($snapshotId)->lockForUpdate()->first();
        if ($snapshot === null) {
            throw new LeaveCreditAdjustmentException('uninitialized_year', "Initialize the employee's leave-credit year before posting an adjustment.");
        }

        return $this->validateTarget($snapshot, $employee, $credit);
    }

    /**
     * @return array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object}
     */
    private function validateTarget(
        LeaveCreditYearSnapshot $snapshot,
        ?EmployeeModel $employee,
        ?object $credit,
    ): array {
        if ((int) $snapshot->credit_year !== $this->today()->year) {
            throw new LeaveCreditAdjustmentException('year_not_current', 'Leave-credit adjustments may only be posted to the current calendar year.');
        }
        if ($employee === null || $credit === null) {
            throw new LeaveCreditAdjustmentException('partial_state', 'The initialized leave-credit year is incomplete and requires administrative review.');
        }
        if ($employee->dtrid === null
            || (int) $employee->dtrid <= 0
            || (int) $snapshot->employee_id !== (int) $employee->id
            || (int) $snapshot->employee_dtr_id_snapshot !== (int) $employee->dtrid
            || (int) $snapshot->emleaverec_id !== (int) $credit->id
            || (int) $credit->emid !== (int) $employee->dtrid
            || (int) $credit->yrleave !== (int) $snapshot->credit_year) {
            throw new LeaveCreditAdjustmentException('identity_mismatch', 'The leave-credit snapshot and legacy record identities do not match. Administrative review is required.');
        }
        if (! in_array((string) $snapshot->source, ['legacy', 'policy'], true)) {
            throw new LeaveCreditAdjustmentException('invalid_snapshot', 'The leave-credit snapshot source is invalid.');
        }
        if (LeaveCreditYearSnapshot::query()
            ->where('employee_id', $employee->id)
            ->where('credit_year', $snapshot->credit_year)
            ->limit(2)->count() !== 1
            || LeaveCreditYearSnapshot::query()->where('emleaverec_id', $credit->id)->limit(2)->count() !== 1
            || DB::table('emleaverec')->where('emid', $employee->dtrid)->where('yrleave', $snapshot->credit_year)->limit(2)->count() !== 1) {
            throw new LeaveCreditAdjustmentException('duplicate_target', 'Duplicate leave-credit records exist for this employee and year. Administrative review is required.');
        }

        return ['snapshot' => $snapshot, 'employee' => $employee, 'credit' => $credit];
    }

    /**
     * @param array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} $target
     * @return Collection<int, LeaveCreditAdjustment>
     */
    private function lockBalanceInputs(array $target): Collection
    {
        $employee = $target['employee'];
        $year = (int) $target['snapshot']->credit_year;
        $ledger = LeaveCreditAdjustment::query()
            ->where('snapshot_id', $target['snapshot']->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $leaveIds = DB::table('leavefile')
            ->where('emid', $employee->id)
            ->whereYear('filingdate', $year)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
        DB::table('leaveconsume')
            ->where(function ($query) use ($employee, $year, $leaveIds): void {
                $query->where(function ($rows) use ($employee, $year): void {
                    $rows->where('emid', $employee->id)->whereYear('dateeffect', $year);
                });
                if ($leaveIds->isNotEmpty()) {
                    $query->orWhereIn('leavefile', $leaveIds);
                }
            })
            ->orderBy('int')
            ->lockForUpdate()
            ->get();

        if (Schema::hasTable('leavecreditrec') && Schema::hasTable('laterecordpost')) {
            $lateSourceIds = DB::table('leavecreditrec')
                ->where('emdtrid', $employee->dtrid)
                ->where('yrlv', $year)
                ->where('typerec', 5)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('recid');
            if ($lateSourceIds->isNotEmpty()) {
                DB::table('laterecordpost')->whereIn('id', $lateSourceIds)->orderBy('id')->lockForUpdate()->get();
            }
        }

        return $ledger;
    }

    /** @param array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} $target */
    private function authoritativeBalance(array $target): array
    {
        $balance = $this->balances->calculate(
            $target['employee'],
            (int) $target['snapshot']->credit_year,
            $this->today(),
        );
        if (! $balance['configured'] || $balance['integrity_error']) {
            throw new LeaveCreditAdjustmentException(
                'balance_integrity',
                $balance['integrity_warnings'][0] ?? 'The leave-credit balance has an integrity error and cannot be adjusted.',
            );
        }

        return $balance;
    }

    private function reversibleOriginal(int $adjustmentId): LeaveCreditAdjustment
    {
        $original = LeaveCreditAdjustment::query()->with(['snapshot.employee', 'creator', 'reversal'])->find($adjustmentId);
        if ($original === null) {
            throw new LeaveCreditAdjustmentException('adjustment_missing', 'Select an existing leave-credit adjustment.');
        }
        $this->assertReversible($original);

        return $original;
    }

    /** @param Collection<int, LeaveCreditAdjustment>|null $ledger */
    private function assertReversible(LeaveCreditAdjustment $original, ?Collection $ledger = null): void
    {
        if ($original->reverses_adjustment_id !== null) {
            throw new LeaveCreditAdjustmentException('reversal_chain', 'Reversal entries cannot be reversed. Post a new independent adjustment if another correction is required.');
        }
        $alreadyReversed = $ledger === null
            ? LeaveCreditAdjustment::query()->where('reverses_adjustment_id', $original->id)->exists()
            : $ledger->contains(fn (LeaveCreditAdjustment $row): bool => (int) $row->reverses_adjustment_id === (int) $original->id);
        if ($alreadyReversed) {
            throw new LeaveCreditAdjustmentException('already_reversed', 'This leave-credit adjustment has already been reversed.', 409);
        }
        if ((int) $original->snapshot?->credit_year !== $this->today()->year
            && (int) (LeaveCreditYearSnapshot::query()->whereKey($original->snapshot_id)->value('credit_year') ?? 0) !== $this->today()->year) {
            throw new LeaveCreditAdjustmentException('year_not_current', 'Only current-year leave-credit adjustments can be reversed.');
        }
    }

    /** @return array{int, int, int} */
    private function inverse(LeaveCreditAdjustment $original): array
    {
        return [
            -$this->balances->toUnits($original->vl_amount),
            -$this->balances->toUnits($original->sl_amount),
            -$this->balances->toUnits($original->sil_amount),
        ];
    }

    private function insertAdjustment(
        LeaveCreditYearSnapshot $snapshot,
        int $vlUnits,
        int $slUnits,
        int $silUnits,
        CarbonImmutable $effectiveDate,
        string $reason,
        int $actorUserId,
        ?int $reversesAdjustmentId = null,
    ): LeaveCreditAdjustment {
        $adjustment = new LeaveCreditAdjustment();
        $adjustment->snapshot_id = (int) $snapshot->id;
        $adjustment->effective_date = $effectiveDate->toDateString();
        $adjustment->vl_amount = $this->decimal($vlUnits);
        $adjustment->sl_amount = $this->decimal($slUnits);
        if (Schema::hasColumn('leave_credit_adjustments', 'sil_amount')) {
            $adjustment->sil_amount = $this->decimal($silUnits);
        }
        $adjustment->reason = $reason;
        $adjustment->created_by = $actorUserId;
        $adjustment->reverses_adjustment_id = $reversesAdjustmentId;
        $adjustment->created_at = now();
        $adjustment->save();

        if (Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id')
            && LeaveCreditReconciliationService::hasSchema()) {
            $authority = app(LeaveCreditReconciliationService::class)->current(
                (int) $snapshot->employee_id,
                (int) $snapshot->credit_year,
            );
            if ($authority !== null) {
                $values = ['authority_revision_id' => (int) $authority->id];
                if (Schema::hasColumn('leave_credit_adjustments', 'cycle_key')) {
                    $values['cycle_key'] = $authority->cycle_key;
                }
                DB::table('leave_credit_adjustments')->where('id', $adjustment->id)->update($values);
                $adjustment->forceFill($values);
            }
        }

        return $adjustment;
    }

    /**
     * @param array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} $target
     */
    private function writeActivity(
        LeaveCreditAdjustment $adjustment,
        array $target,
        int $actorUserId,
        string $action,
    ): void {
        $this->logger->write(
            'leave_credit_adjustment',
            $action,
            sprintf(
                '%s leave-credit adjustment adjustment_id=%d snapshot_id=%d employee_id=%d credit_year=%d vl_delta=%s sl_delta=%s sil_delta=%s effective_date=%s reverses_adjustment_id=%s.',
                $action === 'reverse' ? 'Reversed' : 'Posted',
                $adjustment->id,
                $target['snapshot']->id,
                $target['employee']->id,
                $target['snapshot']->credit_year,
                $adjustment->vl_amount,
                $adjustment->sl_amount,
                $adjustment->sil_amount,
                $adjustment->effective_date?->format('Y-m-d'),
                $adjustment->reverses_adjustment_id === null ? 'null' : (string) $adjustment->reverses_adjustment_id,
            ),
            (int) $target['employee']->id,
            $actorUserId,
        );
    }

    /** @return array{int, int, int} */
    private function deltas(mixed $vlAmount, mixed $slAmount, mixed $silAmount): array
    {
        $vlUnits = $this->parseDelta($vlAmount, 'VL adjustment');
        $slUnits = $this->parseDelta($slAmount, 'SL adjustment');
        $silUnits = $this->parseDelta($silAmount, 'SIL adjustment');
        if ($vlUnits === 0 && $slUnits === 0 && $silUnits === 0) {
            throw new LeaveCreditAdjustmentException('zero_adjustment', 'Enter a nonzero VL, SL, or SIL adjustment.');
        }

        return [$vlUnits, $slUnits, $silUnits];
    }

    private function parseDelta(mixed $value, string $label): int
    {
        $normalized = trim((string) $value);
        if (preg_match('/^-?\d{1,8}(?:\.\d{1,3})?$/', $normalized) !== 1) {
            throw new LeaveCreditAdjustmentException(
                'invalid_delta',
                $label.' must be a signed amount with no more than 3 decimal places.',
            );
        }

        $negative = str_starts_with($normalized, '-');
        $unsigned = ltrim($normalized, '-');
        [$integer, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $units = ((int) $integer * 1000) + (int) str_pad($fraction, 3, '0');

        return $negative ? -$units : $units;
    }

    private function effectiveDate(string $value): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', trim($value));
        } catch (InvalidFormatException) {
            $date = false;
        }
        if ($date === false || $date->format('Y-m-d') !== trim($value)) {
            throw new LeaveCreditAdjustmentException('invalid_effective_date', 'Enter a valid adjustment effective date.');
        }
        if ($date->year !== $this->today()->year) {
            throw new LeaveCreditAdjustmentException('date_outside_year', 'The effective date must fall within the current leave-credit year.');
        }
        if ($date->gt($this->today())) {
            throw new LeaveCreditAdjustmentException('future_effective_date', 'The adjustment effective date cannot be in the future.');
        }

        return $date;
    }

    private function reason(string $value): string
    {
        $reason = trim($value);
        if ($reason === '') {
            throw new LeaveCreditAdjustmentException('reason_required', 'Enter a reason for the leave-credit adjustment.');
        }
        if (mb_strlen($reason) > 1000) {
            throw new LeaveCreditAdjustmentException('reason_too_long', 'The adjustment reason may not exceed 1000 characters.');
        }

        return $reason;
    }

    private function decryptFingerprint(string $fingerprint): string
    {
        try {
            $hash = Crypt::decryptString($fingerprint);
        } catch (DecryptException) {
            throw $this->stale();
        }
        if (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
            throw $this->stale();
        }

        return $hash;
    }

    /** @param array<string, mixed> $material */
    private function materialHash(array $material): string
    {
        ksort($material);

        return hash('sha256', json_encode($material, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** @param array<string, mixed>|null $preview */
    private function stale(?array $preview = null): LeaveCreditAdjustmentException
    {
        return new LeaveCreditAdjustmentException('stale_preview', self::STALE_MESSAGE, 409, $preview);
    }

    private function assertActor(int $actorUserId): void
    {
        if ($actorUserId <= 0 || ! DB::table('muser')->where('id', $actorUserId)->exists()) {
            throw new LeaveCreditAdjustmentException('actor_missing', 'The authenticated adjustment actor is unavailable.', 403);
        }
    }

    private function isDuplicateReversal(QueryException $exception): bool
    {
        return (string) ($exception->errorInfo[0] ?? '') === '23000'
            && str_contains(strtolower($exception->getMessage()), 'lca_reverses_unique');
    }

    /** @param array<string, mixed> $preview */
    private function publicPreview(array $preview): array
    {
        unset($preview['material']);

        return $preview;
    }

    /** @param array<string, mixed> $balance */
    private function balanceMaterial(array $balance): array
    {
        return [
            'opening_vl_units' => (int) $balance['opening_vl_units'],
            'opening_sl_units' => (int) $balance['opening_sl_units'],
            'opening_sil_units' => (int) $balance['opening_sil_units'],
            'earned_vl_units' => (int) $balance['earned_vl_units'],
            'earned_sl_units' => (int) $balance['earned_sl_units'],
            'earned_sil_units' => (int) $balance['earned_sil_units'],
            'consumed_vl_units' => (int) $balance['consumed_vl_units'],
            'consumed_sl_units' => (int) $balance['consumed_sl_units'],
            'consumed_sil_units' => (int) $balance['consumed_sil_units'],
            'reserved_vl_units' => (int) $balance['reserved_vl_units'],
            'reserved_sl_units' => (int) $balance['reserved_sl_units'],
            'reserved_sil_units' => (int) $balance['reserved_sil_units'],
            'remaining_vl_units' => (int) $balance['remaining_vl_units'],
            'remaining_sl_units' => (int) $balance['remaining_sl_units'],
            'remaining_sil_units' => (int) $balance['remaining_sil_units'],
            'available_vl_units' => (int) $balance['available_vl_units'],
            'available_sl_units' => (int) $balance['available_sl_units'],
            'available_sil_units' => (int) $balance['available_sil_units'],
            'domain_version' => $balance['domain_version'],
        ];
    }

    /** @param array<string, mixed> $balance */
    private function balancePresentation(array $balance): array
    {
        return [
            'as_of_date' => $balance['as_of_date'],
            'remaining_vl' => $this->decimal((int) $balance['remaining_vl_units']),
            'remaining_sl' => $this->decimal((int) $balance['remaining_sl_units']),
            'remaining_sil' => $this->decimal((int) $balance['remaining_sil_units']),
            'available_vl' => $this->decimal((int) $balance['available_vl_units']),
            'available_sl' => $this->decimal((int) $balance['available_sl_units']),
            'available_sil' => $this->decimal((int) $balance['available_sil_units']),
            'reserved_vl' => $this->decimal((int) $balance['reserved_vl_units']),
            'reserved_sl' => $this->decimal((int) $balance['reserved_sl_units']),
            'reserved_sil' => $this->decimal((int) $balance['reserved_sil_units']),
            'consumed_vl' => $this->decimal((int) $balance['consumed_vl_units']),
            'consumed_sl' => $this->decimal((int) $balance['consumed_sl_units']),
            'consumed_sil' => $this->decimal((int) $balance['consumed_sil_units']),
            'domain_version' => $balance['domain_version'],
            'is_sil_aware' => $balance['is_sil_aware'],
            'remaining_leave_value' => number_format((float) $balance['remaining_leave_value'], 2, '.', ''),
            ...$this->balanceMaterial($balance),
        ];
    }

    /** @param array{snapshot: LeaveCreditYearSnapshot, employee: EmployeeModel, credit: object} $target */
    private function presentTarget(array $target): array
    {
        $snapshot = $target['snapshot'];
        $employee = $target['employee'];

        return [
            'snapshot_id' => (int) $snapshot->id,
            'employee' => [
                'id' => (int) $employee->id,
                'name' => $this->employeeDisplayName($employee),
                'code' => $employee->ecode,
                'dtr_id' => (int) $employee->dtrid,
                'branch_id' => $employee->branch === null ? null : (int) $employee->branch,
                'department_id' => $employee->dept === null ? null : (int) $employee->dept,
            ],
            'credit_year' => (int) $snapshot->credit_year,
            'source' => $snapshot->source,
            'source_label' => $snapshot->source === 'legacy' ? 'Legacy Monthly' : 'Policy',
            'policy_id' => $snapshot->policy_id === null ? null : (int) $snapshot->policy_id,
            'policy_name' => $snapshot->policy_name_snapshot,
            'domain_version' => (int) $snapshot->domain_version,
            'is_sil_aware' => (int) $snapshot->domain_version === 2,
        ];
    }

    /** @return array<string, mixed> */
    public function presentAdjustment(LeaveCreditAdjustment $adjustment): array
    {
        $adjustment->loadMissing(['snapshot.employee', 'creator', 'reversal']);
        $snapshot = $adjustment->snapshot;
        $employee = $snapshot?->employee;
        $isReversal = $adjustment->reverses_adjustment_id !== null;
        $isReversed = ! $isReversal && $adjustment->reversal !== null;
        $status = $isReversal ? 'reversal' : ($isReversed ? 'reversed' : 'active');
        if (! $isReversal && Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id') && $adjustment->authority_revision_id !== null) {
            $currentAuthorityId = Schema::hasTable('employee_leave_credit_authority_revisions')
                ? DB::table('employee_leave_credit_authority_revisions')->where('employee_id', $snapshot?->employee_id)->where('credit_year', $snapshot?->credit_year)->where('is_current', true)->value('id')
                : null;
            if ($currentAuthorityId !== null && (int) $currentAuthorityId !== (int) $adjustment->authority_revision_id) {
                $status = 'inactive_cycle';
            }
        }

        return [
            'id' => (int) $adjustment->id,
            'snapshot_id' => (int) $adjustment->snapshot_id,
            'employee' => [
                'id' => (int) ($employee?->id ?? $snapshot?->employee_id ?? 0),
                'name' => $this->employeeDisplayName($employee),
                'code' => $employee?->ecode,
                'branch_id' => $employee?->branch === null ? null : (int) $employee->branch,
                'department_id' => $employee?->dept === null ? null : (int) $employee->dept,
            ],
            'credit_year' => (int) ($snapshot?->credit_year ?? 0),
            'source' => $snapshot?->source,
            'source_label' => $snapshot?->source === 'legacy' ? 'Legacy Monthly' : 'Policy',
            'policy_name' => $snapshot?->policy_name_snapshot,
            'authority_revision_id' => Schema::hasColumn('leave_credit_adjustments', 'authority_revision_id') && $adjustment->authority_revision_id !== null ? (int) $adjustment->authority_revision_id : null,
            'cycle_key' => Schema::hasColumn('leave_credit_adjustments', 'cycle_key') ? $adjustment->cycle_key : null,
            'vl_amount' => $this->decimal($this->balances->toUnits($adjustment->vl_amount)),
            'sl_amount' => $this->decimal($this->balances->toUnits($adjustment->sl_amount)),
            'sil_amount' => $this->decimal($this->balances->toUnits($adjustment->sil_amount)),
            'effective_date' => $adjustment->effective_date?->format('Y-m-d'),
            'effective_date_label' => $adjustment->effective_date?->format('M d, Y'),
            'reason' => $adjustment->reason,
            'created_by' => $adjustment->created_by === null ? null : (int) $adjustment->created_by,
            'created_by_name' => $adjustment->creator?->fullname ?? $adjustment->creator?->username ?? $adjustment->creator?->uname,
            'created_at' => $adjustment->created_at?->toIso8601String(),
            'created_at_label' => $adjustment->created_at?->format('M d, Y h:i A'),
            'reverses_adjustment_id' => $adjustment->reverses_adjustment_id === null ? null : (int) $adjustment->reverses_adjustment_id,
            'reversal_id' => $adjustment->reversal?->id === null ? null : (int) $adjustment->reversal->id,
            'status' => $status,
            'status_label' => ucfirst($status),
            'can_reverse' => $status === 'active' && (int) ($snapshot?->credit_year ?? 0) === $this->today()->year,
        ];
    }

    private function employeeDisplayName(?EmployeeModel $employee): string
    {
        if (! $employee) {
            return '';
        }

        $lastName = trim((string) $employee->lname);
        $givenNames = collect([$employee->fname, $employee->mname])
            ->map(static fn ($value): string => trim((string) $value))
            ->filter()
            ->implode(' ');

        return $lastName !== ''
            ? trim($lastName . ($givenNames !== '' ? ', '.$givenNames : ''))
            : $givenNames;
    }

    private function decimal(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $absolute = abs($units);

        return sprintf('%s%d.%03d', $sign, intdiv($absolute, 1000), $absolute % 1000);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }
}
