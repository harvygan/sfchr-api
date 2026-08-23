<?php

namespace Database\Seeders\Concerns;

use App\Models\Role;
use App\Support\Authorization\LegacyRoleContextManifest;
use RuntimeException;

trait ResolvesContextualRoles
{
    protected function resolveAuthoritativeRole(string $name, bool $employeeContext, string $guard = 'web'): Role
    {
        $expected = LegacyRoleContextManifest::expectedContext($name, $guard);
        if ($expected === null || $expected !== $employeeContext) {
            throw new RuntimeException("Role {$name}[{$guard}] is not authoritative for the requested context.");
        }

        return $this->resolveExplicitRole($name, $employeeContext, $guard, true);
    }

    protected function resolveConfiguredEmployeeRole(string $name, string $guard = 'web'): Role
    {
        $expected = LegacyRoleContextManifest::expectedContext($name, $guard);
        if ($expected === false) {
            throw new RuntimeException("Configured default Employee role {$name}[{$guard}] is authoritatively Back Office.");
        }

        return $this->resolveExplicitRole($name, true, $guard, $expected === true);
    }

    protected function findExplicitRoleForPermissions(
        string $name,
        bool $employeeContext,
        string $guard = 'web'
    ): ?Role {
        $role = Role::query()->where(['name' => $name, 'guard_name' => $guard])->first();

        if ($role === null) {
            $this->command?->warn("Role {$name}[{$guard}] was not created because its context is not authoritative.");

            return null;
        }

        if (! $role->hasResolvedContext()) {
            $this->command?->warn("Role {$name}[{$guard}] remains unresolved; permission synchronization was skipped.");

            return null;
        }

        if ($role->isEmployeeContext() !== $employeeContext) {
            $expected = $employeeContext ? 'Employee' : 'Back Office';
            $actual = $role->isEmployeeContext() ? 'Employee' : 'Back Office';
            $this->command?->warn("Role {$name}[{$guard}] is {$actual}; incompatible {$expected} permission synchronization was skipped.");

            return null;
        }

        return $role;
    }

    private function resolveExplicitRole(
        string $name,
        bool $employeeContext,
        string $guard,
        bool $mayResolveExistingNull
    ): Role {
        $role = Role::query()->where(['name' => $name, 'guard_name' => $guard])->first();

        if ($role === null) {
            return Role::create([
                'name' => $name,
                'guard_name' => $guard,
                'is_employee_role' => $employeeContext,
            ]);
        }

        $storedContext = $role->getAttributes()['is_employee_role'] ?? null;
        if ($storedContext === null) {
            if (! $mayResolveExistingNull) {
                throw new RuntimeException("Existing role {$name}[{$guard}] has unresolved context and requires explicit remediation.");
            }

            $role->forceFill(['is_employee_role' => $employeeContext])->save();

            return $role->refresh();
        }

        if (! $role->hasResolvedContext()) {
            throw new RuntimeException("Role {$name}[{$guard}] has an invalid stored context. Existing context was preserved.");
        }

        if ($role->isEmployeeContext() !== $employeeContext) {
            $expected = $employeeContext ? 'Employee' : 'Back Office';
            $actual = $role->isEmployeeContext() ? 'Employee' : 'Back Office';

            throw new RuntimeException("Role {$name}[{$guard}] is {$actual}; expected {$expected}. Existing context was preserved.");
        }

        return $role;
    }
}
