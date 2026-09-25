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
        if (! Schema::hasColumn('government_loans', 'planned_end_mode')) {
            Schema::table('government_loans', function (Blueprint $table): void {
                $table->string('planned_end_mode', 8)->default('auto')->after('planned_end_payroll_period');
            });
        }

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE government_loans ADD CONSTRAINT government_loans_planned_end_mode_check CHECK (planned_end_mode IN ('auto', 'fixed'))");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('government_loans', 'planned_end_mode')
            && DB::table('government_loans')->where('planned_end_mode', 'fixed')->exists()) {
            throw new \RuntimeException('Cannot roll back Government Loan planned-end mode while fixed deadlines exist.');
        }

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE government_loans DROP CONSTRAINT government_loans_planned_end_mode_check');
        }

        if (Schema::hasColumn('government_loans', 'planned_end_mode')) {
            Schema::table('government_loans', function (Blueprint $table): void {
                $table->dropColumn('planned_end_mode');
            });
        }
    }
};
