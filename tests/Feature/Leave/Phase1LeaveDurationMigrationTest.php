<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;
use Throwable;

final class Phase1LeaveDurationMigrationTest extends TestCase
{
    private const MIGRATION = '2026_09_23_000001_add_phase1_leave_duration_to_leavefile.php';
    private const CHECK = 'leavefile_duration_type_chk';

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Phase 1 duration migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        Schema::create('leavefile', static function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid');
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            $table->string('noworkday', 10)->nullable();
            $table->tinyInteger('appday')->nullable();
            $table->tinyInteger('appwpay')->nullable();
            $table->tinyInteger('appother')->nullable();
            $table->tinyInteger('apprec')->nullable();
            $table->tinyInteger('hrrev')->nullable();
        });

        DB::table('leavefile')->insert([
            ['id' => 1, 'emid' => 10, 'dincfdate' => '2026-09-24', 'dinctdate' => '2026-09-24', 'noworkday' => '1', 'appday' => 1, 'appwpay' => 0, 'appother' => 0, 'apprec' => 1, 'hrrev' => 1],
            ['id' => 2, 'emid' => 10, 'dincfdate' => '2026-09-25', 'dinctdate' => '2026-09-25', 'noworkday' => '1.000', 'appday' => 1, 'appwpay' => 0, 'appother' => 0, 'apprec' => 1, 'hrrev' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_apply_preserves_legacy_rows_supports_half_days_and_reapply(): void
    {
        $migration = $this->migration();
        $migration->up();

        self::assertTrue(Schema::hasColumn('leavefile', 'duration_type'));
        self::assertSame('whole_day', DB::table('leavefile')->where('id', 1)->value('duration_type'));
        self::assertSame(2, DB::table('leavefile')->count());
        self::assertSame('decimal', strtolower(Schema::getColumnType('leavefile', 'noworkday')));
        self::assertSame('decimal', strtolower(Schema::getColumnType('leavefile', 'appday')));

        DB::table('leavefile')->insert([
            'emid' => 11,
            'dincfdate' => '2026-09-26',
            'dinctdate' => '2026-09-26',
            'noworkday' => '0.500',
            'duration_type' => 'first_half',
            'appday' => '0.500',
            'appwpay' => '0.000',
            'appother' => '0.000',
        ]);

        $this->assertWriteFails(static function (): void {
            DB::table('leavefile')->insert([
                'emid' => 12,
                'noworkday' => '1.000',
                'duration_type' => 'am',
            ]);
        });

        $exception = $this->captureException(fn (): mixed => $migration->down());
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('non-whole-day historical values exist', $exception->getMessage());

        DB::table('leavefile')->where('emid', 11)->delete();
        $migration->down();
        self::assertFalse(Schema::hasColumn('leavefile', 'duration_type'));
        self::assertSame(2, DB::table('leavefile')->count());

        $migration->up();
        self::assertTrue(Schema::hasColumn('leavefile', 'duration_type'));
        self::assertSame(2, DB::table('leavefile')->count());
    }

    public function test_up_rejects_non_numeric_legacy_noworkday_without_partial_schema_change(): void
    {
        DB::table('leavefile')->where('id', 1)->update(['noworkday' => 'unknown']);

        $exception = $this->captureException(fn (): mixed => $this->migration()->up());

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('incompatible existing value', strtolower($exception->getMessage()));
        self::assertFalse(Schema::hasColumn('leavefile', 'duration_type'));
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

        self::fail('The database accepted an invalid duration value.');
    }

    private function captureException(callable $operation): ?Throwable
    {
        try {
            $operation();
        } catch (Throwable $exception) {
            return $exception;
        }

        return null;
    }
}
