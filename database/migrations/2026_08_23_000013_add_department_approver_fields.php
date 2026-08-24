<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Several legacy MariaDB tables contain zero-date defaults. MariaDB
        // revalidates those defaults during ALTER TABLE under NO_ZERO_DATE,
        // even though this migration only adds nullable columns. Relax those
        // two validation flags for this connection and restore the exact
        // session mode after the additive changes complete.
        $previousSqlMode = DB::selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode ?? null;
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");

        try {
        if (Schema::hasTable('comoffice')) {
            Schema::table('comoffice', function (Blueprint $table): void {
                if (! Schema::hasColumn('comoffice', 'department_head_employee_id')) {
                    $table->unsignedBigInteger('department_head_employee_id')->nullable()->index('comoffice_department_head_employee_idx');
                }
                if (! Schema::hasColumn('comoffice', 'substitute_head_employee_id')) {
                    $table->unsignedBigInteger('substitute_head_employee_id')->nullable()->index('comoffice_substitute_head_employee_idx');
                }
            });
        }

        foreach (['leavefile', 'obtime', 'ovtimereq'] as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'department_approver_source')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('department_approver_source', 32)->nullable()->index();
            });
        }

        foreach (['travel_passes', 'employee_retention_requests', 'employee_retention_withdrawal_requests'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $indexPrefix = match ($tableName) {
                    'travel_passes' => 'travel_passes',
                    'employee_retention_requests' => 'employee_retention',
                    default => 'employee_retention_withdrawal',
                };
                if (! Schema::hasColumn($tableName, 'department_approver_employee_id')) {
                    $table->unsignedBigInteger('department_approver_employee_id')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'department_approver_source')) {
                    $table->string('department_approver_source', 32)->nullable();
                }
                $table->index('department_approver_employee_id', $indexPrefix.'_department_approver_employee_idx');
                $table->index('department_approver_source', $indexPrefix.'_department_approver_source_idx');
            });
        }

        if (Schema::hasTable('cash_advances')) {
            Schema::table('cash_advances', function (Blueprint $table): void {
                if (! Schema::hasColumn('cash_advances', 'department_approver_employee_id')) {
                    $table->unsignedBigInteger('department_approver_employee_id')->nullable()->index();
                }
                if (! Schema::hasColumn('cash_advances', 'department_approver_source')) {
                    $table->string('department_approver_source', 32)->nullable()->index();
                }
                if (! Schema::hasColumn('cash_advances', 'workflow_version')) {
                    $table->string('workflow_version', 32)->nullable()->index();
                }
            });
        }
        } finally {
            if ($previousSqlMode !== null) {
                $escaped = str_replace("'", "''", (string) $previousSqlMode);
                DB::statement("SET SESSION sql_mode = '{$escaped}'");
            }
        }
    }

    public function down(): void
    {
        $previousSqlMode = DB::selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode ?? null;
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', '')");

        try {
        foreach (['comoffice', 'leavefile', 'obtime', 'ovtimereq', 'travel_passes', 'employee_retention_requests', 'employee_retention_withdrawal_requests', 'cash_advances'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                foreach ([
                    'department_head_employee_id',
                    'substitute_head_employee_id',
                    'department_approver_employee_id',
                    'department_approver_source',
                    'workflow_version',
                ] as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        } finally {
            if ($previousSqlMode !== null) {
                $escaped = str_replace("'", "''", (string) $previousSqlMode);
                DB::statement("SET SESSION sql_mode = '{$escaped}'");
            }
        }
    }
};
