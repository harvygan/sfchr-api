<?php

namespace App\Services\Payroll;

use App\Exceptions\ReleasedPayrollLockedException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PayrollReleaseGuard
{
    public function assertDraft(iterable $payrollRows, string $operation): void
    {
        $releasedEmployeeIds = [];

        foreach ($payrollRows as $row) {
            if ((int) ($row->payrel ?? 0) !== 1) {
                continue;
            }

            $releasedEmployeeIds[(string) ($row->emid ?? 'unknown')] = true;
        }

        if ($releasedEmployeeIds !== []) {
            throw ReleasedPayrollLockedException::forOperation($operation, count($releasedEmployeeIds));
        }
    }

    /** @param array<string, mixed> $filters */
    public function assertNoStaleLeaveCreditImpacts(int $employeeId, array $filters = []): void
    {
        if (! Schema::hasTable('leave_credit_payroll_impacts')) {
            return;
        }

        $query = DB::table('leave_credit_payroll_impacts as impact')
            ->where('impact.employee_id', $employeeId)
            ->where('impact.status', 'draft_stale');

        if (Schema::hasTable('payrelease') && ! empty($filters)) {
            // Newer installations use a unique `id`; the deployed legacy
            // payrelease table uses `payid`, which is a component/reference
            // value and is not unique across employees or payroll periods.
            // Never issue a query against `pr.id` unless that column exists.
            $payrollIdentityColumn = $this->payrollIdentityColumn();

            if ($payrollIdentityColumn !== null) {
                $query->where(function ($scope) use ($filters, $payrollIdentityColumn): void {
                    // A null impact reference cannot be scoped safely, so it
                    // remains a hard release stop.
                    $scope->whereNull('impact.payroll_id')
                        ->orWhereExists(function ($payroll) use ($filters, $payrollIdentityColumn): void {
                            $payroll->selectRaw('1')
                                ->from('payrelease as pr')
                                ->whereColumn("pr.{$payrollIdentityColumn}", 'impact.payroll_id')
                                // payid can repeat, so employee identity is
                                // mandatory in addition to the period scope.
                                ->whereColumn('pr.emid', 'impact.employee_id')
                                ->where('pr.lmnth', $filters['month'] ?? -1)
                                ->where('pr.lyr', $filters['year'] ?? -1)
                                ->where('pr.payprd', $filters['cutoff'] ?? -1);

                            $this->applyPayrollCoverageScope($payroll, $filters);
                        });
                });
            }
            // If neither canonical identity exists, leave the base stale
            // impact query unscoped. This fails closed instead of silently
            // allowing a financial operation with an unverifiable impact.
        }

        if ($query->exists()) {
            throw new \RuntimeException('Payroll release is blocked: leave-credit reconciliation changed this draft payroll. Regenerate or review the payroll correction impact first.');
        }
    }

    /**
     * Preserve the reconciliation audit trail while closing stale impacts for
     * draft payroll rows that canonical generation has replaced successfully.
     *
     * Structured legacy rows are matched by employee, period, and coverage
     * metadata because legacy `payid` is not a unique payroll-row identity.
     * Scalar references remain supported for newer unique-id schemas only.
     *
     * @param iterable<int|string|object|array<string, mixed>> $payrollRows
     */
    public function supersedeDraftLeaveCreditImpacts(iterable $payrollRows): int
    {
        if (! Schema::hasTable('leave_credit_payroll_impacts')) {
            return 0;
        }

        $payrollIdentityColumn = $this->payrollIdentityColumn();
        if ($payrollIdentityColumn === null) {
            return 0;
        }

        $references = [];
        foreach ($payrollRows as $row) {
            $structured = is_object($row) || is_array($row);
            $value = static function ($source, string $key): mixed {
                return is_array($source) ? ($source[$key] ?? null) : ($source->{$key} ?? null);
            };
            $payrollId = $structured ? $value($row, $payrollIdentityColumn) : $row;

            if ($payrollId === null || (! $structured && $payrollIdentityColumn !== 'id')) {
                // A bare legacy payid cannot be safely associated with an
                // employee or period after the source row has been replaced.
                continue;
            }

            $reference = [
                'payroll_id' => (int) $payrollId,
                'unscoped' => ! $structured,
            ];

            if ($structured) {
                $reference += [
                    'employee_id' => (int) ($value($row, 'emid') ?? 0),
                    'month' => (int) ($value($row, 'lmnth') ?? 0),
                    'year' => (int) ($value($row, 'lyr') ?? 0),
                    'cutoff' => (int) ($value($row, 'payprd') ?? 0),
                    'coverage_type' => strtolower(trim((string) ($value($row, 'payroll_coverage_type') ?: 'cutoff'))),
                    'coverage_from' => $value($row, 'payroll_coverage_from'),
                    'coverage_to' => $value($row, 'payroll_coverage_to'),
                ];
            }

            $references[] = $reference;
        }

        $ids = collect($references)
            ->pluck('payroll_id')
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return 0;
        }

        $impacts = DB::table('leave_credit_payroll_impacts')
            ->whereIn('payroll_id', $ids)
            ->where('status', 'draft_stale')
            ->get(['id', 'payroll_id', 'employee_id', 'metadata']);

        $matchingImpactIds = $impacts
            ->filter(function (object $impact) use ($references): bool {
                foreach ($references as $reference) {
                    if ((int) $reference['payroll_id'] !== (int) $impact->payroll_id) {
                        continue;
                    }

                    if (! empty($reference['unscoped'])) {
                        return true;
                    }

                    if ($this->impactMatchesPayrollReference($impact, $reference)) {
                        return true;
                    }
                }

                return false;
            })
            ->pluck('id')
            ->values()
            ->all();

        if ($matchingImpactIds === []) {
            return 0;
        }

        return DB::table('leave_credit_payroll_impacts')
            ->whereIn('id', $matchingImpactIds)
            ->update([
                'status' => 'superseded',
                'updated_at' => now(),
            ]);
    }

    /** @param array<string, mixed> $filters */
    private function applyPayrollCoverageScope($query, array $filters): void
    {
        if (! Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return;
        }

        $coverageType = $filters['payroll_coverage_type'] ?? 'cutoff';

        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) use ($filters): void {
                $scope->where(function ($regular): void {
                    $regular->whereNull('pr.payroll_coverage_type')
                        ->orWhere('pr.payroll_coverage_type', 'cutoff');
                });

                // Keep the same legacy custom-date compatibility used by the
                // payroll sheet when a regular cutoff is viewed with dates.
                if (
                    ! empty($filters['base_date_from'])
                    && ! empty($filters['base_date_to'])
                    && Schema::hasColumn('payrelease', 'payroll_coverage_from')
                    && Schema::hasColumn('payrelease', 'payroll_coverage_to')
                ) {
                    $scope->orWhere(function ($legacy) use ($filters): void {
                        $legacy
                            ->where('pr.payroll_coverage_type', 'custom')
                            ->where('pr.payroll_coverage_from', $filters['base_date_from'])
                            ->where('pr.payroll_coverage_to', $filters['base_date_to']);
                    });
                }
            });

            return;
        }

        $query->where('pr.payroll_coverage_type', $coverageType);

        if (! empty($filters['base_date_from']) && Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
            $query->where('pr.payroll_coverage_from', $filters['base_date_from']);
        }

        if (! empty($filters['base_date_to']) && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->where('pr.payroll_coverage_to', $filters['base_date_to']);
        }
    }

    private function payrollIdentityColumn(): ?string
    {
        return Schema::hasColumn('payrelease', 'id')
            ? 'id'
            : (Schema::hasColumn('payrelease', 'payid') ? 'payid' : null);
    }

    /** @param array<string, mixed> $reference */
    private function impactMatchesPayrollReference(object $impact, array $reference): bool
    {
        if ((int) ($impact->employee_id ?? 0) !== (int) ($reference['employee_id'] ?? 0)) {
            return false;
        }

        $metadata = json_decode((string) ($impact->metadata ?? ''), true);
        if (! is_array($metadata)
            || ! array_key_exists('month', $metadata)
            || ! array_key_exists('year', $metadata)
            || ! array_key_exists('cutoff', $metadata)
        ) {
            // Older impacts do not contain enough scope information to
            // distinguish a repeated legacy payid. Leave them stale.
            return false;
        }

        if ((int) $metadata['month'] !== (int) $reference['month']
            || (int) $metadata['year'] !== (int) $reference['year']
            || (int) $metadata['cutoff'] !== (int) $reference['cutoff']) {
            return false;
        }

        $referenceCoverage = (string) ($reference['coverage_type'] ?: 'cutoff');
        $impactCoverage = strtolower(trim((string) ($metadata['coverage_type'] ?? 'cutoff')));

        if ($referenceCoverage === 'cutoff' && $impactCoverage === 'custom') {
            return $this->sameCoverageDates($metadata, $reference);
        }

        if ($impactCoverage !== $referenceCoverage) {
            return false;
        }

        return $referenceCoverage === 'cutoff'
            || $this->sameCoverageDates($metadata, $reference);
    }

    /** @param array<string, mixed> $metadata @param array<string, mixed> $reference */
    private function sameCoverageDates(array $metadata, array $reference): bool
    {
        return (string) ($metadata['coverage_from'] ?? '') === (string) ($reference['coverage_from'] ?? '')
            && (string) ($metadata['coverage_to'] ?? '') === (string) ($reference['coverage_to'] ?? '');
    }
}
