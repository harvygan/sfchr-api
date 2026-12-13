<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'ovtimereq';

    private const COLUMN = 'branch_id_at_filing';

    private const INDEX = 'ovtimereq_branch_at_filing_idx';

    public function up(): void
    {
        foreach ([self::TABLE, 'employee', 'combranch'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Overtime Request branch snapshots require the {$table} table.");
            }
        }

        if (! $this->hasSignedIntColumn('combranch', 'id')
            || ! $this->hasSignedIntColumn('employee', 'branch')) {
            throw new RuntimeException('Overtime Request branch snapshots require matching signed integer branch identifiers.');
        }

        $connection = DB::connection();
        $this->assertMariaDbMetadataOperationsAreSafe($connection);

        if (Schema::hasColumn(self::TABLE, self::COLUMN)) {
            if (! $this->hasSignedNullableIntColumn(self::TABLE, self::COLUMN)) {
                throw new RuntimeException('ovtimereq.branch_id_at_filing must be a nullable signed integer.');
            }
        } else {
            // Explicit INSTANT prevents MariaDB from silently rebuilding legacy rows
            // whose unrelated date columns have zero-date defaults.
            $this->runDdlWithNoZeroDateRemoved(
                $connection,
                'ALTER TABLE `ovtimereq` ADD COLUMN `branch_id_at_filing` INT NULL, ALGORITHM=INSTANT'
            );
        }

        $this->ensureExpectedIndex($connection);
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        $connection = DB::connection();
        $this->assertSafeRollbackIsSupported($connection);

        $dropParts = [];
        if ($this->hasExpectedIndex()) {
            $dropParts[] = 'DROP INDEX `' . self::INDEX . '`';
        }
        $dropParts[] = 'DROP COLUMN `' . self::COLUMN . '`';

        // MariaDB 10.4+ can drop this indexed column without rebuilding the table.
        // The explicit algorithm makes rollback fail closed on unsupported servers.
        $this->runDdlWithNoZeroDateRemoved(
            $connection,
            'ALTER TABLE `ovtimereq` ' . implode(', ', $dropParts) . ', ALGORITHM=NOCOPY, LOCK=NONE'
        );
    }

    private function ensureExpectedIndex(Connection $connection): void
    {
        $indexes = collect(Schema::getIndexes(self::TABLE));
        $existing = $indexes->firstWhere('name', self::INDEX);

        if ($existing !== null) {
            $columns = array_map('strtolower', $existing['columns'] ?? []);
            if ($columns !== [self::COLUMN]
                || (bool) ($existing['unique'] ?? false)
                || strtolower((string) ($existing['type'] ?? '')) !== 'btree') {
                throw new RuntimeException('The existing Overtime Request branch snapshot index has an unexpected definition.');
            }

            return;
        }

        // NOCOPY is stricter than INPLACE: it refuses an operation that would
        // rebuild the clustered index instead of falling back to a table copy.
        $this->runDdlWithNoZeroDateRemoved(
            $connection,
            'ALTER TABLE `ovtimereq` ADD INDEX `ovtimereq_branch_at_filing_idx` (`branch_id_at_filing`), ALGORITHM=NOCOPY, LOCK=NONE'
        );
    }

    private function assertMariaDbMetadataOperationsAreSafe(Connection $connection): void
    {
        $version = (string) $connection->selectOne('SELECT VERSION() AS version')->version;
        $this->supportedMariaDbVersion($connection->getDriverName(), $version);

        $table = $connection->selectOne(
            'SELECT ENGINE AS engine, ROW_FORMAT AS row_format
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE]
        );

        if (strtolower((string) ($table->engine ?? '')) !== 'innodb'
            || strtolower((string) ($table->row_format ?? '')) === 'compressed') {
            throw new RuntimeException('INSTANT branch snapshot addition requires a non-COMPRESSED InnoDB table.');
        }

        $fullTextIndexes = (int) $connection->selectOne(
            "SELECT COUNT(*) AS aggregate FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_TYPE = 'FULLTEXT'",
            [self::TABLE]
        )->aggregate;

        if ($fullTextIndexes > 0) {
            throw new RuntimeException('INSTANT branch snapshot addition is not supported for this table with FULLTEXT indexes.');
        }
    }

    private function assertSafeRollbackIsSupported(Connection $connection): void
    {
        $version = (string) $connection->selectOne('SELECT VERSION() AS version')->version;
        $mariaDbVersion = $this->supportedMariaDbVersion($connection->getDriverName(), $version);

        if (version_compare($mariaDbVersion, '10.4.0', '<')) {
            throw new RuntimeException(
                'Rollback is blocked: MariaDB before 10.4 rebuilds ovtimereq when dropping a column; use a separately reviewed data-preserving rollback plan.'
            );
        }

        $engine = $connection->selectOne(
            'SELECT ENGINE AS engine FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE]
        );
        if (strtolower((string) ($engine->engine ?? '')) !== 'innodb') {
            throw new RuntimeException('Safe Overtime Request branch snapshot rollback requires InnoDB.');
        }
    }

    private function runDdlWithNoZeroDateRemoved(Connection $connection, string $ddl): void
    {
        $modeRow = $connection->selectOne('SELECT @@SESSION.sql_mode AS sql_mode');
        $originalSqlMode = $modeRow?->sql_mode;
        if (! is_string($originalSqlMode)) {
            throw new RuntimeException('Could not read the original MariaDB session SQL mode.');
        }

        $temporarySqlMode = $this->withoutNoZeroDateToken($originalSqlMode);
        $modeChangeAttempted = $temporarySqlMode !== $originalSqlMode;

        try {
            if ($modeChangeAttempted) {
                $connection->statement('SET SESSION sql_mode = ?', [$temporarySqlMode]);

                $activeSqlMode = $connection->selectOne('SELECT @@SESSION.sql_mode AS sql_mode')?->sql_mode;
                if ($activeSqlMode !== $temporarySqlMode) {
                    throw new RuntimeException('Could not verify the temporary MariaDB session SQL mode.');
                }
            }

            $connection->statement($ddl);
        } finally {
            if ($modeChangeAttempted) {
                try {
                    $connection->statement('SET SESSION sql_mode = ?', [$originalSqlMode]);
                    $restoredSqlMode = $connection->selectOne('SELECT @@SESSION.sql_mode AS sql_mode')?->sql_mode;

                    if ($restoredSqlMode !== $originalSqlMode) {
                        throw new RuntimeException('The original MariaDB session SQL mode was not restored exactly.');
                    }
                } catch (\Throwable $restoreFailure) {
                    throw new RuntimeException(
                        'Failed to restore and verify the original MariaDB session SQL mode after migration DDL.',
                        0,
                        $restoreFailure
                    );
                }
            }
        }
    }

    private function withoutNoZeroDateToken(string $sqlMode): string
    {
        $modes = explode(',', $sqlMode);
        $remainingModes = array_values(array_filter(
            $modes,
            static fn (string $mode): bool => strtoupper(trim($mode)) !== 'NO_ZERO_DATE'
        ));

        return implode(',', $remainingModes);
    }

    private function supportedMariaDbVersion(string $driver, string $serverVersion): string
    {
        if (! in_array($driver, ['mariadb', 'mysql'], true)) {
            throw new RuntimeException('Overtime Request branch snapshots require a MariaDB Laravel connection.');
        }

        $version = $this->parseMariaDbVersion($serverVersion);
        if ($version === null) {
            throw new RuntimeException('The database server did not identify itself as MariaDB.');
        }

        if (version_compare($version, '10.3.7', '<')) {
            throw new RuntimeException('INSTANT column addition and NOCOPY index creation require MariaDB 10.3.7 or later.');
        }

        return $version;
    }

    private function parseMariaDbVersion(string $serverVersion): ?string
    {
        if (! preg_match('/(?:^|-)MariaDB(?:-|$)/i', $serverVersion, $marker, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $versionPrefix = substr($serverVersion, 0, $marker[0][1]);
        if (preg_match('/^5\.5\.5-(\d+\.\d+\.\d+)$/', $versionPrefix, $matches)) {
            return $matches[1];
        }

        if (preg_match('/^(\d+\.\d+\.\d+)$/', $versionPrefix, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function hasSignedIntColumn(string $table, string $column): bool
    {
        if (! Schema::hasColumn($table, $column)) {
            return false;
        }

        $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);
        $reportedType = strtolower((string) Schema::getColumnType($table, $column));
        $nativeType = strtolower((string) ($definition['type'] ?? ''));

        return in_array($reportedType, ['int', 'integer'], true)
            && preg_match('/^(?:int|integer)(?:\(\d+\))?$/D', $nativeType) === 1;
    }

    private function hasSignedNullableIntColumn(string $table, string $column): bool
    {
        $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);

        return $this->hasSignedIntColumn($table, $column)
            && (bool) ($definition['nullable'] ?? false);
    }

    private function hasExpectedIndex(): bool
    {
        $existing = collect(Schema::getIndexes(self::TABLE))->firstWhere('name', self::INDEX);
        if ($existing === null) {
            return false;
        }

        $columns = array_map('strtolower', $existing['columns'] ?? []);
        if ($columns !== [self::COLUMN]
            || (bool) ($existing['unique'] ?? false)
            || strtolower((string) ($existing['type'] ?? '')) !== 'btree') {
            throw new RuntimeException('The existing Overtime Request branch snapshot index has an unexpected definition.');
        }

        return true;
    }
};
