<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const PERMISSION = 'report payroll letter settings manage';

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) return;
        DB::table('permissions')->updateOrInsert(['name' => self::PERMISSION, 'guard_name' => 'web'], ['created_at' => now(), 'updated_at' => now()]);
        if (!Schema::hasTable('roles') || !Schema::hasTable('role_has_permissions')) return;
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        $roles = DB::table('roles')->where('guard_name', 'web')->where(function ($query): void {
            $query->where('name', 'like', '%admin%')->orWhere('name', 'like', '%super%')->orWhere('name', 'like', '%payroll%')->orWhere('name', 'like', '%hr%');
        })->pluck('id');
        foreach ($roles as $roleId) DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) return;
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->value('id');
        if ($permissionId && Schema::hasTable('role_has_permissions')) DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
    }
};
