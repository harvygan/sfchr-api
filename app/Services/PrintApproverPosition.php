<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;

final class PrintApproverPosition
{
    public static function label(?EmployeeModel $employee, string $fallback): string
    {
        if (! $employee) {
            return $fallback;
        }

        foreach ([$employee->position?->title, $employee->designation] as $candidate) {
            $candidate = trim((string) ($candidate ?? ''));

            if ($candidate !== '' && ! is_numeric($candidate)) {
                return mb_strtoupper($candidate);
            }
        }

        return $fallback;
    }
}
