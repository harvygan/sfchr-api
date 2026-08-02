<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_advance_additional_deduction_requests')) return;
        Schema::table('cash_advance_additional_deduction_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('cash_advance_additional_deduction_requests', 'approved_effective_date')) $table->date('approved_effective_date')->nullable();
            if (!Schema::hasColumn('cash_advance_additional_deduction_requests', 'reviewer_remarks')) $table->text('reviewer_remarks')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('cash_advance_additional_deduction_requests')) return;
        Schema::table('cash_advance_additional_deduction_requests', function (Blueprint $table) {
            foreach (['approved_effective_date', 'reviewer_remarks'] as $column) {
                if (Schema::hasColumn('cash_advance_additional_deduction_requests', $column)) $table->dropColumn($column);
            }
        });
    }
};
