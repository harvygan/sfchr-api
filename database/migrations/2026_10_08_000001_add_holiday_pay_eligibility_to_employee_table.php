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
        if (! Schema::hasTable('employee')) {
            return;
        }

        $addedColumn = ! Schema::hasColumn('employee', 'holiday_pay_eligible');

        if ($addedColumn) {
            Schema::table('employee', function (Blueprint $table): void {
                $table->boolean('holiday_pay_eligible')->default(true);
            });
        }

        // Preserve each employee's current eligibility once, then allow the
        // Salary Setup field to manage it independently from Work Category.
        if ($addedColumn && Schema::hasColumn('employee', 'work_category')) {
            DB::table('employee')
                ->where('work_category', 'non_office')
                ->update(['holiday_pay_eligible' => false]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee') || ! Schema::hasColumn('employee', 'holiday_pay_eligible')) {
            return;
        }

        Schema::table('employee', function (Blueprint $table): void {
            $table->dropColumn('holiday_pay_eligible');
        });
    }
};
