<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class CodevMigrationUpgradeContractTest extends TestCase
{
    private array $migrations;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Migration integration requires disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createFrozen136Prerequisites();
        $this->migrations = [
            require database_path('migrations/2026_09_15_000001_add_schedule_period_to_employee_benefits.php'),
            require database_path('migrations/2026_09_15_000001_create_events_table.php'),
            require database_path('migrations/2026_09_15_000002_create_event_assignments_table.php'),
            require database_path('migrations/2026_09_18_000001_create_mobile_api_tokens_table.php'),
            require database_path('migrations/2026_09_18_000002_create_mobile_attendance_requests_table.php'),
        ];
    }

    public function test_frozen_136_prerequisites_upgrade_idempotently_to_integrated_schema(): void
    {
        foreach ($this->migrations as $migration) {
            $migration->up();
        }
        foreach ($this->migrations as $migration) {
            $migration->up();
        }

        self::assertTrue(Schema::hasColumn('embenefit', 'schedtype'));
        self::assertTrue(Schema::hasTable('events'));
        self::assertTrue(Schema::hasTable('event_assignments'));
        self::assertTrue(Schema::hasTable('mobile_api_tokens'));
        self::assertTrue(Schema::hasTable('mobile_attendance_requests'));
        self::assertSame(1, DB::table('permissions')->where('name', 'view events')->count());
        self::assertSame(1, DB::table('permissions')->where('name', 'create events')->count());
    }

    public function test_integrated_additions_down_cleanly_and_mobile_history_guard_blocks_data_loss(): void
    {
        foreach ($this->migrations as $migration) {
            $migration->up();
        }

        $this->migrations[4]->down();
        $this->migrations[3]->down();
        self::assertFalse(Schema::hasTable('mobile_attendance_requests'));
        self::assertFalse(Schema::hasTable('mobile_api_tokens'));

        $this->migrations[2]->down();
        $this->migrations[1]->down();
        $this->migrations[0]->down();
        self::assertFalse(Schema::hasTable('event_assignments'));
        self::assertFalse(Schema::hasTable('events'));
        self::assertFalse(Schema::hasColumn('embenefit', 'schedtype'));
        self::assertSame(1, DB::table('permissions')->where('name', 'view events')->count());
    }

    public function test_mobile_token_and_attendance_down_migrations_refuse_existing_history(): void
    {
        foreach ($this->migrations as $migration) {
            $migration->up();
        }
        DB::table('mobile_api_tokens')->insert([
            'user_id' => 1,
            'employee_id' => null,
            'token_hash' => hash('sha256', 'migration-guard'),
            'expires_at' => now()->addDay(),
        ]);
        DB::table('mobile_attendance_requests')->insert([
            'user_id' => 1,
            'employee_id' => 1,
            'idempotency_key' => 'migration-guard',
            'attendance_date' => now()->toDateString(),
            'field' => 'amin',
            'payload_hash' => hash('sha256', 'migration-guard-payload'),
        ]);

        $this->expectException(RuntimeException::class);
        $this->migrations[3]->down();
    }

    private function createFrozen136Prerequisites(): void
    {
        Schema::create('embenefit', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('emid');
            $table->unsignedBigInteger('benefitid');
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->string('fname')->nullable();
            $table->string('group')->nullable();
            $table->string('sub_group')->nullable();
            $table->string('sub_name')->nullable();
            $table->string('permission_context')->nullable();
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->boolean('is_employee_role')->default(false);
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
    }
}
