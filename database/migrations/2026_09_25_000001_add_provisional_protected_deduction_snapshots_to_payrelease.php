<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payrelease')) {
            throw new RuntimeException('The payrelease table must exist before provisional protected deductions can be stored.');
        }

        Schema::table('payrelease', function (Blueprint $table): void {
            if (! Schema::hasColumn('payrelease', 'employee_retention_schedule_id')) {
                $table->unsignedBigInteger('employee_retention_schedule_id')->nullable()->index('payrelease_retention_schedule_idx');
            }

            if (! Schema::hasColumn('payrelease', 'protected_deduction_snapshot')) {
                $table->json('protected_deduction_snapshot')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('payrelease')) {
            return;
        }

        Schema::table('payrelease', function (Blueprint $table): void {
            if (Schema::hasColumn('payrelease', 'employee_retention_schedule_id')) {
                $table->dropIndex('payrelease_retention_schedule_idx');
                $table->dropColumn('employee_retention_schedule_id');
            }

            if (Schema::hasColumn('payrelease', 'protected_deduction_snapshot')) {
                $table->dropColumn('protected_deduction_snapshot');
            }
        });
    }
};
