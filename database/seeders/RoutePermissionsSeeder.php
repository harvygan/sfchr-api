<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// ✅ Use YOUR user model (you are using muser)
use App\Models\UserManagement\UserModel;

class RoutePermissionsSeeder extends Seeder
{
    public function run(): void
    {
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
                Permission::firstOrCreate([
                    'name'       => $name,
                    'guard_name' => $guard,
                ]);
            }

            // 2) Create baseline roles
            $admin = Role::firstOrCreate([
                'name'       => 'admin',
                'guard_name' => $guard,
            ]);

            $hr = Role::firstOrCreate([
                'name'       => 'hr',
                'guard_name' => $guard,
            ]);

            $viewer = Role::firstOrCreate([
                'name'       => 'viewer',
                'guard_name' => $guard,
            ]);

            // 3) Role permissions (edit as you like)
            // Admin gets everything
            $admin->syncPermissions(Permission::where('guard_name', $guard)->pluck('name')->toArray());

            // HR: setup + users + payroll view/edit (typical HR)
            $hr->syncPermissions([
                'view dashboard',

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

            /**
             * ✅ OPTIONAL: Assign admin role to a user so you never lock yourself out.
             * Put RBAC_ADMIN_USER_ID=1 in .env (use your actual muser id)
             */
            $adminUserId = env('43');
            if ($adminUserId) {
                $user = UserModel::find($adminUserId);
                if ($user) {
                    $user->syncRoles(['admin']);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}