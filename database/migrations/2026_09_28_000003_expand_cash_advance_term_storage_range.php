<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE_CONSTRAINTS = 'information_schema.TABLE_CONSTRAINTS';

    public function up(): void
    {
        if (! $this->isMariaDbCompatible()) {
            return;
        }

        $this->replaceTermConstraint('cash_advances', 'payable_term_months', 'ca_request_term_check');
        $this->replaceTermConstraint('employee_account_charges', 'cash_advance_payable_term_months', 'eac_cash_advance_term_check');
    }

    public function down(): void
    {
        if (! $this->isMariaDbCompatible()) {
            return;
        }

        $this->assertRollbackSafe();

        $this->replaceTermConstraint('cash_advances', 'payable_term_months', 'ca_request_term_check', 4, 24);
        $this->replaceTermConstraint('employee_account_charges', 'cash_advance_payable_term_months', 'eac_cash_advance_term_check', 4, 24);
    }

    private function replaceTermConstraint(
        string $table,
        string $column,
        string $constraint,
        int $minimum = 1,
        int $maximum = 24,
    ): void {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        if ($this->constraintExists($table, $constraint)) {
            DB::statement(sprintf('ALTER TABLE `%s` DROP CONSTRAINT `%s`', $table, $constraint));
        }

        if (! $this->constraintExists($table, $constraint)) {
            DB::statement(sprintf(
                'ALTER TABLE `%s` ADD CONSTRAINT `%s` CHECK (`%s` IS NULL OR (`%s` BETWEEN %d AND %d))',
                $table,
                $constraint,
                $column,
                $column,
                $minimum,
                $maximum,
            ));
        }
    }

    private function assertRollbackSafe(): void
    {
        foreach ([
            ['cash_advances', 'payable_term_months'],
            ['employee_account_charges', 'cash_advance_payable_term_months'],
        ] as [$table, $column]) {
            if (Schema::hasTable($table)
                && Schema::hasColumn($table, $column)
                && DB::table($table)->whereNotNull($column)->where($column, '<', 4)->exists()) {
                throw new RuntimeException(sprintf(
                    'Cannot roll back Cash Advance term storage constraints while %s contains a term below 4 months.',
                    $table,
                ));
            }
        }
    }

    private function constraintExists(string $table, string $constraint): bool
    {
        return DB::table(self::TABLE_CONSTRAINTS)
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $constraint)
            ->exists();
    }

    private function isMariaDbCompatible(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
