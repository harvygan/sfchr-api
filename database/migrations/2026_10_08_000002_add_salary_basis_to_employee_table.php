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

        $addedColumn = ! Schema::hasColumn('employee', 'salary_basis');

        if ($addedColumn) {
            Schema::table('employee', function (Blueprint $table): void {
                $table->string('salary_basis', 30)->default('Attendance-Based');
            });
        }

        if (! $addedColumn || ! Schema::hasColumn('employee', 'employee_type')) {
            return;
        }

        // Retain each employee's current basis once; from then on it is
        // selected directly in Salary Setup, independent of Employee Type
        // and probationary status.
        $fixedEmployees = DB::table('employee')
            ->whereIn('employee_type', ['outsourced', 'key_personnel']);

        if (Schema::hasTable('emsalary') && Schema::hasColumn('emsalary', 'emstat')) {
            $fixedEmployees->whereNotIn('id', DB::table('emsalary')
                ->select('emid')
                ->whereNotNull('emid')
                ->where('emstat', 1));
        }

        $fixedEmployees->update(['salary_basis' => 'Fixed']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee') || ! Schema::hasColumn('employee', 'salary_basis')) {
            return;
        }

        Schema::table('employee', function (Blueprint $table): void {
            $table->dropColumn('salary_basis');
        });
    }
};
