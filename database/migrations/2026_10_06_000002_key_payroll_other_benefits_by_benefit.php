<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payroll_other_benefit_items')) {
            return;
        }

        Schema::table('payroll_other_benefit_items', function (Blueprint $table): void {
            $table->dropUnique('payroll_other_benefit_scope_unique');
            $table->unique(
                ['emid', 'benefit_id', 'lmnth', 'lyr', 'payprd', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to', 'onhold'],
                'payroll_other_benefit_scope_unique'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('payroll_other_benefit_items')) {
            return;
        }

        Schema::table('payroll_other_benefit_items', function (Blueprint $table): void {
            $table->dropUnique('payroll_other_benefit_scope_unique');
            $table->unique(
                ['emid', 'benefit_type', 'lmnth', 'lyr', 'payprd', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to', 'onhold'],
                'payroll_other_benefit_scope_unique'
            );
        });
    }
};
