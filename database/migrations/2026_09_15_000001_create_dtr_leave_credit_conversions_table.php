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
        if (! Schema::hasTable('dtr_leave_credit_conversions')) {
            Schema::create('dtr_leave_credit_conversions', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('source_record_id');
                $table->unsignedInteger('employee_id');
                $table->string('employee_dtr_id', 64);
                $table->date('source_date');
                $table->unsignedSmallInteger('credit_year');
                $table->unsignedTinyInteger('credit_month');
                $table->string('credit_cutoff', 8);
                $table->string('posting_mode', 20);
                $table->string('bucket', 3)->nullable();
                $table->unsignedInteger('late_minutes');
                $table->unsignedInteger('scheduled_workday_minutes')->nullable();
                $table->decimal('leave_units', 10, 3)->nullable();
                $table->unsignedTinyInteger('domain_version')->nullable();
                $table->unsignedBigInteger('snapshot_id')->nullable();
                $table->unsignedInteger('actor_id')->nullable();
                $table->string('status', 16)->default('active');
                $table->unsignedBigInteger('reversal_of_id')->nullable();
                $table->char('posting_fingerprint', 64)->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->timestamps();

                $table->index(['source_record_id', 'status'], 'dlcc_source_status_idx');
                $table->index(['employee_dtr_id', 'credit_year', 'status'], 'dlcc_employee_year_idx');
                $table->index(['employee_id', 'source_date'], 'dlcc_employee_date_idx');
                $table->unique('posting_fingerprint', 'dlcc_fingerprint_uq');
            });
        }

        $this->ensurePrimaryId();
        $this->ensureColumn('source_record_id', 'integer', 10, null, false, null, true);
        $this->ensureColumn('employee_id', 'integer', 10, null, false, null, true);
        $this->ensureColumn('employee_dtr_id', 'varchar', null, 64, false, null, false);
        $this->ensureColumn('source_date', 'date', null, null, false, null, false);
        $this->ensureColumn('credit_year', 'smallint', 5, null, false, null, true);
        $this->ensureColumn('credit_month', 'tinyint', 3, null, false, null, true);
        $this->ensureColumn('credit_cutoff', 'varchar', null, 8, false, null, false);
        $this->ensureColumn('posting_mode', 'varchar', null, 20, false, null, false);
        $this->ensureColumn('bucket', 'varchar', null, 3, true, null, false);
        $this->ensureColumn('late_minutes', 'integer', 10, null, false, null, true);
        $this->ensureColumn('scheduled_workday_minutes', 'integer', 10, null, true, null, true);
        $this->ensureColumn('leave_units', 'decimal', 10, 3, true, null, false);
        $this->ensureColumn('domain_version', 'tinyint', 3, null, true, null, true);
        $this->ensureColumn('snapshot_id', 'bigint', 20, null, true, null, true);
        $this->ensureColumn('actor_id', 'integer', 10, null, true, null, true);
        $this->ensureColumn('status', 'varchar', null, 16, false, 'active', false);
        $this->ensureColumn('reversal_of_id', 'bigint', 20, null, true, null, true);
        $this->ensureColumn('posting_fingerprint', 'char', null, 64, true, null, false);
        $this->ensureColumn('voided_at', 'timestamp', null, null, true, null, false);
        $this->ensureColumn('created_at', 'timestamp', null, null, true, null, false);
        $this->ensureColumn('updated_at', 'timestamp', null, null, true, null, false);

        $this->ensureIndex('dlcc_source_status_idx', ['source_record_id', 'status']);
        $this->ensureIndex('dlcc_employee_year_idx', ['employee_dtr_id', 'credit_year', 'status']);
        $this->ensureIndex('dlcc_employee_date_idx', ['employee_id', 'source_date']);
        $this->ensureIndex('dlcc_fingerprint_uq', ['posting_fingerprint'], true);

        $checkClause = $this->checkClause('dlcc_bucket_chk');
        if ($checkClause === null) {
            DB::statement(
                "ALTER TABLE `dtr_leave_credit_conversions` ADD CONSTRAINT `dlcc_bucket_chk` " .
                "CHECK (`bucket` IS NULL OR BINARY `bucket` IN ('vl', 'sl', 'sil'))"
            );
        } elseif (! $this->isCanonicalBucketCheck($checkClause)) {
            throw new RuntimeException(
                'Existing dlcc_bucket_chk has an incompatible definition: '.$checkClause
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('dtr_leave_credit_conversions')) {
            return;
        }

        if (DB::table('dtr_leave_credit_conversions')->exists()) {
            throw new RuntimeException(
                'Cannot roll back DTR Leave Credit conversions while immutable posting history exists.'
            );
        }

        $checkClause = $this->checkClause('dlcc_bucket_chk');
        if ($checkClause !== null && ! $this->isCanonicalBucketCheck($checkClause)) {
            throw new RuntimeException(
                'Cannot roll back DTR Leave Credit conversions because dlcc_bucket_chk has an incompatible definition: '
                .$checkClause
            );
        }

        if ($checkClause !== null) {
            DB::statement(
                'ALTER TABLE `dtr_leave_credit_conversions` DROP CONSTRAINT `dlcc_bucket_chk`'
            );
        }

        Schema::drop('dtr_leave_credit_conversions');
    }

    private function ensurePrimaryId(): void
    {
        $definition = DB::selectOne(
            <<<'SQL'
            SELECT DATA_TYPE, NUMERIC_PRECISION, IS_NULLABLE, COLUMN_TYPE,
                   COLUMN_KEY, EXTRA
              FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'dtr_leave_credit_conversions'
               AND COLUMN_NAME = 'id'
            SQL,
        );

        if ($definition === null) {
            throw new RuntimeException(
                'Existing partial dtr_leave_credit_conversions table is missing its required id primary key.'
            );
        }

        $compatible = strtolower((string) $definition->DATA_TYPE) === 'bigint'
            && (int) $definition->NUMERIC_PRECISION === 20
            && (string) $definition->IS_NULLABLE === 'NO'
            && str_contains(strtolower((string) $definition->COLUMN_TYPE), 'unsigned')
            && (string) $definition->COLUMN_KEY === 'PRI'
            && str_contains(strtolower((string) $definition->EXTRA), 'auto_increment');

        if (! $compatible) {
            throw new RuntimeException(sprintf(
                'Existing dtr_leave_credit_conversions.id has an incompatible definition (type=%s, precision=%s, nullable=%s, column_type=%s, key=%s, extra=%s).',
                $definition->DATA_TYPE,
                $definition->NUMERIC_PRECISION ?? 'NULL',
                $definition->IS_NULLABLE,
                $definition->COLUMN_TYPE,
                $definition->COLUMN_KEY,
                $definition->EXTRA,
            ));
        }
    }

    private function ensureColumn(
        string $column,
        string $type,
        ?int $precision,
        ?int $scaleOrLength,
        bool $nullable,
        mixed $default,
        bool $unsigned
    ): void {
        $definition = DB::selectOne(
            <<<'SQL'
            SELECT DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE,
                   CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT,
                   COLUMN_TYPE
              FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'dtr_leave_credit_conversions'
               AND COLUMN_NAME = ?
            SQL,
            [$column],
        );

        if ($definition === null) {
            Schema::table('dtr_leave_credit_conversions', function (Blueprint $table) use (
                $column,
                $type,
                $precision,
                $scaleOrLength,
                $nullable,
                $default,
                $unsigned,
            ): void {
                $columnDefinition = match ($type) {
                    'decimal' => $table->decimal($column, $precision ?? 10, $scaleOrLength ?? 3),
                    'varchar' => $table->string($column, $scaleOrLength ?? 255),
                    'char' => $table->char($column, $scaleOrLength ?? 255),
                    'date' => $table->date($column),
                    'timestamp' => $table->timestamp($column),
                    'smallint' => $table->smallInteger($column),
                    'tinyint' => $table->tinyInteger($column),
                    'bigint' => $table->bigInteger($column),
                    'integer' => $table->integer($column),
                    default => throw new RuntimeException('Unsupported DTR conversion column type: '.$type),
                };

                if ($unsigned) {
                    $columnDefinition->unsigned();
                }
                if ($nullable) {
                    $columnDefinition->nullable();
                } else {
                    $columnDefinition->nullable(false);
                }
                if ($default !== null) {
                    $columnDefinition->default($default);
                }
            });

            $definition = DB::selectOne(
                <<<'SQL'
                SELECT DATA_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE,
                       CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT,
                       COLUMN_TYPE
                  FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'dtr_leave_credit_conversions'
                   AND COLUMN_NAME = ?
                SQL,
                [$column],
            );
        }

        $actualType = strtolower((string) $definition->DATA_TYPE);
        $expectedType = strtolower($type);
        $typeMatches = $actualType === $expectedType;
        if ($type === 'integer') {
            $typeMatches = in_array($actualType, ['int', 'integer'], true);
        }
        if ($type === 'bigint') {
            $typeMatches = $actualType === 'bigint';
        }
        if ($type === 'smallint') {
            $typeMatches = $actualType === 'smallint';
        }
        if ($type === 'tinyint') {
            $typeMatches = $actualType === 'tinyint';
        }

        $precisionMatches = $precision === null
            || (int) $definition->NUMERIC_PRECISION === $precision;
        $scaleMatches = $type !== 'decimal'
            || (int) $definition->NUMERIC_SCALE === $scaleOrLength;
        $lengthMatches = ! in_array($type, ['varchar', 'char'], true)
            || (int) $definition->CHARACTER_MAXIMUM_LENGTH === $scaleOrLength;
        $nullabilityMatches = ((string) $definition->IS_NULLABLE === 'YES') === $nullable;
        $defaultMatches = $this->defaultMatches($definition->COLUMN_DEFAULT, $default);
        $unsignedMatches = ! $unsigned || str_contains(strtolower((string) $definition->COLUMN_TYPE), 'unsigned');

        if (! $typeMatches || ! $precisionMatches || ! $scaleMatches || ! $lengthMatches
            || ! $nullabilityMatches || ! $defaultMatches || ! $unsignedMatches) {
            throw new RuntimeException(
                sprintf(
                    'Existing dtr_leave_credit_conversions.%s has an incompatible definition (type=%s, precision=%s, scale=%s, length=%s, nullable=%s, default=%s, column_type=%s).',
                    $column,
                    $definition->DATA_TYPE,
                    $definition->NUMERIC_PRECISION ?? 'NULL',
                    $definition->NUMERIC_SCALE ?? 'NULL',
                    $definition->CHARACTER_MAXIMUM_LENGTH ?? 'NULL',
                    $definition->IS_NULLABLE,
                    $definition->COLUMN_DEFAULT ?? 'NULL',
                    $definition->COLUMN_TYPE,
                )
            );
        }
    }

    private function defaultMatches(mixed $actual, mixed $expected): bool
    {
        $normalize = static fn (mixed $value): string => strtolower(trim((string) $value, " '\""));
        if ($expected === null) {
            return $actual === null || $normalize($actual) === 'null';
        }
        if ($actual === null) {
            return false;
        }

        return $normalize($actual) === $normalize($expected);
    }

    private function checkClause(string $constraint): ?string
    {
        $row = DB::selectOne(
            <<<'SQL'
            SELECT CHECK_CLAUSE
              FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = 'dtr_leave_credit_conversions'
               AND CONSTRAINT_NAME = ?
            SQL,
            [$constraint],
        );

        return $row?->CHECK_CLAUSE;
    }

    private function ensureIndex(string $name, array $columns, bool $unique = false): void
    {
        $rows = DB::select(
            'SELECT NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
            ['dtr_leave_credit_conversions', $name],
        );

        if ($rows !== []) {
            $actualColumns = array_map(static fn (object $row): string => (string) $row->COLUMN_NAME, $rows);
            $actualUnique = (int) $rows[0]->NON_UNIQUE === 0;
            if ($actualColumns !== array_values($columns) || $actualUnique !== $unique) {
                throw new RuntimeException(
                    "Existing dtr_leave_credit_conversions index [{$name}] has an incompatible definition."
                );
            }

            return;
        }

        $quotedColumns = implode(', ', array_map(static fn (string $column): string => '`'.$column.'`', $columns));
        DB::statement(
            'ALTER TABLE `dtr_leave_credit_conversions` ADD '.($unique ? 'UNIQUE ' : '').
            "INDEX `{$name}` ({$quotedColumns})"
        );
    }

    private function isCanonicalBucketCheck(string $clause): bool
    {
        $normalized = strtolower((string) preg_replace('/\s+/', '', str_replace('`', '', $clause)));
        $normalized = str_replace('cast(bucketascharcharsetbinary)', 'binarybucket', $normalized);
        while (str_starts_with($normalized, '(') && str_ends_with($normalized, ')')) {
            $normalized = substr($normalized, 1, -1);
        }

        return $normalized === "bucketisnullorbinarybucketin('vl','sl','sil')";
    }
};
