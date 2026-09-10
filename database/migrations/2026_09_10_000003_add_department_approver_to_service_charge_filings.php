<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('service_charge_filings')) {
            return;
        }

        Schema::table('service_charge_filings', function (Blueprint $table): void {
            if (!Schema::hasColumn('service_charge_filings', 'department_approver_employee_id')) {
                $table->unsignedInteger('department_approver_employee_id')
                    ->nullable()
                    ->after('filed_by')
                    ->index('scf_department_approver_idx');
            }

            if (!Schema::hasColumn('service_charge_filings', 'department_approver_source')) {
                $table->string('department_approver_source', 50)
                    ->nullable()
                    ->after('department_approver_employee_id');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('service_charge_filings')) {
            return;
        }

        Schema::table('service_charge_filings', function (Blueprint $table): void {
            if (Schema::hasColumn('service_charge_filings', 'department_approver_source')) {
                $table->dropColumn('department_approver_source');
            }

            if (Schema::hasColumn('service_charge_filings', 'department_approver_employee_id')) {
                $table->dropIndex('scf_department_approver_idx');
                $table->dropColumn('department_approver_employee_id');
            }
        });
    }
};
