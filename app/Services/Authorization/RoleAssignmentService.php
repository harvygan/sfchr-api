<?php

namespace App\Services\Authorization;

use App\Models\Role;
use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

class RoleAssignmentService
{
    public function __construct(
        private readonly AccountContextService $accountContext,
        private readonly AuthorizationContextReadinessService $readiness
    ) {
    }

    public function assign(UserModel $account, Role $role): UserModel
    {
        $this->readiness->ensureReady();

        $account = DB::transaction(function () use ($account, $role): UserModel {
            $locked = UserModel::query()->lockForUpdate()->findOrFail($account->getKey());
            $lockedRole = Role::query()
                ->whereKey($role->getKey())
                ->where('guard_name', 'web')
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->hasResolvedAccountContext()) {
                throw new RuntimeException('Account context is unresolved.');
            }
            $lockedRole->assertContextResolved();
            $this->accountContext->assertRoleMatchesAccount($locked, $lockedRole);
            $locked->syncRoles([$lockedRole]);

            if ($locked->roles()->count() !== 1) {
                throw new RuntimeException('Role synchronization did not result in exactly one role.');
            }

            return $locked->load('roles');
        });

        DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

        return $account;
    }

    public function assignByName(UserModel $account, string $roleName): UserModel
    {
        $role = Role::query()
            ->where('name', $roleName)
            ->where('guard_name', 'web')
            ->firstOrFail();

        return $this->assign($account, $role);
    }
}
