<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employee_face_enrollments')) {
            if (! Schema::hasColumn('employee_face_enrollments', 'installation_id')) {
                Schema::table('employee_face_enrollments', function (Blueprint $table): void {
                    $table->string('installation_id', 64)->nullable()->after('employee_id');
                });
            }

            DB::table('employee_face_enrollments')
                ->whereNull('installation_id')
                ->update(['installation_id' => '__legacy__']);

            Schema::table('employee_face_enrollments', function (Blueprint $table): void {
                $table->dropUnique('employee_face_enrollments_employee_id_unique');
                $table->unique(
                    ['employee_id', 'installation_id'],
                    'employee_face_enrollments_employee_install_unique',
                );
            });
        }

        foreach (['mobile_face_challenges', 'mobile_face_verifications'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'installation_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->string('installation_id', 64)->nullable()->after('mobile_token_id');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_face_enrollments')
            && Schema::hasColumn('employee_face_enrollments', 'installation_id')) {
            $hasMultipleInstallations = DB::table('employee_face_enrollments')
                ->select('employee_id')
                ->groupBy('employee_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists();
            if ($hasMultipleInstallations) {
                throw new RuntimeException('Installation-bound face enrollments exist; this migration cannot be rolled back safely.');
            }

            Schema::table('employee_face_enrollments', function (Blueprint $table): void {
                $table->dropUnique('employee_face_enrollments_employee_install_unique');
            });
            Schema::table('employee_face_enrollments', function (Blueprint $table): void {
                $table->dropColumn('installation_id');
                $table->unique('employee_id');
            });
        }

        foreach (['mobile_face_verifications', 'mobile_face_challenges'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'installation_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('installation_id');
                });
            }
        }
    }
};
