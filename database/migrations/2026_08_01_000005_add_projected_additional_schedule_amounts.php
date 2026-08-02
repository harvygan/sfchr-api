<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employee_account_charge_schedules')) return;
        Schema::table('employee_account_charge_schedules', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_account_charge_schedules', 'projected_additional_amount')) $table->decimal('projected_additional_amount', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charge_schedules', 'projected_total_amount')) $table->decimal('projected_total_amount', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('employee_account_charge_schedules')) return;
        Schema::table('employee_account_charge_schedules', function (Blueprint $table) {
            foreach (['projected_additional_amount', 'projected_total_amount'] as $column) {
                if (Schema::hasColumn('employee_account_charge_schedules', $column)) $table->dropColumn($column);
            }
        });
    }
};
