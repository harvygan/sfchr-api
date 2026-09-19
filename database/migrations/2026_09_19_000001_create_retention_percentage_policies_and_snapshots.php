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
        if (!Schema::hasTable('retention_percentage_policies')) {
            Schema::create('retention_percentage_policies', function (Blueprint $table): void {
                $table->id();
                $table->string('scope_type', 30);
                $table->string('scope_key', 100)->unique('rpp_scope_key_unique');
                $table->unsignedInteger('branch_id')->nullable();
                $table->unsignedInteger('department_id')->nullable();
                $table->decimal('minimum_percentage', 7, 4);
                $table->boolean('enabled')->default(true);
                $table->timestamps();

                $table->unique(['scope_type', 'branch_id', 'department_id'], 'rpp_scope_unique');
                $table->index(['branch_id', 'department_id', 'enabled'], 'rpp_branch_department_enabled_idx');
            });
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE retention_percentage_policies ADD CONSTRAINT rpp_percentage_check CHECK (minimum_percentage > 0 AND minimum_percentage <= 100)");
                DB::statement("ALTER TABLE retention_percentage_policies ADD CONSTRAINT rpp_scope_columns_check CHECK ((scope_type = 'fallback' AND branch_id IS NULL AND department_id IS NULL) OR (scope_type = 'branch_department' AND branch_id IS NOT NULL AND department_id IS NOT NULL))");
            }
        }

        if (!Schema::hasTable('employee_retention_period_selections')) {
            Schema::create('employee_retention_period_selections', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('employee_retention_request_id');
                $table->unsignedInteger('employee_retention_setting_id')->nullable();
                $table->string('payroll_coverage_type', 20)->default('weekly');
                $table->unsignedTinyInteger('payroll_period');
                $table->timestamps();

                $table->unique(
                    ['employee_retention_request_id', 'payroll_coverage_type', 'payroll_period'],
                    'erps_request_coverage_period_unique'
                );
                $table->unique(
                    ['employee_retention_setting_id', 'payroll_coverage_type', 'payroll_period'],
                    'erps_setting_coverage_period_unique'
                );
                $table->index(
                    ['employee_retention_request_id', 'employee_retention_setting_id', 'payroll_coverage_type'],
                    'erps_request_setting_coverage_idx'
                );
            });

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE employee_retention_period_selections ADD CONSTRAINT erps_coverage_period_check CHECK ((payroll_coverage_type = 'weekly' AND payroll_period BETWEEN 4 AND 8) OR (payroll_coverage_type = 'cutoff' AND payroll_period IN (1, 2)))");
            }
        }

        $this->addSnapshotColumns('employee_retention_requests');
        $this->addSnapshotColumns('employee_retention_settings');

        if (Schema::hasTable('employee_retention_requests') && Schema::hasColumn('employee_retention_requests', 'payroll_coverage_type')) {
            DB::table('employee_retention_requests')->whereNull('payroll_coverage_type')->update(['payroll_coverage_type' => 'cutoff']);
        }
        if (Schema::hasTable('employee_retention_settings') && Schema::hasColumn('employee_retention_settings', 'payroll_coverage_type')) {
            DB::table('employee_retention_settings')->whereNull('payroll_coverage_type')->update(['payroll_coverage_type' => 'cutoff']);
        }
        if (Schema::hasTable('employee_retention_schedules') && !Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type')) {
            Schema::table('employee_retention_schedules', function (Blueprint $table): void {
                $table->string('payroll_coverage_type', 20)->default('cutoff')->after('payroll_period');
                $table->index(['payroll_coverage_type', 'payroll_year', 'payroll_month', 'payroll_period', 'status'], 'ersched_coverage_due_idx');
            });
        }

        if (Schema::hasTable('permissions')) {
            $permission = [
                'name' => 'transaction retention percentage policies manage',
                'fname' => 'Manage Retention Minimum Percentage Policies',
                'sub_name' => 'Retention Requests',
                'group' => 'transaction',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
                'permission_context' => 'admin',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $permission
            );
            if (Schema::hasTable('cache')) {
                DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
            }
        }
    }

    public function down(): void
    {
        $this->assertRollbackSafe();

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('name', 'transaction retention percentage policies manage')
                ->where('guard_name', 'web')
                ->delete();
        }

        if (Schema::hasTable('employee_retention_schedules') && Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type')) {
            Schema::table('employee_retention_schedules', function (Blueprint $table): void {
                $table->dropIndex('ersched_coverage_due_idx');
                $table->dropColumn('payroll_coverage_type');
            });
        }

        $this->dropSnapshotColumns('employee_retention_requests');
        $this->dropSnapshotColumns('employee_retention_settings');
        Schema::dropIfExists('employee_retention_period_selections');
        Schema::dropIfExists('retention_percentage_policies');
    }

    private function assertRollbackSafe(): void
    {
        $reasons = [];

        if (Schema::hasTable('retention_percentage_policies')
            && DB::table('retention_percentage_policies')->exists()) {
            $reasons[] = 'retention percentage policies are configured';
        }

        if (Schema::hasTable('employee_retention_period_selections')
            && DB::table('employee_retention_period_selections')->exists()) {
            $reasons[] = 'Retention period selections exist';
        }

        foreach (['employee_retention_requests', 'employee_retention_settings'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            $policyColumns = array_values(array_filter([
                Schema::hasColumn($tableName, 'policy_branch_id') ? 'policy_branch_id' : null,
                Schema::hasColumn($tableName, 'policy_department_id') ? 'policy_department_id' : null,
                Schema::hasColumn($tableName, 'policy_minimum_percentage') ? 'policy_minimum_percentage' : null,
                Schema::hasColumn($tableName, 'policy_source') ? 'policy_source' : null,
                Schema::hasColumn($tableName, 'policy_id') ? 'policy_id' : null,
            ]));

            $hasCoverageColumn = Schema::hasColumn($tableName, 'payroll_coverage_type');
            if (($policyColumns !== [] || $hasCoverageColumn)
                && DB::table($tableName)->where(function ($scope) use ($policyColumns, $hasCoverageColumn): void {
                    $first = true;
                    foreach ($policyColumns as $column) {
                        $first ? $scope->whereNotNull($column) : $scope->orWhereNotNull($column);
                        $first = false;
                    }
                    if ($hasCoverageColumn) {
                        $coverage = fn ($query) => $query
                            ->whereNotNull('payroll_coverage_type')
                            ->where('payroll_coverage_type', '<>', 'cutoff');
                        $first ? $scope->where($coverage) : $scope->orWhere($coverage);
                    }
                })->exists()) {
                $reasons[] = sprintf('%s contains policy snapshots or non-legacy coverage metadata', $tableName);
            }
        }

        if (Schema::hasTable('employee_retention_schedules')
            && Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type')
            && DB::table('employee_retention_schedules')
                ->whereNotNull('payroll_coverage_type')
                ->where('payroll_coverage_type', '<>', 'cutoff')
                ->exists()) {
            $reasons[] = 'weekly or non-legacy Retention schedules depend on coverage metadata';
        }

        if (Schema::hasTable('employee_retention_transactions')
            && Schema::hasColumn('employee_retention_transactions', 'payroll_coverage_type')
            && DB::table('employee_retention_transactions')
                ->where('payroll_coverage_type', 'weekly')
                ->exists()) {
            $reasons[] = 'weekly Retention transactions depend on coverage metadata';
        }

        if ($reasons !== []) {
            throw new \RuntimeException(
                'Retention migration rollback refused because it would destroy business history: '.implode('; ', $reasons).'.'
            );
        }
    }

    private function addSnapshotColumns(string $tableName): void
    {
        if (!Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            if (!Schema::hasColumn($tableName, 'payroll_coverage_type')) {
                $table->string('payroll_coverage_type', 20)->default('cutoff')->after('deduction_frequency');
            }
            if (!Schema::hasColumn($tableName, 'policy_branch_id')) {
                $table->unsignedInteger('policy_branch_id')->nullable()->after('payroll_coverage_type');
            }
            if (!Schema::hasColumn($tableName, 'policy_department_id')) {
                $table->unsignedInteger('policy_department_id')->nullable()->after('policy_branch_id');
            }
            if (!Schema::hasColumn($tableName, 'policy_minimum_percentage')) {
                $table->decimal('policy_minimum_percentage', 7, 4)->nullable()->after('policy_department_id');
            }
            if (!Schema::hasColumn($tableName, 'policy_source')) {
                $table->string('policy_source', 30)->nullable()->after('policy_minimum_percentage');
            }
            if (!Schema::hasColumn($tableName, 'policy_id')) {
                $table->unsignedBigInteger('policy_id')->nullable()->after('policy_source');
            }
        });
    }

    private function dropSnapshotColumns(string $tableName): void
    {
        if (!Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
            $columns = ['payroll_coverage_type', 'policy_branch_id', 'policy_department_id', 'policy_minimum_percentage', 'policy_source', 'policy_id'];
            $existing = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn($tableName, $column)));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};
