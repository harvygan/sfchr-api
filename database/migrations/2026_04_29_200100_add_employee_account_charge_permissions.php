<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        ['name' => 'view employee cash advance', 'fname' => 'Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'filling', 'sub_group' => 'Page'],
        ['name' => 'payables', 'fname' => 'Payables', 'sub_name' => 'Payables', 'group' => 'payables', 'sub_group' => 'Header'],
        ['name' => 'view employee payables', 'fname' => 'Payables', 'sub_name' => 'Payables', 'group' => 'payables', 'sub_group' => 'Page'],
        ['name' => 'transaction cash advance', 'fname' => 'Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Page'],
        ['name' => 'transaction cash advance approve', 'fname' => 'Approve Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction cash advance reject', 'fname' => 'Reject Cash Advance', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction employee account charges view', 'fname' => 'View Employee Account Charges', 'sub_name' => 'Employee Account Charges', 'group' => 'transaction', 'sub_group' => 'Page'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->permissions as $permission) {
            $exists = DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', 'web')
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('permissions')->insert(array_merge($permission, [
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereIn('name', array_column($this->permissions, 'name'))
            ->where('guard_name', 'web')
            ->delete();
    }
};
