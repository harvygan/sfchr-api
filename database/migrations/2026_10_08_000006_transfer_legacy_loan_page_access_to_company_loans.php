<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_has_permissions')) {
            return;
        }

        $legacyPermissionId = DB::table('permissions')
            ->where('name', 'transother loan')
            ->where('guard_name', 'web')
            ->value('id');
        $companyLoansPermissionId = DB::table('permissions')
            ->where('name', 'transaction company loans')
            ->where('guard_name', 'web')
            ->value('id');

        if (! $legacyPermissionId || ! $companyLoansPermissionId) {
            return;
        }

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $legacyPermissionId)
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $companyLoansPermissionId,
                'role_id' => $roleId,
            ]);
        }

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        // Preserve grants to the replacement permission when rolling back metadata changes.
    }
};
