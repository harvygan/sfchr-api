<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\LeaveFile;
use App\Models\Leaveconsume;
use App\Models\Leavehrapp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;
use Throwable;

final class LeaveCreditSilTransactionMigrationTest extends TestCase
{
    private const MIGRATION = '2026_09_14_000001_add_sil_transaction_fields_to_leave_lifecycle.php';
    private const CHECK = 'leavefile_credit_bucket_chk';

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('SIL transaction migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createLegacyFixture();
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_normal_up_adds_exact_schema_and_defaults_without_rewriting_legacy_rows(): void
    {
        $before = $this->legacyFingerprint();

        $this->migration()->up();

        self::assertSame($before, $this->legacyFingerprint());
        self::assertColumn('leavefile', 'silnoday', 'decimal', 10, 3, true, '0.000');
        self::assertColumn('leavefile', 'remsilnoday', 'decimal', 11, 3, true, '0.000');
        self::assertColumn('leavefile', 'leave_credit_bucket', 'varchar', 3, null, true, null);
        self::assertColumn('leavehrapp', 'silapp', 'decimal', 11, 3, true, '0.000');
        self::assertColumn('leaveconsume', 'sil', 'decimal', 11, 3, true, '0.000');
        self::assertSame(0.0, (float) DB::table('leavefile')->value('silnoday'));
        self::assertSame(0.0, (float) DB::table('leavefile')->value('remsilnoday'));
        self::assertNull(DB::table('leavefile')->value('leave_credit_bucket'));
        self::assertSame(0.0, (float) DB::table('leavehrapp')->value('silapp'));
        self::assertSame(0.0, (float) DB::table('leaveconsume')->value('sil'));
        $this->assertBucketCheck();
    }

    public function test_bucket_check_accepts_only_null_and_lowercase_canonical_values(): void
    {
        $this->migration()->up();

        foreach ([null, 'vl', 'sl', 'sil'] as $bucket) {
            DB::table('leavefile')->insert(['emid' => 100 + count(DB::table('leavefile')->get()), 'leave_credit_bucket' => $bucket]);
        }

        foreach (['forced', 'abc', '', 'VL', 'SL', 'SIL'] as $bucket) {
            $this->assertWriteFails(static function () use ($bucket): void {
                DB::table('leavefile')->insert(['emid' => 999, 'leave_credit_bucket' => $bucket]);
            });
        }
    }

    public function test_up_is_safe_when_all_columns_exist_but_check_is_missing(): void
    {
        $this->addAllPhase2Columns();

        $this->migration()->up();

        $this->assertBucketCheck();
        self::assertSame(1, $this->constraintCount());
    }

    public function test_up_is_idempotent_when_schema_is_already_effective(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertBucketCheck();
        self::assertSame(1, $this->constraintCount());
    }

    public function test_up_reconciles_compatible_partial_columns(): void
    {
        Schema::table('leavefile', static function (Blueprint $table): void {
            $table->decimal('silnoday', 10, 3)->nullable()->default(0);
            $table->decimal('remsilnoday', 11, 3)->nullable()->default(0);
        });
        Schema::table('leavehrapp', static function (Blueprint $table): void {
            $table->decimal('silapp', 11, 3)->nullable()->default(0);
        });

        $this->migration()->up();

        self::assertTrue(Schema::hasColumn('leavefile', 'leave_credit_bucket'));
        self::assertTrue(Schema::hasColumn('leaveconsume', 'sil'));
        $this->assertBucketCheck();
    }

    public function test_up_reconciles_a_single_existing_sil_column(): void
    {
        Schema::table('leavefile', static function (Blueprint $table): void {
            $table->decimal('silnoday', 10, 3)->nullable()->default(0);
        });

        $this->migration()->up();

        self::assertTrue(Schema::hasColumn('leavefile', 'remsilnoday'));
        self::assertTrue(Schema::hasColumn('leavefile', 'leave_credit_bucket'));
        self::assertTrue(Schema::hasColumn('leavehrapp', 'silapp'));
        self::assertTrue(Schema::hasColumn('leaveconsume', 'sil'));
        $this->assertBucketCheck();
    }

    public function test_up_rejects_incompatible_existing_column(): void
    {
        Schema::table('leavefile', static function (Blueprint $table): void {
            $table->decimal('silnoday', 11, 3)->nullable()->default(0);
        });

        $exception = $this->captureException(fn (): mixed => $this->migration()->up());

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('Incompatible existing column [leavefile.silnoday]', $exception->getMessage());
        self::assertFalse(Schema::hasColumn('leavefile', 'leave_credit_bucket'));
    }

    public function test_up_rejects_wrong_existing_bucket_check_without_replacing_it(): void
    {
        $this->addAllPhase2Columns();
        DB::statement('ALTER TABLE `leavefile` ADD CONSTRAINT `'.self::CHECK.'` CHECK (leave_credit_bucket IS NULL OR leave_credit_bucket IN (\'vl\',\'sl\',\'sil\'))');

        $exception = $this->captureException(fn (): mixed => $this->migration()->up());

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('Incompatible or missing CHECK constraint', $exception->getMessage());
        self::assertSame(1, $this->constraintCount());
        self::assertStringContainsString("'vl'", $this->checkClause());
    }

    public function test_clean_down_removes_only_phase2_schema(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->down();

        foreach ([
            ['leavefile', 'silnoday'], ['leavefile', 'remsilnoday'], ['leavefile', 'leave_credit_bucket'],
            ['leavehrapp', 'silapp'], ['leaveconsume', 'sil'],
        ] as [$table, $column]) {
            self::assertFalse(Schema::hasColumn($table, $column));
        }
        self::assertTrue(Schema::hasColumn('leavefile', 'vlnoday'));
        self::assertTrue(Schema::hasColumn('leavefile', 'slnoday'));
        self::assertTrue(Schema::hasColumn('leavehrapp', 'vlapp'));
        self::assertTrue(Schema::hasColumn('leavehrapp', 'slapp'));
        self::assertTrue(Schema::hasColumn('leaveconsume', 'vl'));
        self::assertTrue(Schema::hasColumn('leaveconsume', 'sl'));
        self::assertSame(0, $this->constraintCount());
    }

    public function test_down_blocks_non_null_bucket_identity_even_when_amounts_are_zero(): void
    {
        $migration = $this->migration();
        $migration->up();

        foreach (['vl', 'sl', 'sil'] as $bucket) {
            DB::table('leavefile')->where('id', 1)->update(['leave_credit_bucket' => $bucket]);
            $exception = $this->captureException(fn (): mixed => $migration->down());
            self::assertInstanceOf(RuntimeException::class, $exception);
            self::assertStringContainsString('leavefile.leave_credit_bucket', $exception->getMessage());
            DB::table('leavefile')->where('id', 1)->update(['leave_credit_bucket' => null]);
        }
    }

    public function test_down_blocks_each_nonzero_sil_amount(): void
    {
        $cases = [
            ['leavefile', 'silnoday'],
            ['leavefile', 'remsilnoday'],
            ['leavehrapp', 'silapp'],
            ['leaveconsume', 'sil'],
        ];

        foreach ($cases as [$table, $column]) {
            $this->migration()->up();
            DB::table($table)->where($table === 'leaveconsume' ? 'int' : 'id', 1)->update([$column => '1.000']);
            $exception = $this->captureException(fn (): mixed => $this->migration()->down());
            self::assertInstanceOf(RuntimeException::class, $exception);
            self::assertStringContainsString("{$table}.{$column}", $exception->getMessage());
            Schema::dropAllTables();
            $this->createLegacyFixture();
        }
    }

    public function test_down_reconciles_a_partial_safe_state(): void
    {
        $migration = $this->migration();
        $migration->up();
        DB::statement('ALTER TABLE `leavefile` DROP CONSTRAINT `'.self::CHECK.'`');
        Schema::table('leaveconsume', static fn (Blueprint $table): mixed => $table->dropColumn('sil'));

        $migration->down();

        self::assertFalse(Schema::hasColumn('leavefile', 'leave_credit_bucket'));
        self::assertFalse(Schema::hasColumn('leaveconsume', 'sil'));
        self::assertTrue(Schema::hasColumn('leavefile', 'vlnoday'));
    }

    public function test_down_rejects_wrong_bucket_check_without_dropping_schema(): void
    {
        $migration = $this->migration();
        $migration->up();
        DB::statement('ALTER TABLE `leavefile` DROP CONSTRAINT `'.self::CHECK.'`');
        DB::statement('ALTER TABLE `leavefile` ADD CONSTRAINT `'.self::CHECK.'` CHECK (leave_credit_bucket IS NULL OR leave_credit_bucket IN (\'vl\',\'sl\'))');

        $exception = $this->captureException(fn (): mixed => $migration->down());

        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertStringContainsString('Incompatible or missing CHECK constraint', $exception->getMessage());
        self::assertTrue(Schema::hasColumn('leavefile', 'leave_credit_bucket'));
        self::assertTrue(Schema::hasColumn('leaveconsume', 'sil'));
    }

    public function test_deployment_shape_moves_from_125_to_126_and_back_cleanly(): void
    {
        Schema::create('migrations', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });
        $rows = [];
        for ($i = 1; $i <= 125; $i++) {
            $rows[] = ['migration' => 'frozen_'.$i, 'batch' => 1];
        }
        DB::table('migrations')->insert($rows);

        $migration = $this->migration();
        $migration->up();
        DB::table('migrations')->insert(['migration' => pathinfo(self::MIGRATION, PATHINFO_FILENAME), 'batch' => 2]);
        self::assertSame(126, DB::table('migrations')->count());
        $this->assertBucketCheck();

        $migration->down();
        DB::table('migrations')->where('migration', pathinfo(self::MIGRATION, PATHINFO_FILENAME))->delete();
        self::assertSame(125, DB::table('migrations')->count());
        self::assertFalse(Schema::hasColumn('leavefile', 'leave_credit_bucket'));
    }

    public function test_legacy_null_bucket_contract_is_structural_only(): void
    {
        $this->migration()->up();

        self::assertSame(0, DB::table('leavefile')->whereNotNull('leave_credit_bucket')->count());
        self::assertFalse(Schema::hasColumn('leavefile', 'leave_credit_domain_version'));
        foreach (['leavefile', 'leavehrapp', 'leaveconsume'] as $table) {
            $columns = array_map('strtolower', Schema::getColumnListing($table));
            self::assertSame([], array_values(array_filter($columns, static fn (string $column): bool => str_contains($column, 'forced'))));
        }
    }

    public function test_models_expose_sil_fields_without_client_bucket_mass_assignment(): void
    {
        $this->migration()->up();

        self::assertSame('float', (new LeaveFile())->getCasts()['silnoday']);
        self::assertSame('float', (new LeaveFile())->getCasts()['remsilnoday']);
        self::assertNotContains('silnoday', (new LeaveFile())->getFillable());
        self::assertNotContains('remsilnoday', (new LeaveFile())->getFillable());
        self::assertNotContains('leave_credit_bucket', (new LeaveFile())->getFillable());

        self::assertSame('float', (new Leavehrapp())->getCasts()['silapp']);
        self::assertNotContains('silapp', (new Leavehrapp())->getFillable());

        self::assertSame('float', (new Leaveconsume())->getCasts()['sil']);
        self::assertNotContains('sil', (new Leaveconsume())->getFillable());
    }

    private function migration(): object
    {
        return require database_path('migrations/'.self::MIGRATION);
    }

    private function createLegacyFixture(): void
    {
        Schema::create('leavefile', static function (Blueprint $table): void {
            $table->charset('latin1');
            $table->collation('latin1_swedish_ci');
            $table->increments('id');
            $table->integer('emid');
            $table->tinyInteger('modleave')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->decimal('slnoday', 10, 3)->nullable()->default(0);
            $table->decimal('vlnoday', 10, 3)->nullable()->default(0);
            $table->decimal('remslnoday', 11, 3)->nullable()->default(0);
            $table->decimal('remvlnoday', 11, 3)->nullable()->default(0);
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
        });
        Schema::create('leavehrapp', static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('leavefile')->nullable();
            $table->decimal('slapp', 11, 3)->nullable()->default(0);
            $table->decimal('vlapp', 11, 3)->nullable()->default(0);
        });
        Schema::create('leaveconsume', static function (Blueprint $table): void {
            $table->increments('int');
            $table->integer('leavefile')->nullable();
            $table->date('datefile')->nullable();
            $table->decimal('sl', 11, 3)->nullable()->default(0);
            $table->decimal('vl', 11, 3)->nullable()->default(0);
            $table->date('dateeffect')->nullable();
            $table->integer('emid')->nullable();
        });

        DB::table('leavefile')->insert([
            'id' => 1, 'emid' => 101, 'modleave' => 4, 'filingdate' => '2026-09-01',
            'dincfdate' => '2026-09-10', 'slnoday' => '0.500', 'vlnoday' => '1.000',
            'remslnoday' => '2.000', 'remvlnoday' => '3.000', 'apprec' => 1, 'hrrev' => 0,
        ]);
        DB::table('leavehrapp')->insert([
            'id' => 1, 'leavefile' => 1, 'slapp' => '0.500', 'vlapp' => '1.000',
        ]);
        DB::table('leaveconsume')->insert([
            'int' => 1, 'leavefile' => 1, 'datefile' => '2026-09-01', 'sl' => '0.500',
            'vl' => '1.000', 'dateeffect' => '2026-09-10', 'emid' => 101,
        ]);
    }

    private function addAllPhase2Columns(): void
    {
        Schema::table('leavefile', static function (Blueprint $table): void {
            $table->decimal('silnoday', 10, 3)->nullable()->default(0);
            $table->decimal('remsilnoday', 11, 3)->nullable()->default(0);
            $table->string('leave_credit_bucket', 3)->nullable()->default(null);
        });
        Schema::table('leavehrapp', static fn (Blueprint $table): mixed => $table->decimal('silapp', 11, 3)->nullable()->default(0));
        Schema::table('leaveconsume', static fn (Blueprint $table): mixed => $table->decimal('sil', 11, 3)->nullable()->default(0));
    }

    /** @return array<string, mixed> */
    private function legacyFingerprint(): array
    {
        return [
            'leavefile' => (array) DB::table('leavefile')->first(['modleave', 'slnoday', 'vlnoday', 'remslnoday', 'remvlnoday', 'apprec', 'hrrev']),
            'leavehrapp' => (array) DB::table('leavehrapp')->first(['slapp', 'vlapp']),
            'leaveconsume' => (array) DB::table('leaveconsume')->first(['sl', 'vl', 'dateeffect', 'emid']),
        ];
    }

    private function assertBucketCheck(): void
    {
        $clause = $this->checkClause();
        self::assertNotNull($clause);
        self::assertSame(
            $this->normalizeCheck("leave_credit_bucket IS NULL OR BINARY leave_credit_bucket IN ('vl','sl','sil')"),
            $this->normalizeCheck($clause),
        );
    }

    private function checkClause(): ?string
    {
        $row = DB::selectOne(
            'SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?',
            [self::CHECK],
        );

        return $row === null ? null : (string) $row->CHECK_CLAUSE;
    }

    private function constraintCount(): int
    {
        return (int) DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'leavefile')
            ->where('CONSTRAINT_NAME', self::CHECK)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->count();
    }

    private function assertWriteFails(callable $write): void
    {
        try {
            $write();
        } catch (Throwable) {
            self::assertTrue(true);
            return;
        }

        self::fail('Expected canonical bucket CHECK constraint to reject the value.');
    }

    private function captureException(callable $callback): RuntimeException
    {
        try {
            $callback();
        } catch (RuntimeException $exception) {
            return $exception;
        }

        self::fail('Expected migration operation to throw RuntimeException.');
    }

    private static function normalizeCheck(string $expression): string
    {
        $parts = preg_split("/('(?:''|[^'])*')/", $expression, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $part = strtolower($part);
            }
            $parts[$index] = preg_replace('/[`\s()]/', '', $part) ?? $part;
        }

        $normalized = implode('', $parts);

        return str_replace(
            'castleave_credit_bucketascharcharsetbinary',
            'binaryleave_credit_bucket',
            $normalized,
        );
    }

    private static function assertColumn(
        string $table,
        string $column,
        string $type,
        ?int $precision,
        ?int $scale,
        bool $nullable,
        ?string $default,
    ): void {
        $row = DB::selectOne(
            'SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column],
        );

        self::assertNotNull($row);
        self::assertSame($type, strtolower((string) $row->DATA_TYPE));
        if ($type === 'varchar') {
            self::assertSame($precision, $row->CHARACTER_MAXIMUM_LENGTH === null ? null : (int) $row->CHARACTER_MAXIMUM_LENGTH);
            self::assertNull($row->NUMERIC_PRECISION);
            self::assertNull($row->NUMERIC_SCALE);
        } else {
            self::assertSame($precision, (int) $row->NUMERIC_PRECISION);
            self::assertSame($scale, (int) $row->NUMERIC_SCALE);
        }
        self::assertSame($nullable ? 'YES' : 'NO', (string) $row->IS_NULLABLE);
        $actualDefault = $row->COLUMN_DEFAULT === null || strtolower((string) $row->COLUMN_DEFAULT) === 'null'
            ? null
            : ($type === 'decimal'
                ? number_format((float) $row->COLUMN_DEFAULT, 3, '.', '')
                : (string) $row->COLUMN_DEFAULT);
        self::assertSame($default, $actualDefault, $table.'.'.$column.' default');
    }
}
