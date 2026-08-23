<?php

namespace Tests\Support\Authorization;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;
use Throwable;

final class DestructiveDatabaseGuard
{
    public const DATABASE_PATTERN = '/\Aauth_ctx_laravel_test_[a-f0-9]{12}\z/';

    public static function assertSafeLaravelConnection(
        string $environment,
        ConnectionInterface $connection,
    ): string {
        try {
            $configuredDatabase = $connection->getConfig('database');
            $connectionDatabase = $connection->getDatabaseName();
            $selected = $connection->selectOne('SELECT DATABASE() AS database_name');
            $versionRow = $connection->selectOne('SELECT VERSION() AS server_version');
            $selectedDatabase = is_object($selected)
                ? ($selected->database_name ?? null)
                : ($selected['database_name'] ?? null);
            $driver = $connection->getDriverName();
            $serverVersion = is_object($versionRow)
                ? ($versionRow->server_version ?? null)
                : ($versionRow['server_version'] ?? null);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Destructive authorization test refused: live database identity could not be verified.',
                0,
                $exception,
            );
        }

        self::assertSafeIdentity(
            $environment,
            is_string($driver) ? $driver : null,
            is_string($configuredDatabase) ? $configuredDatabase : null,
            is_string($connectionDatabase) ? $connectionDatabase : null,
            is_string($selectedDatabase) ? $selectedDatabase : null,
            is_string($serverVersion) ? $serverVersion : null,
        );

        return $selectedDatabase;
    }

    public static function assertSafeIdentity(
        string $environment,
        ?string $driver,
        ?string $configuredDatabase,
        ?string $connectionDatabase,
        ?string $selectedDatabase,
        ?string $serverVersion,
    ): void {
        if ($environment !== 'testing') {
            throw new RuntimeException('Destructive authorization test refused: Laravel environment is not testing.');
        }

        if ($driver !== 'mariadb') {
            throw new RuntimeException('Destructive authorization test refused: the active driver is not mariadb.');
        }

        $identities = [$configuredDatabase, $connectionDatabase, $selectedDatabase];
        if (in_array(null, $identities, true) || in_array('', $identities, true)) {
            throw new RuntimeException('Destructive authorization test refused: database identity is unavailable.');
        }

        if (count(array_unique($identities, SORT_STRING)) !== 1) {
            throw new RuntimeException('Destructive authorization test refused: configured and live database identities disagree.');
        }

        self::assertDisposableDatabaseName($selectedDatabase);

        if ($serverVersion === null
            || ! str_contains($serverVersion, '10.5.')
            || ! str_contains($serverVersion, 'MariaDB')) {
            throw new RuntimeException('Destructive authorization test refused: the live server is not MariaDB 10.5.');
        }
    }

    public static function assertDisposableDatabaseName(?string $database): void
    {
        if ($database === null || preg_match(self::DATABASE_PATTERN, $database) !== 1) {
            throw new RuntimeException(
                'Destructive authorization test refused: database name is outside the disposable authorization-test prefix.'
            );
        }
    }
}
