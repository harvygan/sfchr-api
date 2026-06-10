<?php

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

        $this->withLegacyDateCompatibility(function (): void {
            Schema::table('employee', function (Blueprint $table): void {
                if (! Schema::hasColumn('employee', 'employee_type')) {
                    $table->string('employee_type', 30)->default('regular')->after('dateeffect');
                }

                if (! Schema::hasColumn('employee', 'work_category')) {
                    $table->string('work_category', 30)->default('office')->after('employee_type');
                }
            });
        });

        DB::table('employee')
            ->whereNull('employee_type')
            ->orWhere('employee_type', '')
            ->update(['employee_type' => 'regular']);

        DB::table('employee')
            ->whereNull('work_category')
            ->orWhere('work_category', '')
            ->update(['work_category' => 'office']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('employee')) {
            return;
        }

        $this->withLegacyDateCompatibility(function (): void {
            Schema::table('employee', function (Blueprint $table): void {
                if (Schema::hasColumn('employee', 'work_category')) {
                    $table->dropColumn('work_category');
                }

                if (Schema::hasColumn('employee', 'employee_type')) {
                    $table->dropColumn('employee_type');
                }
            });
        });
    }

    private function withLegacyDateCompatibility(callable $callback): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            $callback();

            return;
        }

        $originalSqlMode = (string) $connection->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $compatibleSqlMode = collect(explode(',', $originalSqlMode))
            ->reject(fn (string $mode): bool => in_array(trim($mode), ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE'], true))
            ->implode(',');

        $connection->statement('SET SESSION sql_mode = ?', [$compatibleSqlMode]);

        try {
            $callback();
        } finally {
            $connection->statement('SET SESSION sql_mode = ?', [$originalSqlMode]);
        }
    }
};
