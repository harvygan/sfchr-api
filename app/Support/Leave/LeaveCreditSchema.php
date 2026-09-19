<?php

declare(strict_types=1);

namespace App\Support\Leave;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Small MariaDB-aware reconciliation helper for the leave-credit metadata
 * migrations. It deliberately repairs missing components without dropping a
 * table or changing legacy leave history.
 */
final class LeaveCreditSchema
{
    public const SIL_CAPABILITY_PRE_SIL = 'pre_sil';
    public const SIL_CAPABILITY_FOUNDATION = 'sil_foundation';
    public const SIL_CAPABILITY_INCOMPLETE = 'incomplete';

    /** @var array<string, array<int, string>> */
    private const SIL_FOUNDATION_COLUMNS = [
        'leave_credit_policies' => [
            'sil_credit_amount', 'sil_carryover_enabled', 'sil_carryover_limit',
        ],
        'leave_credit_year_snapshots' => [
            'domain_version', 'sil_credit_amount', 'calculated_annual_grant_sil',
            'sil_carryover_enabled', 'sil_carryover_limit', 'opening_sil',
            'carryover_sil', 'manual_opening_adjustment_sil',
        ],
        'leave_credit_adjustments' => ['sil_amount'],
        'emleaverec' => ['silleave', 'remsilleave'],
    ];

    public static function silFoundationCapability(): string
    {
        $required = 0;
        $present = 0;

        foreach (self::SIL_FOUNDATION_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $required++;
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                    $present++;
                }
            }
        }

        if ($present === 0) {
            return self::SIL_CAPABILITY_PRE_SIL;
        }

        return $present === $required
            ? self::SIL_CAPABILITY_FOUNDATION
            : self::SIL_CAPABILITY_INCOMPLETE;
    }

    public static function hasSilFoundation(): bool
    {
        return self::silFoundationCapability() === self::SIL_CAPABILITY_FOUNDATION;
    }

    /** @param (callable(Blueprint): mixed)|null $idDefinition */
    public static function ensureTable(string $table, ?callable $idDefinition = null): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, static function (Blueprint $blueprint) use ($idDefinition): void {
                $blueprint->engine = 'InnoDB';
                $blueprint->charset('utf8mb4');
                $blueprint->collation('utf8mb4_unicode_ci');
                if ($idDefinition !== null) {
                    $idDefinition($blueprint);
                } else {
                    $blueprint->id();
                }
            });
        }

        self::assertTableCollation($table);
    }

    public static function requireTables(array $tables): void
    {
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Leave-credit migration requires legacy table [{$table}] to exist.");
            }
        }
    }

    /** @param callable(Blueprint): void $definition */
    public static function ensureColumn(
        string $table,
        string $column,
        callable $definition,
        array $expected
    ): void {
        if (! Schema::hasColumn($table, $column)) {
            if (($expected['nullable'] ?? true) === false
                && ! array_key_exists('default', $expected)
                && self::tableHasRows($table)) {
                throw new RuntimeException(
                    "Cannot safely add required leave-credit column [{$table}.{$column}] to a non-empty partial table."
                );
            }

            Schema::table($table, $definition);
        }

        self::assertColumn($table, $column, $expected);
    }

    public static function ensureIndex(string $table, string $name, array $columns, bool $unique = false): void
    {
        $rows = DB::select(
            'SELECT NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
            [$table, $name],
        );

        if ($rows !== []) {
            $actualColumns = array_map(static fn (object $row): string => (string) $row->COLUMN_NAME, $rows);
            $actualUnique = (int) $rows[0]->NON_UNIQUE === 0;
            if ($actualColumns !== array_values($columns) || $actualUnique !== $unique) {
                throw new RuntimeException("Incompatible existing index [{$table}.{$name}] found.");
            }

            return;
        }

        $quotedColumns = implode(', ', array_map(static fn (string $column): string => '`'.$column.'`', $columns));
        $uniqueSql = $unique ? 'UNIQUE ' : '';
        DB::statement("ALTER TABLE `{$table}` ADD {$uniqueSql}INDEX `{$name}` ({$quotedColumns})");
    }

    public static function ensureForeignKey(
        string $table,
        string $name,
        string $column,
        string $referencedTable,
        string $referencedColumn,
        string $onDelete
    ): void {
        $row = DB::selectOne(
            'SELECT kcu.COLUMN_NAME, kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME, rc.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE kcu JOIN information_schema.REFERENTIAL_CONSTRAINTS rc ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME AND rc.TABLE_NAME = kcu.TABLE_NAME WHERE kcu.CONSTRAINT_SCHEMA = DATABASE() AND kcu.TABLE_NAME = ? AND kcu.CONSTRAINT_NAME = ? AND kcu.REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1',
            [$table, $name],
        );

        if ($row !== null) {
            if ((string) $row->COLUMN_NAME !== $column
                || (string) $row->REFERENCED_TABLE_NAME !== $referencedTable
                || (string) $row->REFERENCED_COLUMN_NAME !== $referencedColumn
                || strtoupper((string) $row->DELETE_RULE) !== strtoupper($onDelete)) {
                throw new RuntimeException("Incompatible existing foreign key [{$table}.{$name}] found.");
            }

            return;
        }

        DB::statement(
            "ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY (`{$column}`) REFERENCES `{$referencedTable}` (`{$referencedColumn}`) ON DELETE {$onDelete}"
        );
    }

    /** @param array<int, string> $compatibleExpressions */
    public static function ensureCheck(
        string $table,
        string $name,
        string $expression,
        array $compatibleExpressions = []
    ): void
    {
        $row = self::inspectCheck($table, $name);

        if ($row !== null) {
            self::assertCheckOneOf($table, $name, array_merge([$expression], $compatibleExpressions));
            return;
        }

        DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` CHECK ({$expression})");
    }

    public static function hasCheck(string $table, string $name): bool
    {
        return self::inspectCheck($table, $name) !== null;
    }

    public static function assertCheck(string $table, string $name, string $expression): void
    {
        self::assertCheckOneOf($table, $name, [$expression]);
    }

    /** @param array<int, string> $expressions */
    public static function assertCheckOneOf(string $table, string $name, array $expressions): void
    {
        $row = self::inspectCheck($table, $name);

        if ($row !== null) {
            $actual = self::normalizeSql((string) $row->CHECK_CLAUSE);
            foreach ($expressions as $expression) {
                if ($actual === self::normalizeSql($expression)) {
                    return;
                }
            }
        }

        throw new RuntimeException("Incompatible or missing CHECK constraint [{$table}.{$name}] found.");
    }

    public static function dropForeignKeyIfExists(string $table, string $name): void
    {
        $exists = DB::selectOne(
            'SELECT 1 AS present FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'FOREIGN KEY\' LIMIT 1',
            [$table, $name],
        );

        if ($exists !== null) {
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$name}`");
        }
    }

    public static function dropCheckIfExists(string $table, string $name): void
    {
        $exists = DB::selectOne(
            'SELECT 1 AS present FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'CHECK\' LIMIT 1',
            [$table, $name],
        );

        if ($exists !== null) {
            DB::statement("ALTER TABLE `{$table}` DROP CONSTRAINT `{$name}`");
        }
    }

    public static function assertUnused(string $table, string $message): void
    {
        if (Schema::hasTable($table) && DB::table($table)->exists()) {
            throw new RuntimeException($message);
        }
    }

    private static function assertTableCollation(string $table): void
    {
        if (! self::usesInformationSchema()) {
            return;
        }

        $row = DB::selectOne(
            'SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
            [$table],
        );

        if ($row !== null && strtolower((string) $row->ENGINE) !== 'innodb') {
            throw new RuntimeException("Incompatible engine on leave-credit table [{$table}]; expected InnoDB.");
        }
        if ($row !== null && strtolower((string) $row->TABLE_COLLATION) !== 'utf8mb4_unicode_ci') {
            throw new RuntimeException(
                "Incompatible collation on leave-credit table [{$table}]; expected utf8mb4_unicode_ci."
            );
        }
    }

    public static function assertColumn(string $table, string $column, array $expected): void
    {
        if (! self::usesInformationSchema()) {
            return;
        }

        $row = DB::selectOne(
            'SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, IS_NULLABLE, COLUMN_TYPE, COLUMN_KEY, EXTRA, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
            [$table, $column],
        );

        if ($row === null) {
            throw new RuntimeException("Leave-credit column [{$table}.{$column}] could not be verified.");
        }

        $problems = [];
        if (isset($expected['data_type']) && strtolower((string) $row->DATA_TYPE) !== strtolower((string) $expected['data_type'])) {
            $problems[] = 'type';
        }
        if (array_key_exists('length', $expected)
            && (int) $row->CHARACTER_MAXIMUM_LENGTH !== (int) $expected['length']) {
            $problems[] = 'length';
        }
        if (array_key_exists('precision', $expected)
            && (int) $row->NUMERIC_PRECISION !== (int) $expected['precision']) {
            $problems[] = 'precision';
        }
        if (array_key_exists('scale', $expected)
            && (int) $row->NUMERIC_SCALE !== (int) $expected['scale']) {
            $problems[] = 'scale';
        }
        if (array_key_exists('nullable', $expected)
            && ((string) $row->IS_NULLABLE === 'YES') !== (bool) $expected['nullable']) {
            $problems[] = 'nullability';
        }
        if (array_key_exists('unsigned', $expected)
            && str_contains(strtolower((string) $row->COLUMN_TYPE), 'unsigned') !== (bool) $expected['unsigned']) {
            $problems[] = 'signedness';
        }
        if (($expected['primary'] ?? false) && (string) $row->COLUMN_KEY !== 'PRI') {
            $problems[] = 'primary-key';
        }
        if (($expected['auto_increment'] ?? false) && ! str_contains(strtolower((string) $row->EXTRA), 'auto_increment')) {
            $problems[] = 'auto-increment';
        }
        if (array_key_exists('default', $expected)
            && self::normalizeDefault($row->COLUMN_DEFAULT) !== self::normalizeDefault($expected['default'])) {
            $problems[] = 'default';
        }

        if ($problems !== []) {
            throw new RuntimeException(
                sprintf('Incompatible existing column [%s.%s] found (%s).', $table, $column, implode(', ', $problems))
            );
        }
    }

    private static function tableHasRows(string $table): bool
    {
        return Schema::hasTable($table) && DB::table($table)->exists();
    }

    private static function inspectCheck(string $table, string $name): ?object
    {
        return DB::selectOne(
            'SELECT cc.CHECK_CLAUSE, tc.TABLE_NAME FROM information_schema.CHECK_CONSTRAINTS cc JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA = cc.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME = cc.CONSTRAINT_NAME AND tc.TABLE_NAME = cc.TABLE_NAME WHERE cc.CONSTRAINT_SCHEMA = DATABASE() AND cc.CONSTRAINT_NAME = ? AND tc.TABLE_NAME = ? AND tc.CONSTRAINT_TYPE = \'CHECK\' LIMIT 1',
            [$name, $table],
        );
    }

    private static function usesInformationSchema(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private static function normalizeSql(string $sql): string
    {
        // Normalize SQL keywords and formatting while preserving the contents
        // of quoted literals.  Bucket CHECKs deliberately use binary
        // comparison, so 'vl' and 'VL' are not equivalent contracts.
        $parts = preg_split("/('(?:''|[^'])*')/", $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                // MariaDB may canonicalize CHARACTER SET to CHARSET in
                // information_schema.CHECK_CONSTRAINTS. Treat those two
                // spellings as equivalent without changing quoted literals.
                $normalized = strtolower($part);
                $parts[$index] = (string) preg_replace('/\bcharacter\s+set\b/', 'charset', $normalized);
            }
        }

        return (string) preg_replace('/[`\s()]/', '', implode('', $parts));
    }

    private static function normalizeDefault(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        $normalized = strtolower(trim((string) $value, " '\""));
        return preg_replace('/^current_timestamp(?:\(\))?$/', 'current_timestamp()', $normalized) ?: $normalized;
    }
}
