<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasColumn('permissions', 'permission_context')) {
            return;
        }

        DB::table('permissions')
            ->where('name', 'employee official business print')
            ->where('guard_name', 'web')
            ->update([
                'permission_context' => 'shared',
                'fname' => 'Print Field Work Form',
                'sub_name' => 'Official Business',
                'group' => 'official-business',
                'sub_group' => 'Permission',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasColumn('permissions', 'permission_context')) {
            return;
        }

        DB::table('permissions')
            ->where('name', 'employee official business print')
            ->where('guard_name', 'web')
            ->update([
                'permission_context' => 'employee',
                'fname' => 'Print Field Work Form',
                'sub_name' => 'Official Business',
                'group' => 'filling',
                'sub_group' => 'Permission',
                'updated_at' => now(),
            ]);
    }
};
