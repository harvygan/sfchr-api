<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    protected $fillable = [
        'name',
        'guard_name',
        'is_employee_role',
    ];

    protected function casts(): array
    {
        return [
            'is_employee_role' => 'boolean',
        ];
    }

    public function scopeEmployeeContext(Builder $query): Builder
    {
        return $query->where('is_employee_role', true);
    }

    public function scopeBackOfficeContext(Builder $query): Builder
    {
        return $query->where('is_employee_role', false);
    }

    public function isEmployeeContext(): bool
    {
        $this->assertContextResolved();

        return $this->getAttribute('is_employee_role') === true
            || $this->getAttribute('is_employee_role') === 1
            || $this->getAttribute('is_employee_role') === '1';
    }

    public function isBackOfficeContext(): bool
    {
        return ! $this->isEmployeeContext();
    }

    public function hasResolvedContext(): bool
    {
        if (! array_key_exists('is_employee_role', $this->getAttributes())) {
            return false;
        }

        return in_array($this->getAttributes()['is_employee_role'], [0, 1, '0', '1', false, true], true);
    }

    public function assertContextResolved(): void
    {
        if (! $this->hasResolvedContext()) {
            throw new RuntimeException('Role context is unresolved.');
        }
    }

    public function allowedPermissionContexts(): array
    {
        return $this->isEmployeeContext()
            ? [Permission::CONTEXT_EMPLOYEE, Permission::CONTEXT_SHARED]
            : [Permission::CONTEXT_ADMIN, Permission::CONTEXT_SHARED];
    }
}
