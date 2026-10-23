<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasColumn('permissions', 'group')) {
            return;
        }

        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', [
                'employee official business print',
                'employee official business print settings manage',
            ])
            ->update([
                'group' => 'reports',
                'sub_name' => 'Official Business',
                'sub_group' => 'Permission',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasColumn('permissions', 'group')) {
            return;
        }

        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', [
                'employee official business print',
                'employee official business print settings manage',
            ])
            ->update([
                'group' => 'official-business',
                'sub_name' => 'Official Business',
                'sub_group' => 'Permission',
                'updated_at' => now(),
            ]);
    }
};
