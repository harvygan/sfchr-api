<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;

class AuthorizationDestructiveDatabaseGuardTest extends TestCase
{
    public function test_matching_testing_mariadb_disposable_identity_is_allowed(): void
    {
        DestructiveDatabaseGuard::assertSafeIdentity(
            'testing',
            'mariadb',
            'auth_ctx_laravel_test_a1b2c3d4e5f6',
            'auth_ctx_laravel_test_a1b2c3d4e5f6',
            'auth_ctx_laravel_test_a1b2c3d4e5f6',
            '10.5.29-MariaDB',
        );

        $this->addToAssertionCount(1);
    }

    #[DataProvider('unsafeIdentityProvider')]
    public function test_unsafe_or_inconsistent_identity_is_rejected(
        string $environment,
        ?string $driver,
        ?string $configured,
        ?string $connected,
        ?string $selected,
        ?string $serverVersion,
    ): void {
        $this->expectException(RuntimeException::class);

        DestructiveDatabaseGuard::assertSafeIdentity(
            $environment,
            $driver,
            $configured,
            $connected,
            $selected,
            $serverVersion,
        );
    }

    public static function unsafeIdentityProvider(): array
    {
        $safe = 'auth_ctx_laravel_test_a1b2c3d4e5f6';

        return [
            'development database' => ['testing', 'mariadb', 'dbpayroll-test', 'dbpayroll-test', 'dbpayroll-test', '10.5.29-MariaDB'],
            'production database' => ['testing', 'mariadb', 'dbpayroll-prod', 'dbpayroll-prod', 'dbpayroll-prod', '10.5.29-MariaDB'],
            'co-developer database' => ['testing', 'mariadb', 'jaycee-dbpayroll-test', 'jaycee-dbpayroll-test', 'jaycee-dbpayroll-test', '10.5.29-MariaDB'],
            'arbitrary database' => ['testing', 'mariadb', 'laravel_test', 'laravel_test', 'laravel_test', '10.5.29-MariaDB'],
            'malformed disposable prefix' => ['testing', 'mariadb', 'auth_ctx_laravel_test_123', 'auth_ctx_laravel_test_123', 'auth_ctx_laravel_test_123', '10.5.29-MariaDB'],
            'non-testing environment' => ['local', 'mariadb', $safe, $safe, $safe, '10.5.29-MariaDB'],
            'configured differs from actual' => ['testing', 'mariadb', $safe, 'dbpayroll-test', 'dbpayroll-test', '10.5.29-MariaDB'],
            'server selection differs' => ['testing', 'mariadb', $safe, $safe, 'dbpayroll-test', '10.5.29-MariaDB'],
            'unknown selected database' => ['testing', 'mariadb', $safe, $safe, null, '10.5.29-MariaDB'],
            'wrong driver' => ['testing', 'mysql', $safe, $safe, $safe, '10.5.29-MariaDB'],
            'wrong server version' => ['testing', 'mariadb', $safe, $safe, $safe, '8.0.39-MySQL'],
        ];
    }

    public function test_guard_precedes_drop_all_tables_in_authorization_test_base(): void
    {
        $source = file_get_contents(dirname(__DIR__).'/Feature/Authorization/AuthorizationContextTestCase.php');

        $guard = strpos($source, 'DestructiveDatabaseGuard::assertSafeLaravelConnection');
        $drop = strpos($source, 'Schema::dropAllTables()');

        $this->assertNotFalse($guard);
        $this->assertNotFalse($drop);
        $this->assertLessThan($drop, $guard);
    }

    public function test_disposable_runner_neutralizes_database_url_and_guards_cleanup_name(): void
    {
        $source = file_get_contents(dirname(__DIR__).'/Support/run_authorization_mariadb_tests.php');

        $this->assertStringContainsString("'DB_URL' => ''", $source);
        $this->assertStringContainsString("'DB_CONNECTION' => 'mariadb'", $source);
        $this->assertStringContainsString("'APP_KEY' => getenv('APP_KEY') ?: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='", $source);
        $this->assertStringContainsString("'AUTH_CTX_MARIADB_TEST' => '1'", $source);
        $this->assertStringContainsString("'AUTH_CTX_MARIADB_CLIENT' => getenv('AUTH_CTX_MARIADB_CLIENT') ?: 'mariadb'", $source);
        $this->assertStringContainsString('DestructiveDatabaseGuard::assertDisposableDatabaseName($database)', $source);
        $this->assertStringNotContainsString("file_get_contents('.env')", $source);
    }
}
