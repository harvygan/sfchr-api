<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payroll_compliance_settings')) {
            return;
        }

        Schema::table('payroll_compliance_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('payroll_compliance_settings', 'show_logo')) {
                $table->boolean('show_logo')->default(true)->after('remarks');
            }

            if (! Schema::hasColumn('payroll_compliance_settings', 'logo_path')) {
                $table->string('logo_path')->nullable()->default('images/company-logo/dgi logo.png')->after('show_logo');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('payroll_compliance_settings')) {
            return;
        }

        Schema::table('payroll_compliance_settings', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['show_logo', 'logo_path'],
                fn (string $column) => Schema::hasColumn('payroll_compliance_settings', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
