<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SOURCE_CHECK = 'pda_exactly_one_source_chk';

    public function up(): void
    {
        Schema::table('payroll_deduction_arrears', function (Blueprint $table): void {
            $table->unsignedBigInteger('government_loan_id')->nullable()->after('employee_account_charge_schedule_id');
            $table->unsignedBigInteger('government_loan_schedule_id')->nullable()->after('government_loan_id');
            $table->index('government_loan_id', 'pda_government_loan_idx');
            $table->index('government_loan_schedule_id', 'pda_government_loan_schedule_idx');
            $table->foreign('government_loan_id', 'pda_government_loan_fk')
                ->references('id')->on('government_loans')->restrictOnDelete();
            $table->foreign('government_loan_schedule_id', 'pda_government_loan_schedule_fk')
                ->references('id')->on('government_loan_schedules')->restrictOnDelete();
        });

        DB::statement(sprintf(
            "ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT %s CHECK ("
            ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'cash_advance' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL)"
            .')',
            self::SOURCE_CHECK,
        ));

        Schema::table('government_loan_transactions', function (Blueprint $table): void {
            $table->unsignedBigInteger('payroll_deduction_arrear_resolution_id')->nullable()->after('government_loan_schedule_id');
            $table->index('payroll_deduction_arrear_resolution_id', 'glt_arrear_resolution_idx');
            $table->foreign('payroll_deduction_arrear_resolution_id', 'glt_arrear_resolution_fk')
                ->references('id')->on('payroll_deduction_arrear_resolutions')->restrictOnDelete();
        });

        Schema::table('payrelease', function (Blueprint $table): void {
            $table->unsignedBigInteger('government_loan_transaction_id')->nullable()->index('payrelease_gl_tx_idx');
            $table->unsignedBigInteger('government_loan_id')->nullable()->index('payrelease_gl_idx');
            $table->unsignedBigInteger('government_loan_schedule_id')->nullable()->index('payrelease_gl_schedule_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payrelease', function (Blueprint $table): void {
            $table->dropIndex('payrelease_gl_tx_idx');
            $table->dropIndex('payrelease_gl_idx');
            $table->dropIndex('payrelease_gl_schedule_idx');
            $table->dropColumn([
                'government_loan_transaction_id',
                'government_loan_id',
                'government_loan_schedule_id',
            ]);
        });

        Schema::table('government_loan_transactions', function (Blueprint $table): void {
            $table->dropForeign('glt_arrear_resolution_fk');
            $table->dropIndex('glt_arrear_resolution_idx');
            $table->dropColumn('payroll_deduction_arrear_resolution_id');
        });

        DB::statement('ALTER TABLE payroll_deduction_arrears DROP CONSTRAINT '.self::SOURCE_CHECK);

        Schema::table('payroll_deduction_arrears', function (Blueprint $table): void {
            $table->dropForeign('pda_government_loan_schedule_fk');
            $table->dropForeign('pda_government_loan_fk');
            $table->dropIndex('pda_government_loan_schedule_idx');
            $table->dropIndex('pda_government_loan_idx');
            $table->dropColumn(['government_loan_schedule_id', 'government_loan_id']);
        });
    }
};
