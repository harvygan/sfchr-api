<?php

namespace App\Services\Payroll;

use App\Exceptions\ReleasedPayrollLockedException;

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
}
