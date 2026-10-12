<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeaveFundingProposalService
{
    public function __construct(
        private readonly LeaveCreditBalanceService $balanceService,
        private readonly LeaveWorkdayCalculator $workdayCalculator,
    ) {
    }

    /** @return array<string, mixed> */
    public function buildProposal(
        EmployeeModel $employee,
        string $leaveType,
        string $from,
        string $to,
        string $filingDate,
        ?int $leaveId = null,
        string $durationType = LeaveDurationService::WHOLE_DAY,
    ): array {
        $workdays = $this->workdayCalculator->calculate($employee, $from, $to, $durationType);
        $balance = $this->balanceService->calculate(
            $employee,
            (int) date('Y', strtotime($filingDate)),
            $filingDate,
            $leaveId,
        );

        $funding = $this->defaultFunding($leaveType, $workdays['number_of_working_days'], $balance);

        return [
            'workdays' => $workdays,
            'number_of_working_days' => $workdays['number_of_working_days'],
            'balance' => $balance,
            'funding' => $funding,
            'version' => $this->latestVersion($leaveId),
        ];
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $balance @return array<string, mixed> */
    public function validateRequestedFunding(
        string $leaveType,
        float $numberOfWorkingDays,
        array $input,
        array $balance,
    ): array {
        $nwd = $this->units($numberOfWorkingDays);
        if ($nwd < 0) {
            throw new \DomainException('Number of Working Days cannot be negative.');
        }

        $default = $this->defaultFunding($leaveType, $this->fromUnits($nwd), $balance);
        // Source allocation is deliberately server-authoritative. The legacy
        // request keys are still accepted by the transport layer so stale
        // clients do not break, but their values cannot select a bucket or
        // force an unnecessary unpaid portion.
        $values = [
            'vl' => $this->units($default['vl']),
            'sl' => $this->units($default['sl']),
            'sil' => $this->units($default['sil']),
            'unpaid' => $this->units($default['unpaid']),
            'other' => $this->units($default['other']),
        ];

        $legacyFundingKeys = ['requested_vl', 'requested_sl', 'requested_sil', 'requested_unpaid', 'requested_other', 'apply_vl', 'apply_sl', 'apply_sil'];
        $hasLegacyFundingInput = collect($legacyFundingKeys)
            ->contains(fn (string $key): bool => array_key_exists($key, $input) && trim((string) $input[$key]) !== '');
        if ($hasLegacyFundingInput) {
            $submitted = [
                'vl' => $this->units($input['requested_vl'] ?? $input['apply_vl'] ?? 0),
                'sl' => $this->units($input['requested_sl'] ?? $input['apply_sl'] ?? 0),
                'sil' => $this->units($input['requested_sil'] ?? $input['apply_sil'] ?? 0),
                'unpaid' => $this->units($input['requested_unpaid'] ?? 0),
                'other' => $this->units($input['requested_other'] ?? 0),
            ];
            if ($submitted !== $values) {
                throw new \DomainException('Leave credit sources and unpaid portions are allocated automatically from the pooled balance.');
            }
        }

        if (array_key_exists('apply_total', $input) && trim((string) $input['apply_total']) !== ''
            && $this->units($input['apply_total']) !== $nwd) {
            throw new \DomainException('Requested funding total must equal the authoritative Number of Working Days.');
        }

        foreach ($values as $key => $value) {
            if ($value < 0) {
                throw new \DomainException('Leave funding amounts cannot be negative.');
            }
        }

        if (array_sum($values) !== $nwd) {
            throw new \DomainException('Requested Leave funding must equal the authoritative Number of Working Days.');
        }

        $available = [
            'vl' => $this->units($balance['display_available_vl'] ?? 0),
            'sl' => $this->units($balance['display_available_sl'] ?? 0),
            'sil' => $this->units($balance['display_available_sil'] ?? 0),
        ];
        foreach ($available as $bucket => $limit) {
            if ($values[$bucket] > $limit) {
                throw new \DomainException(sprintf('Requested %s exceeds the available balance.', strtoupper($bucket)));
            }
        }

        if ($values['sil'] > 0 && (! ($balance['is_sil_aware'] ?? false) || ! ($balance['configured'] ?? false))) {
            throw new \DomainException('SIL funding is unavailable for the selected leave-credit year.');
        }

        return [
            'vl' => $this->fromUnits($values['vl']),
            'sl' => $this->fromUnits($values['sl']),
            'sil' => $this->fromUnits($values['sil']),
            'unpaid' => $this->fromUnits($values['unpaid']),
            'other' => $this->fromUnits($values['other']),
            'paid_total' => $this->fromUnits($values['vl'] + $values['sl'] + $values['sil']),
            'total' => $this->fromUnits($nwd),
            'bucket' => $this->singleBucket($values),
            'lines' => $this->lines($values),
        ];
    }

    /** @param array<string, mixed> $funding */
    public function replaceRequested(LeaveFile $leave, array $funding, ?int $actorUserId = null, ?int $actorEmployeeId = null): void
    {
        if (! $this->hasSchema()) {
            return;
        }

        $previous = DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $leave->id)
            ->where('stage', 'requested')
            ->where('status', 'active')
            ->orderByDesc('version')
            ->first();
        if ($previous) {
            DB::table('leave_request_funding_allocations')
                ->where('leavefile_id', $leave->id)
                ->where('stage', 'requested')
                ->where('status', 'active')
                ->update(['status' => 'superseded', 'updated_at' => now()]);
        }

        $version = ((int) ($previous?->version ?? 0)) + 1;
        $this->insertLines($leave, 'requested', $version, $funding, $actorUserId, $actorEmployeeId, null);
    }

    /** @param array<string, mixed> $funding */
    public function finalize(LeaveFile $leave, array $funding, ?int $actorUserId = null, ?int $actorEmployeeId = null, ?string $reason = null): void
    {
        if (! $this->hasSchema()) {
            return;
        }

        DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $leave->id)
            ->where('stage', 'requested')
            ->where('status', 'active')
            ->update(['status' => 'superseded', 'updated_at' => now()]);

        $version = ((int) DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $leave->id)
            ->where('stage', 'final')
            ->max('version')) + 1;
        $this->insertLines($leave, 'final', $version, $funding, $actorUserId, $actorEmployeeId, $reason);
    }

    /** @return array<string, mixed> */
    public function summary(int $leaveId): array
    {
        if (! $this->hasSchema()) {
            return ['requested' => [], 'final' => [], 'requested_version' => 0, 'final_version' => 0];
        }

        $rows = DB::table('leave_request_funding_allocations')
            ->where('leavefile_id', $leaveId)
            ->orderBy('stage')
            ->orderBy('version')
            ->orderBy('id')
            ->get();
        $active = $rows->where('status', 'active');

        return [
            'requested' => $rows->where('stage', 'requested')->values()->all(),
            'final' => $rows->where('stage', 'final')->values()->all(),
            'requested_active' => $active->where('stage', 'requested')->values()->all(),
            'final_active' => $active->where('stage', 'final')->values()->all(),
            'requested_version' => (int) $rows->where('stage', 'requested')->max('version'),
            'final_version' => (int) $rows->where('stage', 'final')->max('version'),
        ];
    }

    /** @return array<string,mixed> */
    public function displaySummary(LeaveFile $leave, ?array $summary = null): array
    {
        $summary ??= $this->summary((int) $leave->id);
        $requestedRows = $summary['requested_active'] ?? [];
        if ($requestedRows === []) {
            $latestRequestedVersion = (int) ($summary['requested_version'] ?? 0);
            $requestedRows = collect($summary['requested'] ?? [])
                ->filter(fn ($row): bool => (int) ($row->version ?? 0) === $latestRequestedVersion)
                ->values()
                ->all();
        }
        $finalRows = $summary['final_active'] ?? [];

        $requested = $requestedRows !== []
            ? $this->totalsFromRows($requestedRows)
            : $this->legacyRequestedTotals($leave);
        $final = $finalRows !== []
            ? $this->totalsFromRows($finalRows)
            : ((int) ($leave->hrrev ?? 0) === 1 ? $this->legacyFinalTotals($leave) : null);

        return [
            'requested' => $requested,
            'final' => $final,
            'requested_source' => $requestedRows !== [] ? 'normalized' : 'legacy',
            'final_source' => $finalRows !== [] ? 'normalized' : ($final !== null ? 'legacy' : null),
            'funding_reason' => collect($finalRows)->sortByDesc('version')->first()?->reason,
        ];
    }

    /**
     * Return the approval-window fingerprint for the current authority and
     * balance semantics. The browser posts this value with approval so a
     * policy/authority/reservation change cannot be silently approved from a
     * stale modal.
     *
     * @param array<string, mixed> $balance
     */
    public function approvalFingerprint(LeaveFile $leave, array $balance, int $requestedVersion): string
    {
        $material = [
            'fingerprint_version' => 1,
            'leave_id' => (int) $leave->id,
            'employee_id' => (int) $leave->emid,
            'credit_year' => $leave->filingdate ? (int) date('Y', strtotime((string) $leave->filingdate)) : null,
            'number_of_working_days' => $this->units($leave->noworkday),
            'requested_version' => $requestedVersion,
            'balance' => [],
        ];

        foreach ([
            'configured',
            'integrity_error',
            'authority_state',
            'authority_revision',
            'authority_revision_id',
            'policy_id',
            'policy_revision_id',
            'snapshot_id',
            'current_revision',
            'is_sil_aware',
            'display_available_vl',
            'display_available_sl',
            'display_available_sil',
            'available_vl_units',
            'available_sl_units',
            'available_sil_units',
            'available_to_file_units',
            'reserved_vl_units',
            'reserved_sl_units',
            'reserved_sil_units',
            'reserved_total_units',
            'consumed_total_units',
            'funded_total_units',
            'unfunded_total_units',
            'earned_total_units',
        ] as $key) {
            $material['balance'][$key] = $balance[$key] ?? null;
        }

        return hash(
            'sha256',
            json_encode($material, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        );
    }

    /** @return array<string,float> */
    private function totalsFromRows(iterable $rows): array
    {
        $totals = ['vl' => 0.0, 'sl' => 0.0, 'sil' => 0.0, 'unpaid' => 0.0, 'other' => 0.0];
        foreach ($rows as $row) {
            $key = ($row->funding_kind ?? null) === 'leave_credit'
                ? strtolower((string) ($row->bucket ?? ''))
                : (string) ($row->funding_kind ?? '');
            if (array_key_exists($key, $totals)) {
                $totals[$key] += (float) ($row->days ?? 0);
            }
        }

        return $this->withPaidTotal($totals);
    }

    /** @return array<string,float> */
    private function legacyRequestedTotals(LeaveFile $leave): array
    {
        $vl = (float) ($leave->vlnoday ?? 0);
        $sl = (float) ($leave->slnoday ?? 0);
        $sil = (float) ($leave->silnoday ?? 0);
        $paid = $vl + $sl + $sil;

        return $this->withPaidTotal([
            'vl' => $vl,
            'sl' => $sl,
            'sil' => $sil,
            'unpaid' => max(0.0, (float) ($leave->leavenoday ?? $leave->noworkday ?? 0) - $paid),
            'other' => 0.0,
        ]);
    }

    /** @return array<string,float> */
    private function legacyFinalTotals(LeaveFile $leave): array
    {
        $totals = [
            'vl' => (float) ($leave->vlnoday ?? 0),
            'sl' => (float) ($leave->slnoday ?? 0),
            'sil' => (float) ($leave->silnoday ?? 0),
            'unpaid' => (float) ($leave->appwpay ?? 0),
            'other' => (float) ($leave->appother ?? 0),
        ];

        return $this->withPaidTotal($totals, (float) ($leave->appday ?? null));
    }

    /** @param array<string,float> $totals @return array<string,float> */
    private function withPaidTotal(array $totals, ?float $explicitPaid = null): array
    {
        $totals['paid_total'] = $explicitPaid ?? ($totals['vl'] + $totals['sl'] + $totals['sil']);
        $totals['total'] = $totals['paid_total'] + $totals['unpaid'] + $totals['other'];

        return $totals;
    }

    public function hasSchema(): bool
    {
        return Schema::hasTable('leave_request_funding_allocations');
    }

    private function canonicalBucket(string $leaveType, array $balance): ?string
    {
        return $this->balanceService->bucketForFilingType($leaveType, $balance);
    }

    /** @return array<string, float> */
    private function defaultFunding(string $leaveType, float $nwd, array $balance): array
    {
        $remaining = $this->units($nwd);
        $values = ['vl' => 0.0, 'sl' => 0.0, 'sil' => 0.0, 'unpaid' => 0.0, 'other' => 0.0];

        foreach ($this->automaticFundingOrder($leaveType, $balance) as $bucket) {
            if ($remaining <= 0) {
                break;
            }

            $available = max(0, $this->units($balance['display_available_'.$bucket] ?? 0));
            $portion = min($remaining, $available);
            $values[$bucket] = $this->fromUnits($portion);
            $remaining -= $portion;
        }

        $values['unpaid'] = $this->fromUnits($remaining);
        $values['paid_total'] = $this->fromUnits(
            $this->units($values['vl'])
            + $this->units($values['sl'])
            + $this->units($values['sil'])
        );
        $values['total'] = $this->fromUnits($this->units($nwd));

        return $values;
    }

    /**
     * Return the canonical automatic source order for a filing.
     *
     * The leave type's normal bucket is always preferred when one exists.
     * Remaining eligible buckets are fallback sources. Leave types without a
     * dedicated bucket (for example Maternity/Paternity and Others) enter the
     * same pooled order directly; they are not unpaid merely because they do
     * not have a preferred ledger.
     *
     * @return list<string>
     */
    private function automaticFundingOrder(string $leaveType, array $balance): array
    {
        $preferred = $this->canonicalBucket($leaveType, $balance);
        if (! ($balance['configured'] ?? false) || ($balance['integrity_error'] ?? false)) {
            return [];
        }

        $eligible = ['vl', 'sl'];
        if (($balance['is_sil_aware'] ?? false) && ($balance['configured'] ?? false)) {
            $eligible[] = 'sil';
        }

        $order = $preferred === null ? [] : [$preferred];
        foreach ($eligible as $bucket) {
            if (! in_array($bucket, $order, true)) {
                $order[] = $bucket;
            }
        }

        return $order;
    }

    /** @param array<string, int> $values */
    private function singleBucket(array $values): ?string
    {
        $positive = array_values(array_filter(['vl', 'sl', 'sil'], fn (string $key): bool => ($values[$key] ?? 0) > 0));
        return count($positive) === 1 ? $positive[0] : null;
    }

    /** @param array<string, int> $values @return array<int, array<string, mixed>> */
    private function lines(array $values): array
    {
        $lines = [];
        foreach ([
            'vl' => ['funding_kind' => 'leave_credit', 'bucket' => 'vl'],
            'sl' => ['funding_kind' => 'leave_credit', 'bucket' => 'sl'],
            'sil' => ['funding_kind' => 'leave_credit', 'bucket' => 'sil'],
            'unpaid' => ['funding_kind' => 'unpaid', 'bucket' => null],
            'other' => ['funding_kind' => 'other', 'bucket' => null],
        ] as $key => $definition) {
            if (($values[$key] ?? 0) > 0) {
                $lines[] = $definition + ['bucket_key' => $key, 'days' => $this->fromUnits($values[$key])];
            }
        }

        return $lines;
    }

    private function insertLines(LeaveFile $leave, string $stage, int $version, array $funding, ?int $actorUserId, ?int $actorEmployeeId, ?string $reason): void
    {
        $now = now();
        foreach ($funding['lines'] ?? [] as $line) {
            DB::table('leave_request_funding_allocations')->insert([
                'leavefile_id' => $leave->id,
                'stage' => $stage,
                'version' => $version,
                'funding_kind' => $line['funding_kind'],
                'bucket' => $line['bucket'],
                'bucket_key' => $line['bucket_key'],
                'days' => $line['days'],
                'actor_user_id' => $actorUserId,
                'actor_employee_id' => $actorEmployeeId,
                'reason' => $reason,
                'status' => 'active',
                'idempotency_key' => hash('sha256', implode('|', [$leave->id, $stage, $version, $line['bucket_key']])),
                'finalized_at' => $stage === 'final' ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function latestVersion(?int $leaveId): int
    {
        if (! $leaveId || ! $this->hasSchema()) {
            return 0;
        }

        return (int) DB::table('leave_request_funding_allocations')->where('leavefile_id', $leaveId)->max('version');
    }

    private function units(mixed $value): int
    {
        $normalized = number_format((float) ($value ?? 0), 3, '.', '');
        return (int) round(((float) $normalized) * 1000, 0, PHP_ROUND_HALF_UP);
    }

    private function fromUnits(int $units): float
    {
        return round($units / 1000, 3);
    }
}
