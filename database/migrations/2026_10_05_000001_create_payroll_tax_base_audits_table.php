<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payroll_tax_base_audits')) {
            return;
        }

        Schema::create('payroll_tax_base_audits', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->unsignedTinyInteger('onhold')->default(0);
            $table->string('payroll_coverage_type', 20)->default('cutoff');
            $table->date('payroll_coverage_from');
            $table->date('payroll_coverage_to');
            $table->string('payroll_run_key', 120);
            $table->decimal('taxable_compensation', 14, 2)->default(0);
            $table->decimal('withholding_tax', 14, 2)->default(0);
            $table->longText('breakdown_json');
            $table->timestamps();

            $table->unique(['emid', 'payroll_run_key', 'onhold'], 'payroll_tax_base_audit_run_unique');
            $table->index(['lmnth', 'lyr', 'payprd'], 'payroll_tax_base_audit_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_tax_base_audits');
    }
};
