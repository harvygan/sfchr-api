<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveCreditMonetization;
use App\ValueObjects\PayrollCutoff;
use App\Support\Leave\LeaveCreditDomainVersion;
use App\Support\Leave\LeaveMonetizationClassification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Owns the single annual monetization evaluation and its append-only ledger.
 * Payroll calls this service inside its existing payroll transaction; it does
 * not alter the leave filing or approval lifecycle.
 */
final class LeaveCreditMonetizationService
{
    public function __construct(
        private readonly LeaveCreditBalanceService $balances,
    ) {
    }

    /**
     * Evaluate the frozen policy at its cutoff when the selected payroll
     * coverage contains that date. A zero event is intentionally retained so a
     * repeated generation cannot create a second evaluation.
     *
     * @return Collection<int, LeaveCreditMonetization>
     */
    public function forPayroll(
        EmployeeModel $employee,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType,
        string $dateFrom,
        string $dateTo,
        ?int $actorId = null,
        ?string $payrollRunKey = null,
    ): Collection {
        return DB::transaction(fn (): Collection => $this->evaluateForPayroll(
            $employee,
            $month,
            $year,
            $cutoff,
            $coverageType,
            $dateFrom,
            $dateTo,
            $actorId,
            $payrollRunKey,
        ), 3);
    }

    /** @return Collection<int, LeaveCreditMonetization> */
    private function evaluateForPayroll(
        EmployeeModel $employee,
        int $month,
        int $year,
        int $cutoff,
        string $coverageType,
        string $dateFrom,
        string $dateTo,
        ?int $actorId,
        ?string $payrollRunKey,
    ): Collection {
        if (! $this->available()) {
            return collect();
        }

        $from = CarbonImmutable::parse($dateFrom)->startOfDay();
        $to = CarbonImmutable::parse($dateTo)->endOfDay();
        $snapshot = DB::table('leave_credit_year_snapshots')
            ->where('employee_id', (int) $employee->id)
            ->where('credit_year', $year)
            ->orderByDesc('id')
            ->first();

        if ($snapshot === null
            || (int) ($snapshot->domain_version ?? LeaveCreditDomainVersion::LEGACY) !== LeaveCreditDomainVersion::SIL_AWARE
            || (int) ($snapshot->monetization_enabled ?? 0) !== 1
            || ! LeaveMonetizationClassification::isValid($snapshot->monetization_classification ?? null)) {
            return collect();
        }

        $monthOfCutoff = (int) ($snapshot->monetization_cutoff_month ?? 0);
        $dayOfCutoff = (int) ($snapshot->monetization_cutoff_day ?? 0);
        $payrollCutoff = (int) ($snapshot->monetization_payroll_cutoff ?? 0);
        if ($monthOfCutoff < 1 || $monthOfCutoff > 12) {
            throw new RuntimeException('The frozen leave-credit monetization cutoff month is invalid.');
        }
        if (! in_array($payrollCutoff, [1, 2], true)) {
            // Frozen pre-cutoff-code snapshots remain readable. New snapshots
            // always carry the canonical payroll cutoff code.
            if (! checkdate($monthOfCutoff, $dayOfCutoff, $year)) {
                throw new RuntimeException('The frozen leave-credit monetization cutoff date is invalid.');
            }
            $cutoffDate = CarbonImmutable::create($year, $monthOfCutoff, $dayOfCutoff)->startOfDay();
        } else {
            $cutoffDate = CarbonImmutable::parse(
                (new PayrollCutoff($year, $monthOfCutoff, $payrollCutoff))->canonicalDate()
            )->startOfDay();
        }
        if ($cutoffDate->lt($from) || $cutoffDate->gt($to)) {
            return collect();
        }

        // Balance calculation acquires the established employee -> credit ->
        // snapshot lock order. Do not lock the snapshot first here, otherwise
        // concurrent payroll requests can deadlock while freezing Available.
        $employeeBalance = $this->balances->calculate($employee, $year, $cutoffDate, null, true, true);
        if (! ($employeeBalance['configured'] ?? false) || ($employeeBalance['integrity_error'] ?? false)) {
            throw new RuntimeException($employeeBalance['integrity_warnings'][0] ?? 'Leave-credit balance is not available at the monetization cutoff.');
        }
        if ((int) ($employeeBalance['snapshot_id'] ?? 0) !== (int) $snapshot->id) {
            throw new RuntimeException('The leave-credit snapshot changed while the monetization cutoff was being evaluated.');
        }

        $snapshot = DB::table('leave_credit_year_snapshots')
            ->where('id', (int) $snapshot->id)
            ->lockForUpdate()
            ->first();
        if ($snapshot === null) {
            throw new RuntimeException('The frozen leave-credit snapshot disappeared during monetization evaluation.');
        }

        $classification = (int) $snapshot->monetization_classification;
        $events = collect();
        foreach ($this->eligibleBuckets($snapshot) as $bucket) {
            $eventKey = $this->eventKey((int) $employee->id, $year, $cutoffDate, $bucket, (int) $snapshot->id);
            $existing = LeaveCreditMonetization::query()->where('event_key', $eventKey)->lockForUpdate()->first();
            if ($existing !== null) {
                $this->appendReusableEvent($events, $existing);
                continue;
            }

            $availableUnits = max(0, (int) ($employeeBalance['available_'.$bucket.'_units'] ?? 0));
            $dailySalary = round((float) ($employeeBalance['daily_salary'] ?? 0), 2);
            if ($dailySalary <= 0) {
                throw new RuntimeException('An authoritative daily salary is required before the leave-credit cutoff evaluation can be frozen.');
            }

            $value = round($this->balances->fromUnits($availableUnits) * $dailySalary, 2);
            $now = now();
            try {
                $id = DB::table('leave_credit_monetizations')->insertGetId([
                'employee_id' => (int) $employee->id,
                'snapshot_id' => (int) $snapshot->id,
                'policy_id' => (int) $snapshot->policy_id,
                'credit_year' => $year,
                'cutoff_date' => $cutoffDate->toDateString(),
                'bucket' => $bucket,
                'available_units' => $this->balances->fromUnits($availableUnits),
                'monetized_units' => $this->balances->fromUnits($availableUnits),
                'daily_salary' => $dailySalary,
                'monetized_value' => $value,
                'classification' => $classification,
                'is_taxable' => LeaveMonetizationClassification::isTaxable($classification),
                'is_contribution_bearing' => LeaveMonetizationClassification::isContributionBearing($classification),
                'payroll_month' => $month,
                'payroll_year' => $year,
                'payroll_cutoff' => $cutoff,
                'payroll_run_key' => $payrollRunKey,
                'status' => 'active',
                'source' => 'cutoff',
                'reversal_of_id' => null,
                'actor_id' => $actorId,
                'event_key' => $eventKey,
                'fingerprint' => hash('sha256', json_encode([
                    'event_key' => $eventKey,
                    'snapshot_id' => (int) $snapshot->id,
                    'available_units' => $availableUnits,
                    'monetized_units' => $availableUnits,
                    'daily_salary' => number_format($dailySalary, 2, '.', ''),
                    'value' => number_format($value, 2, '.', ''),
                    'classification' => $classification,
                ], JSON_THROW_ON_ERROR)),
                'created_at' => $now,
                'updated_at' => $now,
                ]);
            } catch (QueryException $exception) {
                // The unique event key is the database backstop when two
                // payroll workers pass the application check concurrently.
                if (! $this->isUniqueViolation($exception)) {
                    throw $exception;
                }

                $existing = LeaveCreditMonetization::query()
                    ->where('event_key', $eventKey)
                    ->lockForUpdate()
                    ->first();
                if ($existing === null) {
                    throw $exception;
                }

                $this->appendReusableEvent($events, $existing);
                continue;
            }
            $events->push(LeaveCreditMonetization::query()->findOrFail($id));
        }

        return $events;
    }

    /**
     * Append a compensating event. The original and any finalized payroll
     * linkage remain immutable.
     */
    public function reverse(int $eventId, int $actorId, string $reason = ''): LeaveCreditMonetization
    {
        if (! $this->available()) {
            throw new RuntimeException('Leave-credit monetization is not available on this schema.');
        }

        return DB::transaction(function () use ($eventId, $actorId, $reason): LeaveCreditMonetization {
            $original = LeaveCreditMonetization::query()->whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ((string) $original->status !== 'active') {
                throw new RuntimeException('Only an active original monetization event may be reversed.');
            }
            if (Schema::hasColumn('payrelease', 'leave_credit_monetization_id')) {
                $linkedPayrollRows = DB::table('payrelease')
                    ->where('leave_credit_monetization_id', $eventId)
                    ->lockForUpdate()
                    ->get(['payrel']);

                if ($linkedPayrollRows->contains(fn (object $row): bool => (int) ($row->payrel ?? 0) === 1)) {
                    throw new RuntimeException('A finalized payroll cannot be mutated by reversing its monetization event.');
                }

                if ($linkedPayrollRows->isNotEmpty()) {
                    throw new RuntimeException('Delete or regenerate the draft payroll before reversing its monetization event.');
                }
            }
            if (LeaveCreditMonetization::query()->where('reversal_of_id', $eventId)->exists()) {
                throw new RuntimeException('This monetization event already has a compensating reversal.');
            }

            $now = now();
            $eventKey = hash('sha256', 'reversal|'.$original->event_key.'|'.$original->id);
            $fingerprint = hash('sha256', json_encode([
                'event_key' => $eventKey,
                'reversal_of_id' => (int) $original->id,
                'reason' => trim($reason),
            ], JSON_THROW_ON_ERROR));
            $id = DB::table('leave_credit_monetizations')->insertGetId([
                'employee_id' => $original->employee_id,
                'snapshot_id' => $original->snapshot_id,
                'policy_id' => $original->policy_id,
                'credit_year' => $original->credit_year,
                'cutoff_date' => $original->cutoff_date,
                'bucket' => $original->bucket,
                'available_units' => 0,
                'monetized_units' => -((float) $original->monetized_units),
                'daily_salary' => $original->daily_salary,
                'monetized_value' => -((float) $original->monetized_value),
                'classification' => $original->classification,
                'is_taxable' => $original->is_taxable,
                'is_contribution_bearing' => $original->is_contribution_bearing,
                'payroll_month' => $original->payroll_month,
                'payroll_year' => $original->payroll_year,
                'payroll_cutoff' => $original->payroll_cutoff,
                'payroll_run_key' => null,
                'status' => 'reversal',
                'source' => 'reversal'.($reason !== '' ? ':'.substr(trim($reason), 0, 15) : ''),
                'reversal_of_id' => $original->id,
                'actor_id' => $actorId,
                'event_key' => $eventKey,
                'fingerprint' => $fingerprint,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return LeaveCreditMonetization::query()->findOrFail($id);
        }, 3);
    }

    /** @return Collection<int, string> */
    private function eligibleBuckets(object $snapshot): Collection
    {
        return collect(['vl', 'sl', 'sil'])->filter(fn (string $bucket): bool => (int) ($snapshot->{'monetization_eligible_'.$bucket} ?? 0) === 1)->values();
    }

    private function eventKey(int $employeeId, int $year, CarbonImmutable $cutoffDate, string $bucket, ?int $snapshotId = null): string
    {
        return hash('sha256', sprintf('%d|%d|%d|%s|%s', $employeeId, $snapshotId ?? 0, $year, $cutoffDate->toDateString(), $bucket));
    }

    /** @param Collection<int, LeaveCreditMonetization> $events */
    private function appendReusableEvent(Collection $events, LeaveCreditMonetization $existing): void
    {
        $hasReversal = LeaveCreditMonetization::query()
            ->where('reversal_of_id', $existing->getKey())
            ->exists();
        if (! $hasReversal
            && (string) $existing->status === 'active'
            && (float) $existing->monetized_units > 0) {
            $events->push($existing);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            || (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    private function available(): bool
    {
        if (! Schema::hasTable('leave_credit_monetizations')
            || ! Schema::hasTable('leave_credit_year_snapshots')) {
            return false;
        }

        foreach ([
            'employee_id', 'snapshot_id', 'policy_id', 'credit_year', 'cutoff_date',
            'bucket', 'available_units', 'monetized_units', 'daily_salary',
            'monetized_value', 'classification', 'is_taxable', 'is_contribution_bearing',
            'payroll_month', 'payroll_year', 'payroll_cutoff', 'payroll_run_key',
            'status', 'source', 'reversal_of_id', 'actor_id', 'event_key', 'fingerprint',
        ] as $column) {
            if (! Schema::hasColumn('leave_credit_monetizations', $column)) {
                return false;
            }
        }

        return collect([
            'monetization_enabled', 'monetization_cutoff_month', 'monetization_cutoff_day',
            'monetization_eligible_vl', 'monetization_eligible_sl',
            'monetization_eligible_sil', 'monetization_classification',
        ])->every(fn (string $column): bool => Schema::hasColumn('leave_credit_year_snapshots', $column));
    }
}
