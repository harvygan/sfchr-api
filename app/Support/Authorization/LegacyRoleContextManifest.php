<?php

namespace App\Support\Authorization;

final class LegacyRoleContextManifest
{
    public const GUARD = 'web';

    /** @var array<string, bool> */
    private const CONTEXTS = [
        'employee' => true,
        'admin' => false,
        'administrator' => false,
        'hr' => false,
        'viewer' => false,
    ];

    /** @return array<int, array{name: string, guard_name: string, is_employee_role: bool}> */
    public static function entries(): array
    {
        return collect(self::CONTEXTS)
            ->map(fn (bool $employee, string $name): array => [
                'name' => $name,
                'guard_name' => self::GUARD,
                'is_employee_role' => $employee,
            ])
            ->values()
            ->all();
    }

    public static function expectedContext(string $name, string $guardName): ?bool
    {
        if ($guardName !== self::GUARD || ! array_key_exists($name, self::CONTEXTS)) {
            return null;
        }

        return self::CONTEXTS[$name];
    }

    public static function isAuthoritative(string $name, string $guardName): bool
    {
        return self::expectedContext($name, $guardName) !== null;
    }
}
