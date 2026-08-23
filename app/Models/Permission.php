<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    public const CONTEXT_ADMIN = 'admin';
    public const CONTEXT_EMPLOYEE = 'employee';
    public const CONTEXT_SHARED = 'shared';

    protected $fillable = [
        'name',
        'fname',
        'sub_group',
        'sub_name',
        'group',
        'guard_name',
        'permission_context',
    ];

    public static function validContexts(): array
    {
        return [
            self::CONTEXT_ADMIN,
            self::CONTEXT_EMPLOYEE,
            self::CONTEXT_SHARED,
        ];
    }

    public function scopeAllowedForRole(Builder $query, Role $role): Builder
    {
        return $query->whereIn('permission_context', $role->allowedPermissionContexts());
    }

    public function isCompatibleWithRole(Role $role): bool
    {
        $this->assertContextResolved();

        return in_array($this->permission_context, $role->allowedPermissionContexts(), true);
    }

    public function hasResolvedContext(): bool
    {
        return array_key_exists('permission_context', $this->getAttributes())
            && in_array($this->getAttributes()['permission_context'], self::validContexts(), true);
    }

    public function assertContextResolved(): void
    {
        if (! $this->hasResolvedContext()) {
            throw new RuntimeException('Permission context is unresolved.');
        }
    }
}
