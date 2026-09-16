<?php

namespace Database\Seeders;

use App\Models\Permission;
use Database\Seeders\Concerns\ResolvesContextualRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

class FeaturePermissionSeeder extends Seeder
{
    use ResolvesContextualRoles;

    public function run(): void
    {
        if (! Schema::hasColumn('roles', 'is_employee_role') || ! Schema::hasColumn('permissions', 'permission_context')) {
            throw new RuntimeException('Stage 1 authorization context schema is required before seeding roles and permissions.');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'web';

        $permissions = [
            [
                'name' => 'view events',
                'fname' => 'Events',
                'group' => 'setup',
                'sub_group' => 'Page',
                'sub_name' => 'Events',
            ],
            [
                'name' => 'create events',
                'fname' => 'Create Events',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Events',
            ],
            [
                'name' => 'update events',
                'fname' => 'Update Events',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Events',
            ],
            [
                'name' => 'delete events',
                'fname' => 'Delete Events',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Events',
            ],
            [
                'name' => 'view company issued items',
                'fname' => 'Company Issued Items',
                'group' => 'setup',
                'sub_group' => 'Page',
                'sub_name' => 'Company Issued Items',
            ],
            [
                'name' => 'create company issued items',
                'fname' => 'Create Company Issued Items',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Company Issued Items',
            ],
            [
                'name' => 'update company issued items',
                'fname' => 'Update Company Issued Items',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Company Issued Items',
            ],
            [
                'name' => 'delete company issued items',
                'fname' => 'Delete Company Issued Items',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Company Issued Items',
            ],
            [
                'name' => 'view memos',
                'fname' => 'Memos',
                'group' => 'setup',
                'sub_group' => 'Page',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'create memos',
                'fname' => 'Create Memos',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'decide memos',
                'fname' => 'Memo Decision',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'delete memos',
                'fname' => 'Delete Memos',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'view announcements',
                'fname' => 'Announcements',
                'group' => 'setup',
                'sub_group' => 'Page',
                'sub_name' => 'Announcements',
            ],
            [
                'name' => 'create announcements',
                'fname' => 'Create Announcements',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Announcements',
            ],
            [
                'name' => 'update announcements',
                'fname' => 'Update Announcements',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Announcements',
            ],
            [
                'name' => 'delete announcements',
                'fname' => 'Delete Announcements',
                'group' => 'setup',
                'sub_group' => 'Permission',
                'sub_name' => 'Announcements',
            ],
            [
                'name' => 'transaction company issued items',
                'fname' => 'Issued Items',
                'group' => 'transaction',
                'sub_group' => 'Page',
                'sub_name' => 'Issued Items',
            ],
            [
                'name' => 'create company issued items transaction',
                'fname' => 'Create Issued Items Transaction',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'sub_name' => 'Issued Items',
            ],
            [
                'name' => 'update company issued items transaction',
                'fname' => 'Update Issued Items Transaction',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'sub_name' => 'Issued Items',
            ],
            [
                'name' => 'delete company issued items transaction',
                'fname' => 'Delete Issued Items Transaction',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'sub_name' => 'Issued Items',
            ],
            [
                'name' => 'report company issued items',
                'fname' => 'Issued Items',
                'group' => 'reports',
                'sub_group' => 'Page',
                'sub_name' => 'Issued Items',
            ],
            [
                'name' => 'memos',
                'fname' => 'Memos',
                'group' => 'memos',
                'sub_group' => 'Header',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'view employee memos',
                'fname' => 'Memos',
                'group' => 'memos',
                'sub_group' => 'Page',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'respond employee memos',
                'fname' => 'Respond Memo',
                'group' => 'memos',
                'sub_group' => 'Permission',
                'sub_name' => 'Memos',
            ],
            [
                'name' => 'announcements',
                'fname' => 'Announcements',
                'group' => 'announcements',
                'sub_group' => 'Header',
                'sub_name' => 'Announcements',
            ],
            [
                'name' => 'view employee announcements',
                'fname' => 'Announcements',
                'group' => 'announcements',
                'sub_group' => 'Page',
                'sub_name' => 'Announcements',
            ],
            [
                'name' => 'issued items',
                'fname' => 'Issued Items',
                'group' => 'issued-items',
                'sub_group' => 'Header',
                'sub_name' => 'Issued Items',
            ],
            [
                'name' => 'view employee issued items',
                'fname' => 'Issued Items',
                'group' => 'issued-items',
                'sub_group' => 'Page',
                'sub_name' => 'Issued Items',
            ],
        ];

        foreach ($permissions as $attributes) {
            Permission::updateOrCreate(
                [
                    'name' => $attributes['name'],
                    'guard_name' => $guard,
                ],
                [
                    'fname' => $attributes['fname'],
                    'group' => $attributes['group'],
                    'sub_group' => $attributes['sub_group'],
                    'sub_name' => $attributes['sub_name'],
                    'permission_context' => in_array($attributes['name'], PermissionContextSeeder::SHARED_PERMISSIONS, true)
                        ? Permission::CONTEXT_SHARED
                        : (in_array($attributes['name'], PermissionContextSeeder::EMPLOYEE_PERMISSIONS, true)
                            ? Permission::CONTEXT_EMPLOYEE
                            : Permission::CONTEXT_ADMIN),
                ]
            );
        }

        $adminPermissions = collect($permissions)
            ->pluck('name')
            ->reject(fn (string $name) => str_starts_with($name, 'view employee ') || str_ends_with($name, 'employee memos') || in_array($name, ['memos', 'announcements', 'issued items'], true))
            ->values()
            ->all();

        foreach (['admin', 'administrator'] as $roleName) {
            $role = $this->resolveAuthoritativeRole($roleName, false, $guard);
            $role->givePermissionTo($adminPermissions);
        }

        $employeeRole = $this->resolveConfiguredEmployeeRole(
            (string) config('authorization.default_employee_role', 'employee'),
            $guard
        );
        $employeeRole->givePermissionTo([
            'memos',
            'view employee memos',
            'respond employee memos',
            'announcements',
            'view employee announcements',
            'issued items',
            'view employee issued items',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
