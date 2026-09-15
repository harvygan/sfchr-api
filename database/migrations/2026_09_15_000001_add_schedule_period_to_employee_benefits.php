<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('embenefit') || Schema::hasColumn('embenefit', 'schedtype')) {
            return;
        }

        Schema::table('embenefit', function (Blueprint $table): void {
            // Existing employee-benefit amounts were maintained against the
            // combined regular schedule, so keep them there when introducing
            // separate Regular and Weekly periods.
            $table->unsignedTinyInteger('schedtype')
                ->default(3)
                ->after('benefitid');
            $table->index(
                ['emid', 'benefitid', 'schedtype'],
                'embenefit_employee_benefit_schedule_idx'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('embenefit') || ! Schema::hasColumn('embenefit', 'schedtype')) {
            return;
        }

        Schema::table('embenefit', function (Blueprint $table): void {
            $table->dropIndex('embenefit_employee_benefit_schedule_idx');
            $table->dropColumn('schedtype');
        });
    }
};
