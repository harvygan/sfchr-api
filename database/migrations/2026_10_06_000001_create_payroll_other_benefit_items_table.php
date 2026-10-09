<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payroll_other_benefit_items')) {
            return;
        }

        Schema::create('payroll_other_benefit_items', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('emid');
            $table->unsignedInteger('benefit_id');
            $table->string('benefit_type', 20);
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->string('payroll_coverage_type', 20);
            $table->date('payroll_coverage_from');
            $table->date('payroll_coverage_to');
            $table->unsignedTinyInteger('onhold')->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->boolean('taxable')->default(false);
            $table->timestamps();

            $table->unique(
                ['emid', 'benefit_type', 'lmnth', 'lyr', 'payprd', 'payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to', 'onhold'],
                'payroll_other_benefit_scope_unique'
            );
            $table->index(
                ['lyr', 'lmnth', 'payprd', 'payroll_coverage_type', 'emid'],
                'payroll_other_benefit_period_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_other_benefit_items');
    }
};
