<?php

namespace App\Exceptions;

use DomainException;

class ReleasedPayrollLockedException extends DomainException
{
    public static function forOperation(string $operation, int $employeeCount): self
    {
        $employeeLabel = $employeeCount === 1 ? 'employee has' : 'employees have';

        return new self(sprintf(
            'Cannot %s this payroll because %d %s already released payroll rows in the selected period. Released payroll is locked.',
            $operation,
            $employeeCount,
            $employeeLabel
        ));
    }
}
