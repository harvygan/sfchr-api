<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('payroll_tax_base_audits')
            && ! Schema::hasColumn('payroll_tax_base_audits', 'tax_calculation_json')
        ) {
            Schema::table('payroll_tax_base_audits', function (Blueprint $table): void {
                $table->longText('tax_calculation_json')->nullable()->after('breakdown_json');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('payroll_tax_base_audits')
            && Schema::hasColumn('payroll_tax_base_audits', 'tax_calculation_json')
        ) {
            Schema::table('payroll_tax_base_audits', function (Blueprint $table): void {
                $table->dropColumn('tax_calculation_json');
            });
        }
    }
};
