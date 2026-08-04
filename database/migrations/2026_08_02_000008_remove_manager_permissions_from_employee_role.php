<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('role_has_permissions') || !Schema::hasTable('permissions')) {
            return;
        }

        DB::table('role_has_permissions as rhp')
            ->join('roles as r', 'r.id', '=', 'rhp.role_id')
            ->join('permissions as p', 'p.id', '=', 'rhp.permission_id')
            ->where('r.name', 'employee')
            ->where('r.guard_name', 'web')
            ->whereIn('p.name', [
                'operations manager retention approvals view',
                'operations manager retention approvals approve',
                'operations manager retention approvals reject',
            ])
            ->delete();
    }

    public function down(): void
    {
        // Do not restore privileged assignments automatically; production role policy must be reviewed.
    }
};
