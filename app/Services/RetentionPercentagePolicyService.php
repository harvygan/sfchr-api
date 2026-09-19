<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\RetentionPercentagePolicy;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class RetentionPercentagePolicyService
{
    /** @return array<string, mixed>|null */
    public function resolveForEmployee(EmployeeModel|int $employee): ?array
    {
        if (!Schema::hasTable('retention_percentage_policies')) {
            return null;
        }

        if (is_int($employee)) {
            $employee = EmployeeModel::query()->select(['id', 'branch', 'dept'])->find($employee);
        }

        if (!$employee) {
            return null;
        }

        $branchId = (int) ($employee->branch ?? 0) ?: null;
        $departmentId = (int) ($employee->dept ?? 0) ?: null;
        $policy = null;

        if ($branchId !== null && $departmentId !== null) {
            $policy = RetentionPercentagePolicy::query()
                ->where('scope_type', RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT)
                ->where('branch_id', $branchId)
                ->where('department_id', $departmentId)
                ->where('enabled', true)
                ->first();
        }

        $source = RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT;
        if (!$policy) {
            $policy = RetentionPercentagePolicy::query()
                ->where('scope_type', RetentionPercentagePolicy::SCOPE_FALLBACK)
                ->where('enabled', true)
                ->first();
            $source = RetentionPercentagePolicy::SCOPE_FALLBACK;
        }

        if (!$policy) {
            return null;
        }

        return [
            'policy_id' => (int) $policy->id,
            'branch_id' => $branchId,
            'department_id' => $departmentId,
            'minimum_percentage' => round((float) $policy->minimum_percentage, 4),
            'policy_source' => $source,
        ];
    }

    /** @return array<string, mixed> */
    public function snapshotFor(EmployeeModel|int $employee, float $requestedPercentage): array
    {
        $resolution = $this->resolveForEmployee($employee);
        if (!$resolution) {
            throw ValidationException::withMessages([
                'deduction_percentage' => 'Retention minimum percentage is not configured. Configure the default percentage or a Branch and Department override first.',
            ]);
        }

        $requestedPercentage = round($requestedPercentage, 4);
        if ($requestedPercentage < (float) $resolution['minimum_percentage']) {
            throw ValidationException::withMessages([
                'deduction_percentage' => sprintf(
                    'Retention percentage must be at least %s%% for this employee.',
                    number_format((float) $resolution['minimum_percentage'], 4, '.', '')
                ),
            ]);
        }

        return $resolution;
    }

    public function validateMinimum(float $percentage): float
    {
        $percentage = round($percentage, 4);
        if ($percentage <= 0 || $percentage > 100) {
            throw ValidationException::withMessages([
                'minimum_percentage' => 'Minimum percentage must be greater than zero and not more than 100%.',
            ]);
        }

        return $percentage;
    }

    public function fallback(): ?RetentionPercentagePolicy
    {
        if (!Schema::hasTable('retention_percentage_policies')) {
            return null;
        }

        return RetentionPercentagePolicy::query()
            ->where('scope_type', RetentionPercentagePolicy::SCOPE_FALLBACK)
            ->first();
    }

    public function saveFallback(float $minimumPercentage, bool $enabled = true): RetentionPercentagePolicy
    {
        $minimumPercentage = $this->validateMinimum($minimumPercentage);

        return RetentionPercentagePolicy::query()->updateOrCreate(
            ['scope_type' => RetentionPercentagePolicy::SCOPE_FALLBACK],
            [
                'scope_key' => RetentionPercentagePolicy::SCOPE_FALLBACK,
                'branch_id' => null,
                'department_id' => null,
                'minimum_percentage' => $minimumPercentage,
                'enabled' => $enabled,
            ]
        );
    }

    public function saveOverride(int $branchId, int $departmentId, float $minimumPercentage, bool $enabled = true): RetentionPercentagePolicy
    {
        if ($branchId <= 0 || $departmentId <= 0) {
            throw ValidationException::withMessages([
                'scope' => 'A Branch and Department are required for an override.',
            ]);
        }

        $minimumPercentage = $this->validateMinimum($minimumPercentage);

        return RetentionPercentagePolicy::query()->updateOrCreate(
            [
                'scope_type' => RetentionPercentagePolicy::SCOPE_BRANCH_DEPARTMENT,
                'branch_id' => $branchId,
                'department_id' => $departmentId,
            ],
            [
                'scope_key' => sprintf('branch_department:%d:%d', $branchId, $departmentId),
                'minimum_percentage' => $minimumPercentage,
                'enabled' => $enabled,
            ]
        );
    }
}
