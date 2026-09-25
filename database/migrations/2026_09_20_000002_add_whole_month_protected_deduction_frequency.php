<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->replaceGovernmentLoanConstraints(
            "coverage_type IS NULL OR coverage_type IN ('cutoff', 'weekly', 'whole_month')",
            "coverage_type IS NULL OR start_payroll_period IS NULL OR (coverage_type = 'cutoff' AND start_payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND start_payroll_period IN (4, 5, 6, 7, 8)) OR (coverage_type = 'whole_month' AND start_payroll_period = 3)",
            "coverage_type IS NULL OR planned_end_payroll_period IS NULL OR (coverage_type = 'cutoff' AND planned_end_payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND planned_end_payroll_period IN (4, 5, 6, 7, 8)) OR (coverage_type = 'whole_month' AND planned_end_payroll_period = 3)",
            "coverage_type IS NULL OR (coverage_type = 'cutoff' AND cutoff IN (1, 2)) OR (coverage_type = 'weekly' AND cutoff IN (4, 5, 6, 7, 8)) OR (coverage_type = 'whole_month' AND cutoff = 3)",
        );
    }

    public function down(): void
    {
        $this->assertRollbackSafe();

        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->replaceGovernmentLoanConstraints(
            "coverage_type IS NULL OR coverage_type IN ('cutoff', 'weekly')",
            "coverage_type IS NULL OR start_payroll_period IS NULL OR (coverage_type = 'cutoff' AND start_payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND start_payroll_period IN (4, 5, 6, 7, 8))",
            "coverage_type IS NULL OR planned_end_payroll_period IS NULL OR (coverage_type = 'cutoff' AND planned_end_payroll_period IN (1, 2)) OR (coverage_type = 'weekly' AND planned_end_payroll_period IN (4, 5, 6, 7, 8))",
            "coverage_type IS NULL OR (coverage_type = 'cutoff' AND cutoff IN (1, 2)) OR (coverage_type = 'weekly' AND cutoff IN (4, 5, 6, 7, 8))",
        );
    }

    private function replaceGovernmentLoanConstraints(
        string $coverageCheck,
        string $startCheck,
        string $endCheck,
        string $scheduleCheck,
    ): void {
        if (Schema::hasTable('government_loans')) {
            foreach (['gl_coverage_type_check', 'gl_start_period_check', 'gl_end_period_check'] as $constraint) {
                DB::statement("ALTER TABLE government_loans DROP CONSTRAINT {$constraint}");
            }
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_coverage_type_check CHECK ({$coverageCheck})");
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_start_period_check CHECK ({$startCheck})");
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT gl_end_period_check CHECK ({$endCheck})");
        }

        if (Schema::hasTable('government_loan_schedules')) {
            DB::statement('ALTER TABLE government_loan_schedules DROP CONSTRAINT gl_schedule_coverage_period_check');
            DB::statement("ALTER TABLE government_loan_schedules ADD CONSTRAINT gl_schedule_coverage_period_check CHECK ({$scheduleCheck})");
        }
    }

    private function assertRollbackSafe(): void
    {
        $checks = [
            ['government_loans', 'coverage_type'],
            ['government_loan_schedules', 'coverage_type'],
            ['employee_account_charges', 'cash_advance_coverage_type'],
            ['employee_account_charge_schedules', 'payroll_coverage_type'],
            ['employee_retention_requests', 'payroll_coverage_type'],
            ['employee_retention_settings', 'payroll_coverage_type'],
            ['employee_retention_schedules', 'payroll_coverage_type'],
        ];

        foreach ($checks as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, 'whole_month')->exists()) {
                throw new \RuntimeException('Cannot roll back Whole Month protected-deduction support while Whole Month feature data exists.');
            }
        }
    }
};
