<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, array<string, string>> */
    private const PERMISSIONS = [
        ['name' => 'view leave credit policies', 'fname' => 'View Leave Credit Policies', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
        ['name' => 'manage leave credit policies', 'fname' => 'Manage Leave Credit Policies', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
        ['name' => 'assign leave credit policy', 'fname' => 'Assign Leave Credit Policy', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
        ['name' => 'initialize leave credits', 'fname' => 'Initialize Leave Credits', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
        ['name' => 'adjust leave credits', 'fname' => 'Adjust Leave Credits', 'sub_name' => 'Leave Credit Policy', 'group' => 'leave', 'sub_group' => 'Permission'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            throw new RuntimeException('Leave-credit policy permissions require the permissions table to exist.');
        }
        if (! Schema::hasColumn('permissions', 'permission_context')) {
            throw new RuntimeException('Leave-credit policy permissions require the permission_context column.');
        }

        $now = now();
        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $permission + [
                    'guard_name' => 'web',
                    'permission_context' => 'admin',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', array_column(self::PERMISSIONS, 'name'))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        foreach (['role_has_permissions', 'model_has_permissions'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->whereIn('permission_id', $ids)->exists()) {
                throw new RuntimeException('Cannot roll back leave-credit policy permissions while they are assigned.');
            }
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
        Cache::forget('spatie.permission.cache');
    }
};
