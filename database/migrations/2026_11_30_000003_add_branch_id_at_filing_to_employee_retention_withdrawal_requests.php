<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'employee_retention_withdrawal_requests';

    private const COLUMN = 'branch_id_at_filing';

    public function up(): void
    {
        foreach ([self::TABLE, 'employee', 'combranch'] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Retention Withdrawal branch snapshots require the {$table} table.");
            }
        }

        if (! $this->hasSignedIntColumn('combranch', 'id')
            || ! $this->hasSignedIntColumn('employee', 'branch')) {
            throw new RuntimeException('Retention Withdrawal branch snapshots require matching signed integer branch identifiers.');
        }

        $connection = DB::connection();
        $this->assertMariaDbVersion($connection);

        if (Schema::hasColumn(self::TABLE, self::COLUMN)) {
            if (! $this->hasSignedNullableIntColumn(self::TABLE, self::COLUMN)) {
                throw new RuntimeException('employee_retention_withdrawal_requests.branch_id_at_filing must be a nullable signed integer without a default.');
            }

            return;
        }

        $this->assertInstantAdditionIsSupported($connection);
        $connection->statement(
            'ALTER TABLE `employee_retention_withdrawal_requests` ADD COLUMN `branch_id_at_filing` INT NULL, ALGORITHM=INSTANT'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (! $this->hasSignedNullableIntColumn(self::TABLE, self::COLUMN)) {
            throw new RuntimeException('Rollback blocked: employee_retention_withdrawal_requests.branch_id_at_filing has an unexpected definition.');
        }

        throw new RuntimeException(
            'Rollback blocked: branch_id_at_filing may contain historical snapshots or may have existed before this migration. '
            . 'Removing it requires a separately reviewed, explicitly authorized operation.'
        );
    }

    private function assertInstantAdditionIsSupported(Connection $connection): void
    {
        $this->assertMariaDbVersion($connection);
        $this->assertInnoDbTable($connection);

        $fullTextIndexes = (int) $connection->selectOne(
            "SELECT COUNT(*) AS aggregate FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_TYPE = 'FULLTEXT'",
            [self::TABLE]
        )->aggregate;

        if ($fullTextIndexes > 0) {
            throw new RuntimeException('INSTANT Retention Withdrawal branch snapshot addition is not supported with FULLTEXT indexes.');
        }

        $partitions = (int) $connection->selectOne(
            'SELECT COUNT(*) AS aggregate FROM information_schema.PARTITIONS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND PARTITION_NAME IS NOT NULL',
            [self::TABLE]
        )->aggregate;

        if ($partitions > 0) {
            throw new RuntimeException('INSTANT Retention Withdrawal branch snapshot addition is not supported for partitioned tables.');
        }
    }

    private function assertInnoDbTable(Connection $connection): void
    {
        $table = $connection->selectOne(
            'SELECT ENGINE AS engine, ROW_FORMAT AS row_format
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [self::TABLE]
        );

        if (strtolower((string) ($table->engine ?? '')) !== 'innodb'
            || strtolower((string) ($table->row_format ?? '')) === 'compressed') {
            throw new RuntimeException('Retention Withdrawal branch snapshot metadata DDL requires a non-COMPRESSED InnoDB table.');
        }
    }

    private function assertMariaDbVersion(Connection $connection): string
    {
        if (! in_array($connection->getDriverName(), ['mariadb', 'mysql'], true)) {
            throw new RuntimeException('Retention Withdrawal branch snapshots require a MariaDB connection.');
        }

        $serverVersion = (string) ($connection->selectOne('SELECT VERSION() AS version')->version ?? '');
        if (! preg_match('/(?:^|-)MariaDB(?:-|$)/i', $serverVersion, $marker, PREG_OFFSET_CAPTURE)) {
            throw new RuntimeException('The database server did not identify itself as MariaDB.');
        }

        $prefix = substr($serverVersion, 0, $marker[0][1]);
        if (! preg_match('/^(?:5\.5\.5-)?(\d+\.\d+\.\d+)$/', $prefix, $matches)) {
            throw new RuntimeException('Could not safely parse the MariaDB server version.');
        }

        if (version_compare($matches[1], '10.3.7', '<')) {
            throw new RuntimeException('INSTANT Retention Withdrawal branch snapshot addition requires MariaDB 10.3.7 or later.');
        }

        return $matches[1];
    }

    private function hasSignedIntColumn(string $table, string $column): bool
    {
        $definition = DB::selectOne(
            'SELECT DATA_TYPE AS data_type, COLUMN_TYPE AS column_type
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return strtolower((string) ($definition->data_type ?? '')) === 'int'
            && preg_match('/^int(?:\(\d+\))?$/D', strtolower((string) ($definition->column_type ?? ''))) === 1;
    }

    private function hasSignedNullableIntColumn(string $table, string $column): bool
    {
        $definition = DB::selectOne(
            'SELECT DATA_TYPE AS data_type, COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable, COLUMN_DEFAULT AS column_default
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        $default = $definition->column_default ?? null;
        $hasNullDefault = $default === null
            || (is_string($default) && strcasecmp($default, 'NULL') === 0);

        return strtolower((string) ($definition->data_type ?? '')) === 'int'
            && preg_match('/^int(?:\(\d+\))?$/D', strtolower((string) ($definition->column_type ?? ''))) === 1
            && strtoupper((string) ($definition->is_nullable ?? '')) === 'YES'
            && $hasNullDefault;
    }
};
