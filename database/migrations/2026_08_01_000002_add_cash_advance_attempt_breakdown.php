<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_account_charge_deductions', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_account_charge_deductions', 'base_due_amount')) $table->decimal('base_due_amount', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charge_deductions', 'additional_due_amount')) $table->decimal('additional_due_amount', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charge_deductions', 'carryover_amount')) $table->decimal('carryover_amount', 12, 2)->default(0);
            if (!Schema::hasColumn('employee_account_charge_deductions', 'attempted_amount')) $table->decimal('attempted_amount', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('employee_account_charge_deductions', function (Blueprint $table) {
            foreach (['base_due_amount', 'additional_due_amount', 'carryover_amount', 'attempted_amount'] as $column) {
                if (Schema::hasColumn('employee_account_charge_deductions', $column)) $table->dropColumn($column);
            }
        });
    }
};
