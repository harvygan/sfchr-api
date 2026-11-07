<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\Concerns\ResolvesContextualRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

class RoutePermissionsSeeder extends Seeder
{
    use ResolvesContextualRoles;

    public function run(): void
    {
        if (! Schema::hasColumn('roles', 'is_employee_role') || ! Schema::hasColumn('permissions', 'permission_context')) {
            throw new RuntimeException('Stage 1 authorization context schema is required before seeding roles and permissions.');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'web';

        /**
         * ✅ These permissions are taken from the middleware used in the routes file you pasted.
         * If you add a new route with middleware('permission:xxx'), add 'xxx' here too.
         */
        $permissions = [
            // Core
            'view dashboard',

            // Setup (generic)
            'view setup',
            'edit setup',
            'view account',
            'create account',
            'update account',
            'manage account status',

            // Roles / Permissions
            'view roles',
            'create roles',
            'edit roles',
            'delete roles',
            'assign permissions',

            // Users / Roles assignment
            'view users',
            'create users',
            'edit users',
            'delete users',
            'assign roles',

            // Reports
            'view payslip',
            'download payslip',
            'report cash advance view',
            'cash advance print',
            'cash advance print settings manage',
            'report company loans view',
            'company loans print',
            'company loans print settings manage',

            'view payroll',
            'edit payroll',
            'download payroll',

            'view contribution',
            'download contribution',

            'view dtr reports',
            'download dtr reports',

            'view employee reports',
            'download employee reports',

            // Transactions - schedules
            'view schedules',
            'edit schedules',

            // Transactions - DTR
            'view dtr',
            'edit dtr',

            // Transactions - others
            'view loans',
            'edit loans',
            'transaction company loans',
            'transaction company loan approve',
            'transaction company loan reject',
            'transaction company loan additional deduction approve',
            'transaction company loan additional deduction reject',

            'view holidays',
            'edit holidays',

            // Transactions - contributions module
            'view contributions',

            // Transactions - employee
            'view employee transactions',
        ];

        DB::transaction(function () use ($permissions, $guard) {

            // 1) Create/ensure permissions
            foreach ($permissions as $name) {
                Permission::updateOrCreate([
                    'name' => $name,
                    'guard_name' => $guard,
                ], ['permission_context' => Permission::CONTEXT_ADMIN]);
            }

            // 2) Create baseline roles
            $admin = $this->resolveAuthoritativeRole('admin', false, $guard);
            $hr = $this->resolveAuthoritativeRole('hr', false, $guard);
            $viewer = $this->resolveAuthoritativeRole('viewer', false, $guard);

            // 3) Role permissions (edit as you like)
            // Admin gets everything
            $admin->syncPermissions(Permission::where('guard_name', $guard)
                ->whereIn('permission_context', [Permission::CONTEXT_ADMIN, Permission::CONTEXT_SHARED])
                ->whereNotIn('name', PermissionContextSeeder::LEAVE_CREDIT_POLICY_PERMISSIONS)
                ->pluck('name')->toArray());

            // HR: setup + users + payroll view/edit (typical HR)
            $hr->syncPermissions([
                'view dashboard',

                'transaction company loans',
                'transaction company loan approve',
                'transaction company loan reject',

                'view setup',
                'edit setup',

                'view users',
                'create users',
                'edit users',
                'delete users',
                'assign roles',

                'view roles',
                'assign permissions', // allow HR to manage role permissions (optional)

                'view payroll',
                'edit payroll',
                'download payroll',

                'view payslip',
                'download payslip',

                'view contribution',
                'download contribution',

                'view employee reports',
                'download employee reports',
            ]);

            // Viewer: read-only everywhere
            $viewer->syncPermissions([
                'view dashboard',

                'view setup',
                'view roles',
                'view users',

                'view payroll',
                'view payslip',
                'view contribution',
                'view dtr reports',
                'view employee reports',

                'view schedules',
                'view dtr',
                'view loans',
                'view holidays',
                'view contributions',
                'view employee transactions',
            ]);

        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
