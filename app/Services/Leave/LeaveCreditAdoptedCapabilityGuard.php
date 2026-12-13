<?php

declare(strict_types=1);

namespace App\Services\Leave;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Later-package write paths must not silently use legacy funding or payment rules. */
final class LeaveCreditAdoptedCapabilityGuard
{
    public function isAdopted(int $employeeId, int $year): bool
    {
        return Schema::hasTable('leave_credit_entitlement_authorities')
            && DB::table('leave_credit_entitlement_authorities')->where('employee_id', $employeeId)
                ->where('credit_year', $year)->where('state', 'operational')->whereNotNull('adoption_id')->exists();
    }

    public function assertLegacyWorkflowAvailable(int $employeeId, int $year, string $workflow): void
    {
        if ($this->isAdopted($employeeId, $year)) {
            throw new \DomainException($workflow.' is awaiting its adopted-policy integration. Recorded credits remain available for review.');
        }
    }
}
