<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('retention_print_settings') || !Schema::hasColumn('retention_print_settings', 'atd_noted_by_label')) {
            return;
        }

        DB::table('retention_print_settings')
            ->where('atd_noted_by_label', 'DEPARTMENT APPROVER')
            ->update(['atd_noted_by_label' => 'OPERATIONS MANAGER']);
    }

    public function down(): void
    {
        if (!Schema::hasTable('retention_print_settings') || !Schema::hasColumn('retention_print_settings', 'atd_noted_by_label')) {
            return;
        }

        DB::table('retention_print_settings')
            ->where('atd_noted_by_label', 'OPERATIONS MANAGER')
            ->update(['atd_noted_by_label' => 'DEPARTMENT APPROVER']);
    }
};
