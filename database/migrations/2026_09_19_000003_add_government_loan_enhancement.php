<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('government_loans', function (Blueprint $table): void {
            if (! Schema::hasColumn('government_loans', 'coverage_type')) {
                $table->string('coverage_type', 20)->nullable()->after('frequency');
                $table->index('coverage_type', 'government_loans_coverage_type_index');
            }
            if (! Schema::hasColumn('government_loans', 'official_term_months')) {
                $table->unsignedSmallInteger('official_term_months')->nullable()->after('original_month_count');
            }
            if (! Schema::hasColumn('government_loans', 'start_payroll_period')) {
                $table->unsignedTinyInteger('start_payroll_period')->nullable()->after('start_cutoff');
            }
            if (! Schema::hasColumn('government_loans', 'planned_end_payroll_period')) {
                $table->unsignedTinyInteger('planned_end_payroll_period')->nullable()->after('planned_end_cutoff');
            }
        });

        Schema::table('government_loan_schedules', function (Blueprint $table): void {
            if (! Schema::hasColumn('government_loan_schedules', 'coverage_type')) {
                $table->string('coverage_type', 20)->nullable()->after('cutoff');
                $table->index(['government_loan_id', 'coverage_type'], 'gls_loan_coverage_index');
            }
        });

        Schema::create('government_loan_period_selections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('government_loan_id');
            $table->string('coverage_type', 20);
            $table->unsignedTinyInteger('payroll_period');
            $table->timestamps();

            $table->unique(
                ['government_loan_id', 'coverage_type', 'payroll_period'],
                'gl_period_selections_unique'
            );
            $table->index(
                ['government_loan_id', 'coverage_type'],
                'gl_period_selections_loan_coverage_index'
            );
            $table->foreign('government_loan_id', 'gl_period_selections_loan_fk')
                ->references('id')
                ->on('government_loans')
                ->restrictOnDelete();
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_coverage_type_check CHECK (coverage_type IS NULL OR coverage_type IN ('cutoff', 'weekly'))");
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_term_months_check CHECK (official_term_months IS NULL OR official_term_months BETWEEN 1 AND 1200)");
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_start_period_check CHECK (coverage_type IS NULL OR start_payroll_period IS NULL OR (coverage_type = 'cutoff' AND start_payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND start_payroll_period IN (4, 5, 6, 7, 8)))");
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_end_period_check CHECK (coverage_type IS NULL OR planned_end_payroll_period IS NULL OR (coverage_type = 'cutoff' AND planned_end_payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND planned_end_payroll_period IN (4, 5, 6, 7, 8)))");
            DB::statement("ALTER TABLE government_loan_schedules ADD CONSTRAINT gl_schedule_coverage_period_check CHECK (coverage_type IS NULL OR (coverage_type = 'cutoff' AND cutoff IN (1, 2)) OR (coverage_type = 'weekly' AND cutoff IN (4, 5, 6, 7, 8)))");
            DB::statement("ALTER TABLE government_loan_period_selections ADD CONSTRAINT gl_period_selection_check CHECK ((coverage_type = 'cutoff' AND payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND payroll_period IN (4, 5, 6, 7, 8)))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('government_loan_period_selections')
            && DB::table('government_loan_period_selections')->exists()) {
            throw new RuntimeException('Cannot roll back Government Loan enhancement while period selections exist.');
        }

        if (Schema::hasTable('government_loans')) {
            $used = DB::table('government_loans')
                ->whereNotNull('coverage_type')
                ->orWhereNotNull('official_term_months')
                ->orWhereNotNull('start_payroll_period')
                ->orWhereNotNull('planned_end_payroll_period')
                ->exists();
            if ($used) {
                throw new RuntimeException('Cannot roll back Government Loan enhancement while structured loan metadata exists.');
            }
        }

        if (Schema::hasTable('government_loan_schedules')
            && DB::table('government_loan_schedules')->whereNotNull('coverage_type')->exists()) {
            throw new RuntimeException('Cannot roll back Government Loan enhancement while structured schedules exist.');
        }

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach ([
                'government_loans' => ['gl_coverage_type_check', 'gl_term_months_check', 'gl_start_period_check', 'gl_end_period_check'],
                'government_loan_schedules' => ['gl_schedule_coverage_period_check'],
                'government_loan_period_selections' => ['gl_period_selection_check'],
            ] as $table => $constraints) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                foreach ($constraints as $constraint) {
                    DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$constraint}");
                }
            }
        }

        Schema::dropIfExists('government_loan_period_selections');

        if (Schema::hasTable('government_loan_schedules')) {
            Schema::table('government_loan_schedules', function (Blueprint $table): void {
                if (Schema::hasColumn('government_loan_schedules', 'coverage_type')) {
                    $table->dropIndex('gls_loan_coverage_index');
                    $table->dropColumn('coverage_type');
                }
            });
        }

        if (Schema::hasTable('government_loans')) {
            Schema::table('government_loans', function (Blueprint $table): void {
                if (Schema::hasColumn('government_loans', 'coverage_type')) {
                    $table->dropIndex('government_loans_coverage_type_index');
                    $table->dropColumn('coverage_type');
                }
                foreach (['official_term_months', 'start_payroll_period', 'planned_end_payroll_period'] as $column) {
                    if (Schema::hasColumn('government_loans', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
