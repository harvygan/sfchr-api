<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ComBranch;
use App\Models\DepartmentModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared, read-only options and query predicates for back-office list filters.
 *
 * Branch and Department are employee attributes in this application.  A
 * Department master record may have a legacy/empty combanch value, so this
 * helper intentionally never treats comoffice.combranch as membership data.
 */
final class OrganizationFilterOptions
{
    public static function viewData(): array
    {
        return [
            'branches' => ComBranch::query()->select('id', 'name')->orderBy('name')->get(),
            'departments' => DepartmentModel::query()->select('id', 'name')->orderBy('name')->get(),
        ];
    }

    public static function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:combranch,id'],
            'department_id' => ['nullable', 'integer', 'exists:comoffice,id'],
        ];
    }

    /**
     * Apply independent employee predicates to a relation-backed query.
     */
    public static function applyToEmployeeRelation(Builder $query, array $filters, string $relation = 'employee'): Builder
    {
        $branchId = self::nullableInteger($filters['branch_id'] ?? null);
        $departmentId = self::nullableInteger($filters['department_id'] ?? null);

        if ($branchId === null && $departmentId === null) {
            return $query;
        }

        return $query->whereHas($relation, function (Builder $employeeQuery) use ($branchId, $departmentId): void {
            if ($branchId !== null) {
                $employeeQuery->where('branch', $branchId);
            }

            if ($departmentId !== null) {
                $employeeQuery->where('dept', $departmentId);
            }
        });
    }

    public static function nullableInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
