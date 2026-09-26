<?php

namespace App\Exceptions;

use DomainException;

class ReleasedPayrollLockedException extends DomainException
{
    public static function forOperation(string $operation, int $employeeCount): self
    {
        $action = match ($operation) {
            'regenerate' => 'regenerate payroll',
            'delete' => 'delete payroll',
            default => $operation . ' payroll',
        };
        $employeeLabel = $employeeCount === 1 ? 'employee' : 'employees';

        return new self(sprintf(
            'Cannot %s for this cutoff: payroll has already been released for %d selected %s. Released payroll is locked.',
            $action,
            $employeeCount,
            $employeeLabel
        ));
    }
}
