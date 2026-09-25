<?php

namespace Tests\Feature\Authorization;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

class AuthorizationDeploymentSqlMariaDbTest extends TestCase
{
    private const DATABASE_PREFIX = 'auth_ctx_sql_test_';

    private const STAGE_ONE = '2026_08_22_000011_expand_authorization_context_columns';

    private const STAGE_TWO = '2026_08_22_000012_enforce_authorization_context_constraints';

    private const BENEFIT_MIGRATION = '2026_08_22_000001_add_half_day_mode_to_benefit_table';

    private string $root;

    private string $client;

    private string $host;

    private string $port;

    private string $user;

    private string $password;

    /** @var list<string> */
    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Set AUTH_CTX_MARIADB_TEST=1 to run destructive tests on disposable MariaDB databases.');
        }

        $this->root = dirname(__DIR__, 3);
        $this->client = (string) (getenv('AUTH_CTX_MARIADB_CLIENT') ?: 'mariadb');
        $this->host = (string) (getenv('AUTH_CTX_MARIADB_HOST') ?: '127.0.0.1');
        $this->port = (string) (getenv('AUTH_CTX_MARIADB_PORT') ?: '3306');
        $this->user = (string) getenv('AUTH_CTX_MARIADB_USER');
        $this->password = (string) getenv('AUTH_CTX_MARIADB_PASSWORD');

        if ($this->user === '') {
            $this->markTestSkipped('AUTH_CTX_MARIADB_USER is required for disposable MariaDB deployment tests.');
        }

        $version = $this->runClient(null, 'SELECT VERSION();');
        if ($version['exit'] !== 0 || ! str_contains($version['stdout'], '10.5.') || ! str_contains($version['stdout'], 'MariaDB')) {
            $this->markTestSkipped('The configured disposable server must be MariaDB 10.5.');
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->databases) as $database) {
            $this->assertDisposableDatabaseName($database);
            $dropped = $this->runClient(null, sprintf('DROP DATABASE IF EXISTS `%s`;', $database));
            if ($dropped['exit'] !== 0) {
                throw new RuntimeException('Disposable MariaDB cleanup failed: '.$dropped['output']);
            }
        }

        parent::tearDown();
    }

    public function test_ready_deployment_and_completed_stage_two_rerun_are_idempotent(): void
    {
        $database = $this->legacyDatabase();

        $first = $this->runOneRun($database);
        $this->assertSame(0, $first['exit'], $first['output']);
        $this->assertStringContainsString('PHASE 9 - COMPLETE', $first['stdout']);
        $this->assertStringNotContainsString('1295', $first['output']);
        $this->assertStringNotContainsString('1267', $first['output']);
        $this->assertFinalStageTwoState($database);

        $second = $this->runOneRun($database);
        $this->assertSame(0, $second['exit'], $second['output']);
        $this->assertFinalStageTwoState($database);
        $this->assertSame(1, $this->migrationCount($database, self::STAGE_ONE));
        $this->assertSame(1, $this->migrationCount($database, self::STAGE_TWO));
        $this->assertBenefitMigrationUntouched($database);
    }

    public function test_not_ready_stop_retains_stage_one_and_resumes_after_remediation(): void
    {
        $database = $this->legacyDatabase();
        $this->execute($database, "INSERT INTO muser (id, username, uname) VALUES (3, 'unresolved', 'unresolved');");

        $stopped = $this->runOneRun($database);
        $this->assertNotSame(0, $stopped['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $stopped['output']);
        $this->assertStringContainsString(
            'Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not applied.',
            $stopped['output']
        );
        $this->assertStringNotContainsString('1295', $stopped['output']);
        $this->assertSame(1, $this->migrationCount($database, self::STAGE_ONE));
        $this->assertSame(0, $this->migrationCount($database, self::STAGE_TWO));
        $this->assertStageTwoArtifacts($database, false);
        $this->assertSame(1, $this->scalar($database, "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='auth_ctx_assert_deployment_result';"));

        $this->execute($database, "INSERT INTO model_has_roles (role_id, model_type, model_id) VALUES (2, 'App\\\\Models\\\\UserManagement\\\\UserModel', 3);");
        $resumed = $this->runOneRun($database);
        $this->assertSame(0, $resumed['exit'], $resumed['output']);
        $this->assertFinalStageTwoState($database);
        $this->assertSame(0, $this->scalar($database, "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE() AND ROUTINE_NAME='auth_ctx_assert_deployment_result';"));
        $this->assertBenefitMigrationUntouched($database);
    }

    public function test_partial_stage_one_resumes_under_mixed_collations(): void
    {
        $database = $this->legacyDatabase();
        $this->runSqlFile($database, 'database/deployment/authorization_context/03_expand_schema.sql');
        $this->runSqlFile($database, 'database/deployment/authorization_context/04_deterministic_backfill.sql');

        $this->assertSame(1, $this->migrationCount($database, self::STAGE_ONE));
        $this->assertSame(0, $this->migrationCount($database, self::STAGE_TWO));

        $resumed = $this->runOneRun($database);
        $this->assertSame(0, $resumed['exit'], $resumed['output']);
        $this->assertStringNotContainsString('1267', $resumed['output']);
        $this->assertFinalStageTwoState($database);
        $this->assertBenefitMigrationUntouched($database);
    }

    public function test_assertion_procedure_fails_closed_with_distinct_messages(): void
    {
        $database = $this->legacyDatabase();
        $this->installAssertionProcedure($database);

        $enforcement = $this->runClient($database, 'CALL auth_ctx_assert_deployment_result(NULL, 1);');
        $this->assertNotSame(0, $enforcement['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $enforcement['output']);
        $this->assertStringContainsString('Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not applied.', $enforcement['output']);
        $this->assertStringNotContainsString('1295', $enforcement['output']);

        $final = $this->runClient($database, 'CALL auth_ctx_assert_deployment_result(1, 0);');
        $this->assertNotSame(0, $final['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $final['output']);
        $this->assertStringContainsString('Stage 2 did not reach the approved final schema; inspect the reported state.', $final['output']);
        $this->assertStringNotContainsString('1295', $final['output']);

        $nullFinal = $this->runClient($database, 'CALL auth_ctx_assert_deployment_result(1, NULL);');
        $this->assertNotSame(0, $nullFinal['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $nullFinal['output']);
        $this->assertStringContainsString('Stage 2 did not reach the approved final schema; inspect the reported state.', $nullFinal['output']);
        $this->assertStringNotContainsString('1295', $nullFinal['output']);

        $unexpected = $this->runClient($database, 'CALL auth_ctx_assert_deployment_result(2, 1);');
        $this->assertNotSame(0, $unexpected['exit']);
        $this->assertStringContainsString('Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not applied.', $unexpected['output']);

        $pass = $this->runClient($database, 'CALL auth_ctx_assert_deployment_result(1, 1);');
        $this->assertSame(0, $pass['exit'], $pass['output']);
    }

    public function test_staged_enforcement_direct_signal_stops_and_reruns_without_collision(): void
    {
        $database = $this->legacyDatabase();
        $this->execute($database, "INSERT INTO muser (id, username, uname) VALUES (3, 'staged-unresolved', 'staged-unresolved');");
        $stopped = $this->runOneRun($database);
        $this->assertNotSame(0, $stopped['exit']);

        $enforceStopped = $this->runSqlFile($database, 'database/deployment/authorization_context/07_enforce_constraints.sql', false);
        $this->assertNotSame(0, $enforceStopped['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $enforceStopped['output']);
        $this->assertStringContainsString('Authorization contexts remain unresolved; Stage 2 aborted before DDL.', $enforceStopped['output']);
        $this->assertStringNotContainsString('1295', $enforceStopped['output']);

        $this->execute($database, "INSERT INTO model_has_roles (role_id, model_type, model_id) VALUES (2, 'App\\\\Models\\\\UserManagement\\\\UserModel', 3);");
        $this->execute($database, "UPDATE muser SET account_context='backoffice' WHERE id=3;");
        $enforceResumed = $this->runSqlFile($database, 'database/deployment/authorization_context/07_enforce_constraints.sql');
        $this->assertSame(0, $enforceResumed['exit'], $enforceResumed['output']);
        $this->assertFinalStageTwoState($database);
    }

    public function test_dangling_role_permission_target_blocks_all_sql_paths_then_resumes(): void
    {
        $database = $this->legacyDatabase();
        $this->execute($database, 'INSERT INTO role_has_permissions (permission_id, role_id) VALUES (999999, 2);');

        $stopped = $this->runOneRun($database);
        $this->assertControlledStageOneStop($database, $stopped);

        $diagnostics = $this->runSqlFile($database, 'database/deployment/authorization_context/06_verify_backfill.sql');
        $this->assertStringContainsString('BLOCKING_DANGLING_ROLE_PERMISSION_TARGET', $diagnostics['stdout']);

        $staged = $this->runSqlFile($database, 'database/deployment/authorization_context/07_enforce_constraints.sql', false);
        $this->assertNotSame(0, $staged['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $staged['output']);
        $this->assertStringNotContainsString('1295', $staged['output']);

        $this->execute($database, 'DELETE FROM role_has_permissions WHERE permission_id=999999 AND role_id=2;');
        $resumed = $this->runOneRun($database);
        $this->assertSame(0, $resumed['exit'], $resumed['output']);
        $this->assertFinalStageTwoState($database);
    }

    public function test_missing_user_role_pivot_is_reported_but_does_not_block_stage_two(): void
    {
        $database = $this->legacyDatabase();
        $this->execute($database, "INSERT INTO model_has_roles (role_id, model_type, model_id) VALUES (2, 'App\\\\Models\\\\UserManagement\\\\UserModel', 999998);");

        $this->runSqlFile($database, 'database/deployment/authorization_context/03_expand_schema.sql');
        $this->runSqlFile($database, 'database/deployment/authorization_context/04_deterministic_backfill.sql');
        $diagnostics = $this->runSqlFile($database, 'database/deployment/authorization_context/06_verify_backfill.sql');
        $this->assertStringContainsString('NONBLOCKING_ORPHAN_MODEL_HAS_ROLE_OWNER', $diagnostics['stdout']);

        $enforced = $this->runSqlFile($database, 'database/deployment/authorization_context/07_enforce_constraints.sql');
        $this->assertSame(0, $enforced['exit'], $enforced['output']);
        $this->assertFinalStageTwoState($database);
        $this->assertSame(1, $this->scalar($database, 'SELECT COUNT(*) FROM model_has_roles WHERE model_id=999998;'));
    }

    private function legacyDatabase(): string
    {
        $database = self::DATABASE_PREFIX.strtolower(bin2hex(random_bytes(6)));
        $this->assertDisposableDatabaseName($database);
        $created = $this->runClient(null, sprintf('CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;', $database));
        if ($created['exit'] !== 0) {
            throw new RuntimeException($created['output']);
        }
        $this->databases[] = $database;
        $this->runSqlFile($database, 'tests/Fixtures/authorization_context/legacy_schema_mariadb.sql');

        return $database;
    }

    private function runOneRun(string $database): array
    {
        $sql = "SET collation_connection='utf8mb4_general_ci';\n".$this->file(
            'database/deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'
        );

        return $this->runClient($database, $sql);
    }

    private function installAssertionProcedure(string $database): void
    {
        $sql = $this->file('database/deployment/authorization_context/11_authorization_context_one_run_mariadb.sql');
        if (preg_match('/DROP PROCEDURE IF EXISTS auth_ctx_assert_deployment_result\\$\\$.*?END\\$\\$/s', $sql, $match) !== 1) {
            throw new RuntimeException('The assertion procedure could not be extracted from the one-run package.');
        }

        $result = $this->runClient($database, "DELIMITER $$\n".$match[0]."\nDELIMITER ;\n");
        $this->assertSame(0, $result['exit'], $result['output']);
    }

    private function runSqlFile(string $database, string $relativePath, bool $assertSuccess = true): array
    {
        $result = $this->runClient($database, $this->file($relativePath));
        if ($assertSuccess) {
            $this->assertSame(0, $result['exit'], $result['output']);
        }

        return $result;
    }

    private function file(string $relativePath): string
    {
        $contents = file_get_contents($this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($contents === false) {
            throw new RuntimeException('Unable to read '.$relativePath);
        }

        return $contents;
    }

    private function execute(string $database, string $sql): void
    {
        $result = $this->runClient($database, $sql);
        $this->assertSame(0, $result['exit'], $result['output']);
    }

    private function scalar(string $database, string $sql): int
    {
        $result = $this->runClient($database, $sql);
        $this->assertSame(0, $result['exit'], $result['output']);

        return (int) trim($result['stdout']);
    }

    private function migrationCount(string $database, string $migration): int
    {
        $escaped = str_replace("'", "''", $migration);

        return $this->scalar($database, "SELECT COUNT(*) FROM migrations WHERE BINARY migration=BINARY '{$escaped}';");
    }

    private function assertFinalStageTwoState(string $database): void
    {
        $this->assertSame(1, $this->migrationCount($database, self::STAGE_ONE));
        $this->assertSame(1, $this->migrationCount($database, self::STAGE_TWO));
        $this->assertStageTwoArtifacts($database, true);
    }

    private function assertControlledStageOneStop(string $database, array $result): void
    {
        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('ERROR 1644 (45000)', $result['output']);
        $this->assertStringContainsString(
            'Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not applied.',
            $result['output']
        );
        $this->assertStringNotContainsString('1295', $result['output']);
        $this->assertSame(1, $this->migrationCount($database, self::STAGE_ONE));
        $this->assertSame(0, $this->migrationCount($database, self::STAGE_TWO));
        $this->assertStageTwoArtifacts($database, false);
    }

    private function assertStageTwoArtifacts(string $database, bool $present): void
    {
        $expected = $present ? 1 : 0;
        $this->assertSame($expected, $this->scalar($database, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND COLUMN_NAME='employee_account_employee_id';"));
        $this->assertSame($expected, $this->scalar($database, "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='muser' AND INDEX_NAME='muser_one_employee_account_uq';"));
        $this->assertSame($present ? 3 : 0, $this->scalar($database, "SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ('muser_account_context_chk','muser_employee_link_chk','permissions_context_chk');"));
    }

    private function assertBenefitMigrationUntouched(string $database): void
    {
        $this->assertSame(1, $this->migrationCount($database, self::BENEFIT_MIGRATION));
        $this->assertSame(7, $this->scalar($database, "SELECT batch FROM migrations WHERE BINARY migration=BINARY '".self::BENEFIT_MIGRATION."';"));
    }

    private function assertDisposableDatabaseName(string $database): void
    {
        if (preg_match('/\\A'.preg_quote(self::DATABASE_PREFIX, '/').'[a-f0-9]{12}\\z/', $database) !== 1) {
            throw new RuntimeException('Refusing destructive MariaDB operation outside the disposable authorization-test prefix.');
        }
    }

    /** @return array{exit:int,stdout:string,stderr:string,output:string} */
    private function runClient(?string $database, string $sql): array
    {
        $arguments = [
            $this->client,
            '--batch',
            '--raw',
            '--skip-column-names',
            '--default-character-set=utf8mb4',
            '--host='.$this->host,
            '--port='.$this->port,
            '--user='.$this->user,
        ];
        if (strtolower(pathinfo($this->client, PATHINFO_FILENAME)) !== 'mysql') {
            array_splice($arguments, 1, 0, '--abort-source-on-error');
        }
        if ($database !== null) {
            $this->assertDisposableDatabaseName($database);
            $arguments[] = '--database='.$database;
        }

        $process = new Process($arguments, $this->root, ['MYSQL_PWD' => $this->password]);
        $process->setInput($sql);
        $process->setTimeout(120);
        $process->run();

        return [
            'exit' => $process->getExitCode() ?? 1,
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
            'output' => $process->getOutput().$process->getErrorOutput(),
        ];
    }
}
