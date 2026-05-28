<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        $permissions = [
            [
                'name' => 'transaction retention requests view',
                'fname' => 'Retention Requests',
                'sub_name' => 'Retention Requests',
                'group' => 'transaction',
                'sub_group' => 'Page',
                'guard_name' => 'web',
            ],
            [
                'name' => 'transaction retention requests create',
                'fname' => 'Create Retention Request',
                'sub_name' => 'Retention Requests',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'transaction retention requests cancel',
                'fname' => 'Cancel Retention Request',
                'sub_name' => 'Retention Requests',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'employee retention approvals view',
                'fname' => 'Retention Approval',
                'sub_name' => 'Retention Approval',
                'group' => 'retention',
                'sub_group' => 'Page',
                'guard_name' => 'web',
            ],
            [
                'name' => 'employee retention approvals approve',
                'fname' => 'Approve Retention Authorization',
                'sub_name' => 'Retention Approval',
                'group' => 'retention',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'employee retention approvals reject',
                'fname' => 'Reject Retention Authorization',
                'sub_name' => 'Retention Approval',
                'group' => 'retention',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'report retention print',
                'fname' => 'Print Retention ATD',
                'sub_name' => 'Retention Savings',
                'group' => 'reports',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'report retention print settings manage',
                'fname' => 'Manage Retention Print Settings',
                'sub_name' => 'Retention Savings',
                'group' => 'reports',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
        ];

        foreach ($permissions as $permission) {
            $query = DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', $permission['guard_name']);

            if ($query->exists()) {
                $query->update(array_merge($permission, [
                    'updated_at' => $now,
                ]));

                continue;
            }

            DB::table('permissions')->insert(array_merge($permission, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }

        Cache::forget('spatie.permission.cache');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('name', [
                'transaction retention requests view',
                'transaction retention requests create',
                'transaction retention requests cancel',
                'employee retention approvals view',
                'employee retention approvals approve',
                'employee retention approvals reject',
                'report retention print',
                'report retention print settings manage',
            ])
            ->where('guard_name', 'web')
            ->delete();

        Cache::forget('spatie.permission.cache');
    }
};
