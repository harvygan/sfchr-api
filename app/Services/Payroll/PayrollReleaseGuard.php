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

        $payrollIdentityColumn = null;
        if (Schema::hasTable('payrelease')) {
            $payrollIdentityColumn = Schema::hasColumn('payrelease', 'id')
                ? 'id'
                : (Schema::hasColumn('payrelease', 'payid') ? 'payid' : null);
        }

        $query = DB::table('leave_credit_payroll_impacts as impact')
            ->where('impact.employee_id', $employeeId)
            ->where('impact.status', 'draft_stale');

        if (Schema::hasTable('payrelease') && ! empty($filters)) {
            $query->where(function ($scope) use ($filters, $payrollIdentityColumn): void {
                $scope->whereNull('impact.payroll_id')
                    ->orWhereExists(function ($payroll) use ($filters, $payrollIdentityColumn): void {
                        $payroll->selectRaw('1')
                            ->from('payrelease as pr')
                            ->whereColumn('pr.emid', 'impact.employee_id')
                            ->where('pr.lmnth', $filters['month'] ?? -1)
                            ->where('pr.lyr', $filters['year'] ?? -1)
                            ->where('pr.payprd', $filters['cutoff'] ?? -1);

                        // Newer schemas store the payroll row's surrogate id;
                        // legacy schemas use payid. Reconciliation writes the
                        // same canonical identity, so match it when available.
                        if ($payrollIdentityColumn !== null) {
                            $payroll->whereColumn('pr.'.$payrollIdentityColumn, 'impact.payroll_id');
                        }
                    });
            });
        }

        if ($query->exists()) {
            throw new \LogicException('Payroll release is blocked: leave-credit reconciliation changed this draft payroll. Regenerate or review the payroll correction impact first.');
        }
    }

    /**
     * Preserve the reconciliation audit trail while closing stale impacts for
     * draft payroll rows that canonical generation has replaced successfully.
     *
     * @param iterable<int|string> $payrollIds
     */
    public function supersedeDraftLeaveCreditImpacts(iterable $payrollIds): int
    {
        if (! Schema::hasTable('leave_credit_payroll_impacts')) {
            return 0;
        }

        $ids = collect($payrollIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return 0;
        }

        return DB::table('leave_credit_payroll_impacts')
            ->whereIn('payroll_id', $ids)
            ->where('status', 'draft_stale')
            ->update([
                'status' => 'superseded',
                'updated_at' => now(),
            ]);
    }
}
