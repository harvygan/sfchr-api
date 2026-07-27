<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
                if (Schema::hasColumn('payrelease', 'payroll_coverage_from') && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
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
    }

    public function down(): void
    {
        if (Schema::hasTable('paycontribreak')) {
            Schema::table('paycontribreak', function (Blueprint $table) {
                if (Schema::hasColumn('paycontribreak', 'payroll_coverage_type')) {
                    $table->dropIndex('paycontribreak_coverage_type_idx');
                }

                foreach (['payroll_coverage_to', 'payroll_coverage_from', 'payroll_coverage_type'] as $column) {
                    if (Schema::hasColumn('paycontribreak', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (Schema::hasColumn('payrelease', 'payroll_coverage_from') && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
                    $table->dropIndex('payrelease_flexible_coverage_idx');
                }

                if (Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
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
};
