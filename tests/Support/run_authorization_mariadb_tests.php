<?php

use Symfony\Component\Process\Process;
use Tests\Support\Authorization\DestructiveDatabaseGuard;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$host = getenv('AUTH_CTX_MARIADB_HOST') ?: '127.0.0.1';
$port = getenv('AUTH_CTX_MARIADB_PORT') ?: '3306';
$user = getenv('AUTH_CTX_MARIADB_USER') ?: '';
$password = getenv('AUTH_CTX_MARIADB_PASSWORD') ?: '';

if ($user === '') {
    fwrite(STDERR, "AUTH_CTX_MARIADB_USER is required.\n");
    exit(2);
}

$database = 'auth_ctx_laravel_test_'.strtolower(bin2hex(random_bytes(6)));
DestructiveDatabaseGuard::assertDisposableDatabaseName($database);

$dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port);
$pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_contains($version, '10.5.') || ! str_contains($version, 'MariaDB')) {
    fwrite(STDERR, "Authorization destructive tests require MariaDB 10.5.\n");
    exit(2);
}

$created = false;
$exitCode = 1;
try {
    $pdo->exec(sprintf(
        'CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        $database,
    ));
    $created = true;

    $environment = array_merge($_ENV, [
        'APP_ENV' => 'testing',
        'APP_KEY' => getenv('APP_KEY') ?: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/auth_ctx_test_config_'.bin2hex(random_bytes(6)).'.php',
        'DB_CONNECTION' => 'mariadb',
        'DB_URL' => '',
        'DB_HOST' => $host,
        'DB_PORT' => (string) $port,
        'DB_DATABASE' => $database,
        'DB_USERNAME' => $user,
        'DB_PASSWORD' => $password,
        'AUTH_CTX_MARIADB_TEST' => '1',
        'AUTH_CTX_MARIADB_CLIENT' => getenv('AUTH_CTX_MARIADB_CLIENT') ?: 'mariadb',
        'AUTH_CTX_MARIADB_HOST' => $host,
        'AUTH_CTX_MARIADB_PORT' => (string) $port,
        'AUTH_CTX_MARIADB_USER' => $user,
        'AUTH_CTX_MARIADB_PASSWORD' => $password,
    ]);

    $phpOptions = [];
    if (($memoryLimit = getenv('AUTH_CTX_PHP_MEMORY_LIMIT')) !== false && $memoryLimit !== '') {
        $phpOptions = ['-d', 'memory_limit='.$memoryLimit];
    }
    $arguments = array_merge([PHP_BINARY], $phpOptions, [$root.'/vendor/bin/phpunit']);
    $arguments = array_merge($arguments, array_slice($argv, 1));
    if (count($arguments) === 2) {
        $arguments[] = $root.'/tests/Feature/Authorization';
    }

    fwrite(STDOUT, "Disposable Laravel authorization database: {$database}\n");
    $process = new Process($arguments, $root, $environment);
    $process->setTimeout(null);
    $process->run(static function (string $type, string $buffer): void {
        fwrite($type === Process::ERR ? STDERR : STDOUT, $buffer);
    });

    $exitCode = $process->getExitCode() ?? 1;
} finally {
    if ($created) {
        DestructiveDatabaseGuard::assertDisposableDatabaseName($database);
        $pdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $database));
        fwrite(STDOUT, "Removed disposable Laravel authorization database: {$database}\n");
    }
}

exit($exitCode);
