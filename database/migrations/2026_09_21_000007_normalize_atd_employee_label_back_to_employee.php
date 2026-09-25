<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('retention_print_settings') || !Schema::hasColumn('retention_print_settings', 'atd_employee_label')) {
            return;
        }

        DB::table('retention_print_settings')
            ->where('atd_employee_label', 'EMPLOYEE SIGNATURE:')
            ->update(['atd_employee_label' => 'Employee']);
    }

    public function down(): void
    {
        if (!Schema::hasTable('retention_print_settings') || !Schema::hasColumn('retention_print_settings', 'atd_employee_label')) {
            return;
        }

        DB::table('retention_print_settings')
            ->where('atd_employee_label', 'Employee')
            ->update(['atd_employee_label' => 'EMPLOYEE SIGNATURE:']);
    }
};
