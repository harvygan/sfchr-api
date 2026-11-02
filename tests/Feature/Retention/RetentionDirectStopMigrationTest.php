<?php

declare(strict_types=1);

namespace Tests\Feature\Retention;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class RetentionDirectStopMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Direct Retention migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropIfExists('employee_retention_stop_requests');
        Schema::create('employee_retention_stop_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('status');
            $table->string('reference_no');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropIfExists('employee_retention_stop_requests');
        }

        parent::tearDown();
    }

    public function test_direct_stop_traceability_migration_is_additive_and_indexed(): void
    {
        $migration = require database_path('migrations/2026_11_02_000001_add_direct_stop_traceability_to_retention_stop_requests.php');
        $migration->up();

        self::assertTrue(Schema::hasColumn('employee_retention_stop_requests', 'origin'));
        self::assertTrue(Schema::hasColumn('employee_retention_stop_requests', 'direct_actor_user_id'));

        $indexes = collect(DB::select('SHOW INDEX FROM employee_retention_stop_requests'))
            ->pluck('Key_name')
            ->unique()
            ->values()
            ->all();
        self::assertContains('ersr_origin_idx', $indexes);
        self::assertContains('ersr_direct_actor_idx', $indexes);

        DB::table('employee_retention_stop_requests')->insert([
            'status' => 'approved',
            'reference_no' => 'ADMIN-STOP-MIGRATION',
            'origin' => 'admin_direct',
            'direct_actor_user_id' => 101,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertSame('admin_direct', DB::table('employee_retention_stop_requests')->value('origin'));
        self::assertSame(101, (int) DB::table('employee_retention_stop_requests')->value('direct_actor_user_id'));

        $migration->down();
        self::assertTrue(Schema::hasColumn('employee_retention_stop_requests', 'origin'));
        self::assertTrue(Schema::hasColumn('employee_retention_stop_requests', 'direct_actor_user_id'));
        self::assertSame(1, DB::table('employee_retention_stop_requests')->count());
    }
}
