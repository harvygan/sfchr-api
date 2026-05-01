<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permission = [
        'name' => 'report retention view',
        'fname' => 'Retention Savings',
        'sub_name' => 'Retention Savings',
        'group' => 'reports',
        'sub_group' => 'Page',
        'guard_name' => 'web',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $exists = DB::table('permissions')
            ->where('name', $this->permission['name'])
            ->where('guard_name', $this->permission['guard_name'])
            ->exists();

        if ($exists) {
            DB::table('permissions')
                ->where('name', $this->permission['name'])
                ->where('guard_name', $this->permission['guard_name'])
                ->update(array_merge($this->permission, [
                    'updated_at' => now(),
                ]));

            return;
        }

        DB::table('permissions')->insert(array_merge($this->permission, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));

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
            ->where('name', $this->permission['name'])
            ->where('guard_name', $this->permission['guard_name'])
            ->delete();
    }
};
