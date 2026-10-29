<?php

declare(strict_types=1);

namespace App\Services\Report;

use App\Models\EmployeeModel;
use App\Services\Leave\LeaveCreditBalanceService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Report presentation adapter for the authoritative leave-credit service.
 *
 * This class adds report metadata and labels only. Balance arithmetic remains
 * inside LeaveCreditBalanceService, including its integer-thousandth rules.
 */
class LeaveCreditReportDataService
{
    public function __construct(
        private readonly LeaveCreditBalanceService $balances
    ) {
    }

    public function asOfForYear(int $year, ?CarbonInterface $today = null): ?CarbonImmutable
    {
        $today = $today instanceof CarbonInterface
            ? CarbonImmutable::instance($today)
            : CarbonImmutable::now();

        if ($year > $today->year) {
            return null;
        }

        return $year === $today->year
            ? $today
            : CarbonImmutable::create($year, 12, 31)->endOfDay();
    }

    public function asOfForMonth(int $year, int $month, ?CarbonInterface $today = null): ?CarbonImmutable
    {
        $today = $today instanceof CarbonInterface
            ? CarbonImmutable::instance($today)
            : CarbonImmutable::now();
        if ($month < 1 || $month > 12) {
            return null;
        }

        $monthDate = CarbonImmutable::create($year, $month, 1);

        if ($monthDate->greaterThan($today->startOfMonth())) {
            return null;
        }

        return $year === $today->year && $month === $today->month
            ? $today
            : $monthDate->endOfMonth()->endOfDay();
    }

    /**
     * @param iterable<object> $employees
     * @return array<int, array<string, mixed>>
     */
    public function rows(
        iterable $employees,
        int $creditYear,
        CarbonInterface|string $asOfDate,
        bool $includeReservations = true
    ): array {
        $employees = collect($employees)->values();
        if ($employees->isEmpty()) {
            return [];
        }

        // Report queries may supply query-builder rows (stdClass) rather than
        // EmployeeModel instances. The balance service needs the model's real
        // primary key and employee attributes, so hydrate those rows here
        // before calculating balances. Keep any models already supplied by
        // callers as-is, including their loaded relationships.
        $employeeIdsToLoad = $employees
            ->reject(fn ($employee) => $employee instanceof EmployeeModel)
            ->map(fn ($employee) => (int) ($employee->id ?? $employee->employee_id ?? 0))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
        $loadedEmployees = $employeeIdsToLoad->isEmpty()
            ? collect()
            : EmployeeModel::query()
                ->whereKey($employeeIdsToLoad)
                ->get()
                ->keyBy(fn (EmployeeModel $employee) => (string) $employee->getKey());

        $employees = $employees
            ->map(function ($employee) use ($loadedEmployees) {
                if ($employee instanceof EmployeeModel) {
                    return $employee;
                }

                $employeeId = (int) ($employee->id ?? $employee->employee_id ?? 0);

                return $employeeId > 0
                    ? $loadedEmployees->get((string) $employeeId)
                    : null;
            })
            ->filter(fn ($employee) => $employee instanceof EmployeeModel)
            ->values();

        if ($employees->isEmpty()) {
            return [];
        }

        $asOf = $asOfDate instanceof CarbonInterface
            ? CarbonImmutable::instance($asOfDate)
            : CarbonImmutable::parse($asOfDate);
        $balances = $this->balances->calculateMany($employees, $creditYear, $asOf, $includeReservations);

        $snapshotIds = collect($balances)
            ->pluck('snapshot_id')
            ->filter()
            ->unique()
            ->values();
        $snapshots = $snapshotIds->isEmpty()
            ? collect()
            : DB::table('leave_credit_year_snapshots')
                ->whereIn('id', $snapshotIds)
                ->get(['id', 'source', 'policy_name_snapshot', 'effectivity_basis'])
                ->keyBy('id');

        $rows = [];
        foreach ($employees as $employee) {
            $employeeId = (int) ($employee->id ?? $employee->employee_id ?? 0);
            $balance = $balances[$employeeId] ?? [
                'configured' => false,
                'integrity_error' => false,
                'credit_year' => $creditYear,
                'as_of_date' => $asOf->toDateString(),
                'integrity_warnings' => [],
            ];
            $snapshot = isset($balance['snapshot_id'])
                ? $snapshots->get((int) $balance['snapshot_id'])
                : null;
            $source = (string) ($balance['snapshot_source'] ?? $snapshot?->source ?? '');
            $policyName = $balance['policy_name_snapshot'] ?? $snapshot?->policy_name_snapshot;
            $source = $source !== '' ? $source : null;

            $rows[$employeeId] = [
                'employee_id' => $employeeId,
                'employee_no' => (string) ($employee->ecode ?? $employee->employee_code ?? $employee->dtrid ?? $employeeId),
                'employee_name' => $this->employeeName($employee),
                'branch' => $this->organizationName($employee, 'branchDetail', 'branch_name'),
                'department' => $this->organizationName($employee, 'department', 'department_name'),
                'credit_year' => $creditYear,
                'as_of_date' => $asOf->toDateString(),
                'status' => $balance['integrity_error'] ?? false
                    ? 'Integrity Error'
                    : (($balance['configured'] ?? false) ? ($balance['authority_state'] ?? 'Initialized') : 'Not Initialized'),
                'configured' => (bool) ($balance['configured'] ?? false),
                'integrity_error' => (bool) ($balance['integrity_error'] ?? false),
                'integrity_warnings' => $balance['integrity_warnings'] ?? [],
                'snapshot_source' => $source,
                'authority_state' => $balance['authority_state'] ?? null,
                'authority_revision' => $balance['authority_revision'] ?? null,
                'authority_revision_id' => $balance['authority_revision_id'] ?? null,
                'policy_id' => $balance['policy_id'] ?? null,
                'policy_revision_id' => $balance['policy_revision_id'] ?? null,
                'authority_cycle_key' => $balance['authority_cycle_key'] ?? null,
                'released_payroll_impact' => $this->releasedPayrollImpact($employeeId, $creditYear),
                'source_label' => $source === 'legacy'
                    ? 'Legacy Monthly'
                    : ($source === 'policy' ? 'Policy Snapshot' : null),
                'source_display' => $source === 'legacy'
                    ? 'Legacy Monthly'
                    : ($source === 'policy'
                        ? 'Policy Snapshot' . ($policyName ? ': ' . $policyName : '')
                        : null),
                'policy_name_snapshot' => $policyName,
                'accrual_method' => $balance['accrual_method'] ?? null,
                'domain_version' => $balance['domain_version'] ?? null,
                'is_sil_aware' => (bool) ($balance['is_sil_aware'] ?? false),
                'effectivity_basis' => $snapshot?->effectivity_basis
                    ?? ($source === 'legacy' ? 'configured_month' : null),
                'effectivity_month' => $balance['effectivity_month'] ?? null,
                'monthly_accrual_vl' => $balance['monthly_accrual_vl'] ?? null,
                'monthly_accrual_sl' => $balance['monthly_accrual_sl'] ?? null,
                'monthly_accrual_sil' => $balance['monthly_accrual_sil'] ?? null,
                'annual_grant_vl' => $balance['annual_grant_vl'] ?? null,
                'annual_grant_sl' => $balance['annual_grant_sl'] ?? null,
                'annual_grant_sil' => $balance['annual_grant_sil'] ?? null,
                'opening_vl' => $balance['opening_vl'] ?? null,
                'opening_sl' => $balance['opening_sl'] ?? null,
                'opening_sil' => $balance['opening_sil'] ?? null,
                'accrued_vl' => $balance['accrued_vl'] ?? null,
                'accrued_sl' => $balance['accrued_sl'] ?? null,
                'accrued_sil' => $balance['accrued_sil'] ?? null,
                'adjustment_vl' => $balance['adjustment_vl'] ?? null,
                'adjustment_sl' => $balance['adjustment_sl'] ?? null,
                'adjustment_sil' => $balance['adjustment_sil'] ?? null,
                'earned_vl' => $balance['earned_vl'] ?? null,
                'earned_sl' => $balance['earned_sl'] ?? null,
                'earned_sil' => $balance['earned_sil'] ?? null,
                'consumed_vl' => $balance['consumed_vl'] ?? null,
                'consumed_sl' => $balance['consumed_sl'] ?? null,
                'consumed_sil' => $balance['consumed_sil'] ?? null,
                'funded_vl' => $balance['funded_vl'] ?? null,
                'funded_sl' => $balance['funded_sl'] ?? null,
                'funded_sil' => $balance['funded_sil'] ?? null,
                'unfunded_vl' => $balance['unfunded_vl'] ?? null,
                'unfunded_sl' => $balance['unfunded_sl'] ?? null,
                'unfunded_sil' => $balance['unfunded_sil'] ?? null,
                'consumed_total' => $balance['consumed_total'] ?? null,
                'funded_total' => $balance['funded_total'] ?? null,
                'unfunded_total' => $balance['unfunded_total'] ?? null,
                'entitlement' => $balance['earned_total'] ?? null,
                'consumed' => $balance['consumed_total'] ?? null,
                'funded' => $balance['funded_total'] ?? null,
                'unfunded' => $balance['unfunded_total'] ?? null,
                'reserved' => $balance['reserved_total'] ?? null,
                'available' => $balance['available_to_file'] ?? $balance['available_total'] ?? null,
                'remaining_total' => $balance['remaining_total'] ?? null,
                'available_to_file' => $balance['available_to_file'] ?? $balance['available_total'] ?? null,
                'remaining_vl' => $balance['remaining_vl'] ?? null,
                'remaining_sl' => $balance['remaining_sl'] ?? null,
                'remaining_sil' => $balance['remaining_sil'] ?? null,
                'reserved_vl' => $balance['reserved_vl'] ?? null,
                'reserved_sl' => $balance['reserved_sl'] ?? null,
                'reserved_sil' => $balance['reserved_sil'] ?? null,
                'monetized_vl' => $balance['monetized_vl'] ?? null,
                'monetized_sl' => $balance['monetized_sl'] ?? null,
                'monetized_sil' => $balance['monetized_sil'] ?? null,
                'available_vl' => $balance['available_vl'] ?? null,
                'available_sl' => $balance['available_sl'] ?? null,
                'available_sil' => $balance['available_sil'] ?? null,
                'display_remaining_vl' => $balance['display_remaining_vl'] ?? null,
                'display_remaining_sl' => $balance['display_remaining_sl'] ?? null,
                'display_remaining_sil' => $balance['display_remaining_sil'] ?? null,
                'display_available_vl' => $balance['display_available_vl'] ?? null,
                'display_available_sl' => $balance['display_available_sl'] ?? null,
                'display_available_sil' => $balance['display_available_sil'] ?? null,
                'remaining_leave_value' => $balance['remaining_leave_value'] ?? null,
                'projected_year_entitlement' => $balance['projected_year_entitlement'] ?? null,
                'projected_year_entitlement_all_buckets' => $balance['projected_year_entitlement_all_buckets'] ?? null,
                'balance' => $balance,
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public function row(
        object $employee,
        int $creditYear,
        CarbonInterface|string $asOfDate,
        bool $includeReservations = true
    ): array {
        return $this->rows([$employee], $creditYear, $asOfDate, $includeReservations)[(int) ($employee->id ?? $employee->employee_id)];
    }

    private function employeeName(object $employee): string
    {
        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (!empty($employee->mname) ? ' ' . $employee->mname : '')
        );
    }

    private function organizationName(object $employee, string $relation, string $attribute): string
    {
        if (method_exists($employee, 'relationLoaded') && $employee->relationLoaded($relation)) {
            $related = $employee->{$relation};
            $name = $related?->name;

            if ($name !== null && trim((string) $name) !== '') {
                return (string) $name;
            }
        }

        $value = $employee->{$attribute} ?? null;

        return $value !== null && trim((string) $value) !== ''
            ? (string) $value
            : 'Unassigned';
    }

    private function releasedPayrollImpact(int $employeeId, int $creditYear): bool
    {
        if (! Schema::hasTable('leave_credit_payroll_impacts')) {
            return false;
        }

        return DB::table('leave_credit_payroll_impacts')
            ->where('employee_id', $employeeId)
            ->where('credit_year', $creditYear)
            ->where('payroll_state', 'released')
            ->where('status', 'correction_required')
            ->exists();
    }
}
