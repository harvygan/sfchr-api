<?php

declare(strict_types=1);

namespace Tests\Feature\Retention;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class RetentionPolicyMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Retention policy migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('fname')->nullable();
            $table->string('sub_name')->nullable();
            $table->string('group')->nullable();
            $table->string('sub_group')->nullable();
            $table->string('guard_name')->default('web');
            $table->string('permission_context', 30);
            $table->timestamps();
        });
        Schema::create('employee_retention_requests', fn (Blueprint $table) => [$table->id(), $table->string('deduction_frequency')->nullable()]);
        Schema::create('employee_retention_settings', fn (Blueprint $table) => [$table->id(), $table->string('deduction_frequency')->nullable()]);
        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedTinyInteger('payroll_period');
            $table->string('status')->default('pending');
        });
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropIfExists('employee_retention_period_selections');
            Schema::dropIfExists('employee_retention_schedules');
            Schema::dropIfExists('employee_retention_settings');
            Schema::dropIfExists('employee_retention_requests');
            Schema::dropIfExists('retention_percentage_policies');
            Schema::dropIfExists('permissions');
        }
        parent::tearDown();
    }

    public function test_additive_retention_policy_migration_creates_atomic_schedule_and_snapshot_columns(): void
    {
        (require database_path('migrations/2026_09_19_000001_create_retention_percentage_policies_and_snapshots.php'))->up();

        self::assertTrue(Schema::hasTable('retention_percentage_policies'));
        self::assertTrue(Schema::hasColumn('employee_retention_requests', 'policy_minimum_percentage'));
        self::assertTrue(Schema::hasColumn('employee_retention_settings', 'payroll_coverage_type'));
        self::assertTrue(Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type'));
        self::assertTrue(Schema::hasTable('employee_retention_period_selections'));
        self::assertTrue(Schema::hasColumn('employee_retention_period_selections', 'payroll_period'));
        self::assertTrue(Schema::hasColumn('employee_retention_period_selections', 'employee_retention_setting_id'));
        self::assertSame('admin', DB::table('permissions')->where('name', 'transaction retention percentage policies manage')->value('permission_context'));

        DB::table('retention_percentage_policies')->insert([
            'scope_type' => 'fallback',
            'scope_key' => 'fallback',
            'minimum_percentage' => 1.0000,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        self::assertSame(1, DB::table('retention_percentage_policies')->count());

        DB::table('employee_retention_period_selections')->insert([
            'employee_retention_request_id' => 1,
            'payroll_coverage_type' => 'weekly',
            'payroll_period' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        self::assertSame(1, DB::table('employee_retention_period_selections')->where('payroll_period', 5)->count());
    }

    public function test_retention_migration_rolls_back_and_reapplies_on_disposable_mariadb(): void
    {
        $migration = require database_path('migrations/2026_09_19_000001_create_retention_percentage_policies_and_snapshots.php');
        $migration->up();

        self::assertTrue(Schema::hasTable('retention_percentage_policies'));
        self::assertTrue(Schema::hasTable('employee_retention_period_selections'));

        $migration->down();

        self::assertFalse(Schema::hasTable('retention_percentage_policies'));
        self::assertFalse(Schema::hasTable('employee_retention_period_selections'));
        self::assertFalse(Schema::hasColumn('employee_retention_requests', 'policy_source'));
        self::assertFalse(Schema::hasColumn('employee_retention_settings', 'payroll_coverage_type'));
        self::assertFalse(Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type'));

        $migration->up();

        self::assertTrue(Schema::hasTable('retention_percentage_policies'));
        self::assertTrue(Schema::hasTable('employee_retention_period_selections'));
        self::assertTrue(Schema::hasColumn('employee_retention_requests', 'policy_source'));
        self::assertTrue(Schema::hasColumn('employee_retention_settings', 'payroll_coverage_type'));
        self::assertTrue(Schema::hasColumn('employee_retention_schedules', 'payroll_coverage_type'));
    }

    public function test_retention_migration_refuses_rollback_after_policy_or_selection_use(): void
    {
        $migration = require database_path('migrations/2026_09_19_000001_create_retention_percentage_policies_and_snapshots.php');
        $migration->up();

        DB::table('retention_percentage_policies')->insert([
            'scope_type' => 'fallback',
            'scope_key' => 'fallback',
            'minimum_percentage' => 1.0000,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $migration->down();
            self::fail('Rollback should refuse to destroy configured policies.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('business history', $exception->getMessage());
        }

        DB::table('retention_percentage_policies')->delete();
        DB::table('employee_retention_period_selections')->insert([
            'employee_retention_request_id' => 1,
            'payroll_coverage_type' => 'weekly',
            'payroll_period' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $migration->down();
            self::fail('Rollback should refuse to destroy selected-period history.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('business history', $exception->getMessage());
        }

        self::assertTrue(Schema::hasTable('retention_percentage_policies'));
        self::assertTrue(Schema::hasTable('employee_retention_period_selections'));
    }

    public function test_period_selection_table_persists_non_contiguous_weekly_periods_and_rejects_duplicates_and_period_three(): void
    {
        $migration = require database_path('migrations/2026_09_19_000001_create_retention_percentage_policies_and_snapshots.php');
        $migration->up();

        DB::table('employee_retention_period_selections')->insert([
            [
                'employee_retention_request_id' => 1,
                'payroll_coverage_type' => 'weekly',
                'payroll_period' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'employee_retention_request_id' => 1,
                'payroll_coverage_type' => 'weekly',
                'payroll_period' => 7,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        self::assertSame([5, 7], DB::table('employee_retention_period_selections')
            ->where('employee_retention_request_id', 1)
            ->orderBy('payroll_period')
            ->pluck('payroll_period')
            ->map(fn ($period): int => (int) $period)
            ->all());

        try {
            DB::table('employee_retention_period_selections')->insert([
                'employee_retention_request_id' => 1,
                'payroll_coverage_type' => 'weekly',
                'payroll_period' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::fail('Duplicate request-period ownership should be rejected.');
        } catch (\Illuminate\Database\QueryException) {
            self::assertTrue(true);
        }

        try {
            DB::table('employee_retention_period_selections')->insert([
                'employee_retention_request_id' => 1,
                'payroll_coverage_type' => 'weekly',
                'payroll_period' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::fail('Period 3 should be rejected by the database constraint.');
        } catch (\Illuminate\Database\QueryException) {
            self::assertTrue(true);
        }
    }
}
