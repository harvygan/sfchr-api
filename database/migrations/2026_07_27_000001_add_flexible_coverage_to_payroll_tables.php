<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (!Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
                    $table->string('payroll_coverage_type', 30)->default('cutoff')->after('payprd')->index('payrelease_coverage_type_idx');
                }

                if (!Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
                    $table->date('payroll_coverage_from')->nullable()->after('payroll_coverage_type');
                }

                if (!Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
                    $table->date('payroll_coverage_to')->nullable()->after('payroll_coverage_from');
                }
            });

            Schema::table('payrelease', function (Blueprint $table) {
                if (
                    Schema::hasColumn('payrelease', 'payroll_coverage_from')
                    && Schema::hasColumn('payrelease', 'payroll_coverage_to')
                    && !$this->indexExists('payrelease', 'payrelease_flexible_coverage_idx')
                ) {
                    $table->index(
                        ['lmnth', 'lyr', 'payprd', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to', 'onhold', 'emid'],
                        'payrelease_flexible_coverage_idx'
                    );
                }
            });
        }

        if (Schema::hasTable('paycontribreak')) {
            Schema::table('paycontribreak', function (Blueprint $table) {
                if (!Schema::hasColumn('paycontribreak', 'payroll_coverage_type')) {
                    $table->string('payroll_coverage_type', 30)->default('cutoff')->after('payprd')->index('paycontribreak_coverage_type_idx');
                }

                if (!Schema::hasColumn('paycontribreak', 'payroll_coverage_from')) {
                    $table->date('payroll_coverage_from')->nullable()->after('payroll_coverage_type');
                }

                if (!Schema::hasColumn('paycontribreak', 'payroll_coverage_to')) {
                    $table->date('payroll_coverage_to')->nullable()->after('payroll_coverage_from');
                }
            });
        }

        if (Schema::hasTable('employee_deduction_payments')) {
            Schema::table('employee_deduction_payments', function (Blueprint $table) {
                if (!Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_type')) {
                    $table->string('payroll_coverage_type', 30)->default('cutoff')->after('payroll_period')->index('edp_coverage_type_idx');
                }

                if (!Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_from')) {
                    $table->date('payroll_coverage_from')->nullable()->after('payroll_coverage_type');
                }

                if (!Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_to')) {
                    $table->date('payroll_coverage_to')->nullable()->after('payroll_coverage_from');
                }
            });

            Schema::table('employee_deduction_payments', function (Blueprint $table) {
                if ($this->indexExists('employee_deduction_payments', 'edp_unique_period')) {
                    $table->dropUnique('edp_unique_period');
                }

                if (
                    Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_type')
                    && Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_from')
                    && Schema::hasColumn('employee_deduction_payments', 'payroll_coverage_to')
                    && !$this->indexExists('employee_deduction_payments', 'edp_flexible_coverage_idx')
                ) {
                    $table->index(
                        ['employee_deduction_id', 'payroll_month', 'payroll_year', 'payroll_period', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to'],
                        'edp_flexible_coverage_idx'
                    );
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('paycontribreak')) {
            Schema::table('paycontribreak', function (Blueprint $table) {
                if ($this->indexExists('paycontribreak', 'paycontribreak_coverage_type_idx')) {
                    $table->dropIndex('paycontribreak_coverage_type_idx');
                }

                foreach (['payroll_coverage_to', 'payroll_coverage_from', 'payroll_coverage_type'] as $column) {
                    if (Schema::hasColumn('paycontribreak', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('employee_deduction_payments')) {
            Schema::table('employee_deduction_payments', function (Blueprint $table) {
                if ($this->indexExists('employee_deduction_payments', 'edp_flexible_coverage_idx')) {
                    $table->dropIndex('edp_flexible_coverage_idx');
                }

                if ($this->indexExists('employee_deduction_payments', 'edp_coverage_type_idx')) {
                    $table->dropIndex('edp_coverage_type_idx');
                }

                foreach (['payroll_coverage_to', 'payroll_coverage_from', 'payroll_coverage_type'] as $column) {
                    if (Schema::hasColumn('employee_deduction_payments', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if ($this->indexExists('payrelease', 'payrelease_flexible_coverage_idx')) {
                    $table->dropIndex('payrelease_flexible_coverage_idx');
                }

                if ($this->indexExists('payrelease', 'payrelease_coverage_type_idx')) {
                    $table->dropIndex('payrelease_coverage_type_idx');
                }

                foreach (['payroll_coverage_to', 'payroll_coverage_from', 'payroll_coverage_type'] as $column) {
                    if (Schema::hasColumn('payrelease', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $database = DB::getDatabaseName();

        $rows = DB::select(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$database, $table, $index]
        );

        return !empty($rows);
    }
};
