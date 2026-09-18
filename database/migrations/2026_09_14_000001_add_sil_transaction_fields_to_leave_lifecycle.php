<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BUCKET_CHECK = 'leavefile_credit_bucket_chk';

    /**
     * BINARY is intentional: leavefile inherits a case-insensitive collation,
     * but persisted bucket identities are canonical lowercase values.
     */
    private const BUCKET_CHECK_EXPRESSION = "leave_credit_bucket IS NULL OR BINARY leave_credit_bucket IN ('vl','sl','sil')";

    public function up(): void
    {
        LeaveCreditSchema::requireTables(['leavefile', 'leavehrapp', 'leaveconsume']);
        $this->assertReferenceColumns();

        LeaveCreditSchema::ensureColumn(
            'leavefile',
            'silnoday',
            static fn (Blueprint $table): mixed => $table->decimal('silnoday', 10, 3)->nullable()->default(0),
            ['data_type' => 'decimal', 'precision' => 10, 'scale' => 3, 'nullable' => true, 'default' => '0.000'],
        );
        LeaveCreditSchema::ensureColumn(
            'leavefile',
            'remsilnoday',
            static fn (Blueprint $table): mixed => $table->decimal('remsilnoday', 11, 3)->nullable()->default(0),
            ['data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000'],
        );
        LeaveCreditSchema::ensureColumn(
            'leavefile',
            'leave_credit_bucket',
            static fn (Blueprint $table): mixed => $table->string('leave_credit_bucket', 3)->nullable()->default(null),
            ['data_type' => 'varchar', 'length' => 3, 'nullable' => true, 'default' => null],
        );
        LeaveCreditSchema::ensureColumn(
            'leavehrapp',
            'silapp',
            static fn (Blueprint $table): mixed => $table->decimal('silapp', 11, 3)->nullable()->default(0),
            ['data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000'],
        );
        LeaveCreditSchema::ensureColumn(
            'leaveconsume',
            'sil',
            static fn (Blueprint $table): mixed => $table->decimal('sil', 11, 3)->nullable()->default(0),
            ['data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000'],
        );

        $this->ensureBucketCheck();
    }

    public function down(): void
    {
        if (! Schema::hasTable('leavefile')
            && ! Schema::hasTable('leavehrapp')
            && ! Schema::hasTable('leaveconsume')) {
            return;
        }

        $this->assertBucketCheckIfPresent();
        $this->assertNoMeaningfulPhase2Data();

        if (self::hasCheck()) {
            DB::statement('ALTER TABLE `leavefile` DROP CONSTRAINT `'.self::BUCKET_CHECK.'`');
            if (self::hasCheck()) {
                throw new RuntimeException('Could not remove leavefile bucket CHECK constraint safely.');
            }
        }

        $this->dropColumnIfPresent('leavefile', 'leave_credit_bucket');
        $this->dropColumnIfPresent('leavefile', 'remsilnoday');
        $this->dropColumnIfPresent('leavefile', 'silnoday');
        $this->dropColumnIfPresent('leavehrapp', 'silapp');
        $this->dropColumnIfPresent('leaveconsume', 'sil');
    }

    private function assertReferenceColumns(): void
    {
        $this->assertColumnDefinition('leavefile', 'slnoday', [
            'data_type' => 'decimal', 'precision' => 10, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leavefile', 'vlnoday', [
            'data_type' => 'decimal', 'precision' => 10, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leavefile', 'remslnoday', [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leavefile', 'remvlnoday', [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leavehrapp', 'slapp', [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leavehrapp', 'vlapp', [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leaveconsume', 'sl', [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
        $this->assertColumnDefinition('leaveconsume', 'vl', [
            'data_type' => 'decimal', 'precision' => 11, 'scale' => 3, 'nullable' => true, 'default' => '0.000',
        ]);
    }

    private function ensureBucketCheck(): void
    {
        if (! self::hasCheck()) {
            DB::statement(
                'ALTER TABLE `leavefile` ADD CONSTRAINT `'.self::BUCKET_CHECK.'` CHECK ('.self::BUCKET_CHECK_EXPRESSION.')'
            );
        }

        $this->assertBucketCheckIfPresent();
    }

    private function assertBucketCheckIfPresent(): void
    {
        $row = DB::selectOne(
            'SELECT cc.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS cc JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA = cc.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME = cc.CONSTRAINT_NAME AND tc.TABLE_NAME = cc.TABLE_NAME WHERE cc.CONSTRAINT_SCHEMA = DATABASE() AND cc.CONSTRAINT_NAME = ? AND tc.TABLE_NAME = ? AND tc.CONSTRAINT_TYPE = \'CHECK\' LIMIT 1',
            [self::BUCKET_CHECK, 'leavefile'],
        );

        if ($row === null) {
            return;
        }

        if (self::normalizeCheck((string) $row->CHECK_CLAUSE) !== self::normalizeCheck(self::BUCKET_CHECK_EXPRESSION)) {
            throw new RuntimeException('Incompatible or missing CHECK constraint [leavefile.'.self::BUCKET_CHECK.'] found.');
        }
    }

    private static function hasCheck(): bool
    {
        return DB::selectOne(
            'SELECT 1 AS present FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'CHECK\' LIMIT 1',
            ['leavefile', self::BUCKET_CHECK],
        ) !== null;
    }

    private function assertNoMeaningfulPhase2Data(): void
    {
        $guards = [
            ['leavefile', 'silnoday', 'amount'],
            ['leavefile', 'remsilnoday', 'amount'],
            ['leavefile', 'leave_credit_bucket', 'bucket'],
            ['leavehrapp', 'silapp', 'amount'],
            ['leaveconsume', 'sil', 'amount'],
        ];

        foreach ($guards as [$table, $column, $kind]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $query = DB::table($table);
            if ($kind === 'bucket') {
                $meaningful = $query->whereNotNull($column)->exists();
            } else {
                $meaningful = $query->whereRaw('COALESCE(`'.$column.'`, 0) <> 0')->exists();
            }

            if ($meaningful) {
                throw new RuntimeException(
                    "Cannot roll back Phase 2 transaction column [{$table}.{$column}] while meaningful data exists."
                );
            }
        }
    }

    private function dropColumnIfPresent(string $table, string $column): void
    {
        if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
            Schema::table($table, static fn (Blueprint $blueprint): mixed => $blueprint->dropColumn($column));
        }
    }

    /** @param array<string, mixed> $expected */
    private function assertColumnDefinition(string $table, string $column, array $expected): void
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, IS_NULLABLE, COLUMN_TYPE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
            [$table, $column],
        );

        if ($row === null) {
            throw new RuntimeException("Required reference column [{$table}.{$column}] is missing.");
        }

        $problems = [];
        if (isset($expected['data_type']) && strtolower((string) $row->DATA_TYPE) !== strtolower((string) $expected['data_type'])) {
            $problems[] = 'type';
        }
        if (array_key_exists('length', $expected) && (int) $row->CHARACTER_MAXIMUM_LENGTH !== (int) $expected['length']) {
            $problems[] = 'length';
        }
        if (array_key_exists('precision', $expected) && (int) $row->NUMERIC_PRECISION !== (int) $expected['precision']) {
            $problems[] = 'precision';
        }
        if (array_key_exists('scale', $expected) && (int) $row->NUMERIC_SCALE !== (int) $expected['scale']) {
            $problems[] = 'scale';
        }
        if (array_key_exists('nullable', $expected) && ((string) $row->IS_NULLABLE === 'YES') !== (bool) $expected['nullable']) {
            $problems[] = 'nullability';
        }
        if (array_key_exists('default', $expected) && self::normalizeDefault($row->COLUMN_DEFAULT) !== self::normalizeDefault($expected['default'])) {
            $problems[] = 'default';
        }

        if ($problems !== []) {
            throw new RuntimeException(
                sprintf('Incompatible reference column [%s.%s] found (%s).', $table, $column, implode(', ', $problems))
            );
        }
    }

    private static function normalizeDefault(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        return strtolower(trim((string) $value, " '\""));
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

        // MariaDB exposes BINARY comparisons as CAST(... AS CHAR CHARACTER
        // SET binary) through information_schema. Treat that representation
        // as the same narrow binary comparison used by the migration.
        return str_replace(
            'castleave_credit_bucketascharcharsetbinary',
            'binaryleave_credit_bucket',
            $normalized,
        );
    }
};
