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
        $this->addColumns('employee_retention_requests', [
            'deduction_frequency' => fn (Blueprint $table) => $table->string('deduction_frequency', 30)->nullable()->after('deduction_start_date'),
            'operations_manager_status' => fn (Blueprint $table) => $table->string('operations_manager_status', 30)->nullable()->after('operations_manager_employee_id'),
            'employee_acknowledgment_status' => fn (Blueprint $table) => $table->string('employee_acknowledgment_status', 30)->nullable()->after('employee_approval_statement'),
            'employee_acknowledged_at' => fn (Blueprint $table) => $table->dateTime('employee_acknowledged_at')->nullable()->after('employee_acknowledgment_status'),
            'employee_acknowledgment_user_id' => fn (Blueprint $table) => $table->unsignedInteger('employee_acknowledgment_user_id')->nullable()->after('employee_acknowledged_at'),
            'activation_at' => fn (Blueprint $table) => $table->dateTime('activation_at')->nullable()->after('approved_setting_id'),
        ]);

        $this->addColumns('employee_retention_settings', [
            'deduction_frequency' => fn (Blueprint $table) => $table->string('deduction_frequency', 30)->nullable()->after('deduction_amount'),
            'deduction_start_date' => fn (Blueprint $table) => $table->date('deduction_start_date')->nullable()->after('deduction_frequency'),
        ]);

        $this->addColumns('employee_retention_transactions', [
            'payroll_run_key' => fn (Blueprint $table) => $table->string('payroll_run_key', 180)->nullable()->after('reference_no'),
            'payroll_coverage_type' => fn (Blueprint $table) => $table->string('payroll_coverage_type', 30)->nullable()->after('payroll_period'),
            'payroll_coverage_from' => fn (Blueprint $table) => $table->date('payroll_coverage_from')->nullable()->after('payroll_coverage_type'),
            'payroll_coverage_to' => fn (Blueprint $table) => $table->date('payroll_coverage_to')->nullable()->after('payroll_coverage_from'),
        ]);

        $this->addIndexIfMissing('employee_retention_requests', 'ret_req_manager_stage_idx', ['operations_manager_employee_id', 'operations_manager_status', 'status']);
        $this->addIndexIfMissing('employee_retention_settings', 'ers_frequency_idx', ['deduction_frequency', 'status']);
        $this->addIndexIfMissing('employee_retention_transactions', 'ert_payroll_run_key_idx', ['payroll_run_key']);
        $this->addIndexIfMissing('employee_retention_transactions', 'ert_coverage_idx', ['payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to']);

        if (Schema::hasTable('employee_retention_requests')) {
            DB::table('employee_retention_requests')->whereNull('deduction_frequency')->update(['deduction_frequency' => 'semi_monthly']);
            DB::table('employee_retention_requests')->whereNull('operations_manager_status')->update([
                'operations_manager_status' => DB::raw("CASE WHEN operations_manager_employee_id IS NULL THEN NULL WHEN operations_manager_approved_at IS NOT NULL THEN 'approved' WHEN operations_manager_rejected_at IS NOT NULL THEN 'rejected' ELSE 'pending' END"),
            ]);
        }

        if (Schema::hasTable('employee_retention_settings')) {
            DB::table('employee_retention_settings')->whereNull('deduction_frequency')->update(['deduction_frequency' => 'semi_monthly']);
            DB::statement("UPDATE employee_retention_settings rs JOIN employee_retention_requests rr ON rr.approved_setting_id = rs.id SET rs.deduction_frequency = COALESCE(rr.deduction_frequency, 'semi_monthly'), rs.deduction_start_date = rr.deduction_start_date WHERE rs.deduction_frequency IS NULL OR rs.deduction_start_date IS NULL");
        }

        if (Schema::hasTable('employee_retention_transactions')) {
            DB::table('employee_retention_transactions')->whereNull('payroll_run_key')->where('transaction_type', 'payroll_deduction')->update([
                'payroll_run_key' => DB::raw("CASE WHEN payroll_year IS NULL OR payroll_month IS NULL OR payroll_period IS NULL THEN NULL ELSE CONCAT('retention:', employee_id, ':', payroll_year, '-', LPAD(payroll_month, 2, '0'), '-', payroll_period) END"),
            ]);
        }
    }

    public function down(): void
    {
        // Forward-only in production: posted payroll traceability must not be discarded.
    }

    private function addColumns(string $table, array $columns): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach ($columns as $name => $definition) {
            if (!Schema::hasColumn($table, $name)) {
                Schema::table($table, $definition);
            }
        }
    }

    private function addIndexIfMissing(string $table, string $name, array $columns): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        $exists = collect(DB::select('SHOW INDEX FROM `'.$table.'`'))->contains(function ($index) use ($columns) {
            return (int) $index->Non_unique === 1 && $this->indexColumns($index->Key_name, $index->Table) === $columns;
        });
        if (!$exists) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
        }
    }

    private function indexColumns(string $name, string $table): array
    {
        return collect(DB::select('SHOW INDEX FROM `'.$table.'` WHERE Key_name = ?', [$name]))
            ->sortBy('Seq_in_index')->pluck('Column_name')->values()->all();
    }
};
