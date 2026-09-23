<?php

declare(strict_types=1);

namespace Tests\Feature\GovernmentLoan;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;
use Throwable;

final class GovernmentLoanActivationProcessorMigrationTest extends TestCase
{
    private const MIGRATION = '2026_09_23_000002_add_activation_processor_to_government_loans.php';

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Government Loan processor migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        Schema::create('muser', static function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->string('fullname')->nullable();
        });
        Schema::create('government_loans', static function (Blueprint $table): void {
            $table->id();
            $table->string('status', 40);
            $table->timestamp('activated_at')->nullable();
        });

        DB::table('muser')->insert(['id' => 7, 'fullname' => 'Activation Actor']);
        DB::table('government_loans')->insert([
            ['id' => 1, 'status' => 'active', 'activated_at' => '2026-09-20 10:00:00'],
            ['id' => 2, 'status' => 'active', 'activated_at' => '2026-09-21 10:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_apply_preserves_legacy_active_rows_without_backfill_and_enforces_nullable_user_fk(): void
    {
        $migration = $this->migration();
        $migration->up();

        self::assertSame('int(11)', DB::selectOne("SHOW COLUMNS FROM government_loans WHERE Field='activated_by_user_id'")->Type);
        self::assertSame('YES', DB::selectOne("SHOW COLUMNS FROM government_loans WHERE Field='activated_by_user_id'")->Null);
        self::assertSame(1, DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'government_loans')
            ->where('INDEX_NAME', 'gl_activated_by_user_idx')
            ->count());
        self::assertSame(1, DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'government_loans')
            ->where('CONSTRAINT_NAME', 'gl_activated_by_user_fk')
            ->where('REFERENCED_TABLE_NAME', 'muser')
            ->where('REFERENCED_COLUMN_NAME', 'id')
            ->count());
        self::assertSame(2, DB::table('government_loans')->count());
        self::assertSame(2, DB::table('government_loans')->whereNull('activated_by_user_id')->count());

        DB::table('government_loans')->insert([
            'id' => 3,
            'status' => 'active',
            'activated_at' => '2026-09-22 10:00:00',
            'activated_by_user_id' => 7,
        ]);
        self::assertSame(7, (int) DB::table('government_loans')->where('id', 3)->value('activated_by_user_id'));

        $this->assertWriteFails(static function (): void {
            DB::table('government_loans')->insert([
                'id' => 4,
                'status' => 'active',
                'activated_at' => '2026-09-23 10:00:00',
                'activated_by_user_id' => 999,
            ]);
        });

        DB::table('muser')->where('id', 7)->delete();
        self::assertNull(DB::table('government_loans')->where('id', 3)->value('activated_by_user_id'));
    }

    public function test_rollback_removes_only_processor_schema_and_reapply_succeeds(): void
    {
        $migration = $this->migration();
        $migration->up();
        DB::table('government_loans')->insert(['id' => 3, 'status' => 'pending_admin']);

        $migration->down();
        self::assertFalse(Schema::hasColumn('government_loans', 'activated_by_user_id'));
        self::assertSame(0, DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'government_loans')
            ->where('INDEX_NAME', 'gl_activated_by_user_idx')
            ->count());
        self::assertSame(0, DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'government_loans')
            ->where('CONSTRAINT_NAME', 'gl_activated_by_user_fk')
            ->count());
        self::assertSame(3, DB::table('government_loans')->count());
        self::assertSame('active', DB::table('government_loans')->where('id', 1)->value('status'));

        $migration->up();
        self::assertTrue(Schema::hasColumn('government_loans', 'activated_by_user_id'));
        self::assertSame(3, DB::table('government_loans')->count());
        self::assertSame(3, DB::table('government_loans')->whereNull('activated_by_user_id')->count());
    }

    private function migration(): object
    {
        return require database_path('migrations/'.self::MIGRATION);
    }

    private function assertWriteFails(callable $write): void
    {
        try {
            $write();
        } catch (Throwable) {
            self::assertTrue(true);
            return;
        }

        self::fail('The database accepted an invalid activation processor user.');
    }
}
