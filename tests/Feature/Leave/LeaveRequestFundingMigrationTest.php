<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class LeaveRequestFundingMigrationTest extends TestCase
{
    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Leave funding migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->increments('id');
        });

        $this->migration = require database_path('migrations/2026_09_18_000003_create_leave_request_funding_allocations_table.php');
    }

    public function test_migration_is_mariadb_safe_and_idempotent(): void
    {
        $this->migration->up();
        $this->migration->up();

        self::assertTrue(Schema::hasTable('leave_request_funding_allocations'));
        self::assertTrue(Schema::hasColumn('leave_request_funding_allocations', 'days'));
        self::assertSame('decimal', strtolower((string) Schema::getColumnType('leave_request_funding_allocations', 'days')));

        $indexes = collect(Schema::getIndexes('leave_request_funding_allocations'))
            ->pluck('name')
            ->all();
        self::assertContains('lrf_leave_stage_version_bucket_uq', $indexes);
        self::assertContains('lrf_idempotency_uq', $indexes);
        self::assertContains('lrf_leave_stage_status_idx', $indexes);
    }

    public function test_history_blocks_rollback_until_rows_are_removed(): void
    {
        $this->migration->up();
        DB::table('leave_request_funding_allocations')->insert([
            'leavefile_id' => 1,
            'stage' => 'requested',
            'version' => 1,
            'funding_kind' => 'unpaid',
            'bucket_key' => 'unpaid',
            'days' => 1.000,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);
        $this->migration->down();
    }

    public function test_empty_history_can_roll_back_cleanly(): void
    {
        $this->migration->up();
        $this->migration->down();

        self::assertFalse(Schema::hasTable('leave_request_funding_allocations'));
    }
}
