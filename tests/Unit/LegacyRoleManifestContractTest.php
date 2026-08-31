<?php

namespace Tests\Unit;

use App\Support\Authorization\LegacyRoleContextManifest;
use Database\Seeders\PermissionContextSeeder;
use Tests\TestCase;

class LegacyRoleManifestContractTest extends TestCase
{
    /** @var array<string, int> */
    private const EXPECTED = [
        'employee' => 1,
        'admin' => 0,
        'administrator' => 0,
        'hr' => 0,
        'viewer' => 0,
    ];

    public function test_php_and_sql_legacy_role_manifests_match_exactly(): void
    {
        $php = [];
        foreach (LegacyRoleContextManifest::entries() as $entry) {
            $this->assertSame('web', $entry['guard_name']);
            $php[$entry['name']] = (int) $entry['is_employee_role'];
        }
        $this->assertSame(self::EXPECTED, $php);

        $staged = file_get_contents(database_path('deployment/authorization_context/04_deterministic_backfill.sql'));
        preg_match("/name='employee'.*?is_employee_role IS NULL/s", $staged, $employeeMatch);
        preg_match("/name IN \(([^)]+)\)/", $staged, $backOfficeMatch);
        $stagedRoles = ['employee' => 1];
        foreach (str_getcsv($backOfficeMatch[1] ?? '', ',', "'") as $name) {
            $stagedRoles[trim($name, " '\"")] = 0;
        }
        $this->assertSame(self::EXPECTED, $stagedRoles);

        $oneRun = file_get_contents(database_path('deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'));
        preg_match('/INSERT INTO auth_ctx_role_manifest.*?VALUES\s*(.*?);/s', $oneRun, $manifestBlock);
        preg_match_all("/\('([^']+)',\s*'([^']+)',\s*([01])\)/", $manifestBlock[1] ?? '', $rows, PREG_SET_ORDER);
        $oneRunRoles = [];
        foreach ($rows as $row) {
            $this->assertSame('web', $row[2]);
            $oneRunRoles[$row[1]] = (int) $row[3];
        }
        $this->assertSame(self::EXPECTED, $oneRunRoles);
        $this->assertStringNotContainsString('2026_08_22_000001_add_half_day_mode_to_benefit_table', $oneRun);

        $migration = file_get_contents(database_path('migrations/2026_08_22_000011_expand_authorization_context_columns.php'));
        $this->assertStringContainsString('LegacyRoleContextManifest::entries()', $migration);
    }

    public function test_permission_manifest_remains_exact_and_disjoint(): void
    {
        $this->assertCount(276, PermissionContextSeeder::ADMIN_PERMISSIONS);
        $this->assertCount(84, PermissionContextSeeder::EMPLOYEE_PERMISSIONS);
        $this->assertCount(1, PermissionContextSeeder::SHARED_PERMISSIONS);
        $this->assertContains('employee official business print', PermissionContextSeeder::SHARED_PERMISSIONS);
        $this->assertContains('employee leave print', PermissionContextSeeder::EMPLOYEE_PERMISSIONS);

        $all = array_merge(
            PermissionContextSeeder::ADMIN_PERMISSIONS,
            PermissionContextSeeder::EMPLOYEE_PERMISSIONS,
            PermissionContextSeeder::SHARED_PERMISSIONS
        );
        $this->assertCount(361, array_unique($all));
        $this->assertCount(361, PermissionContextSeeder::contextMap());
        $this->assertSame('admin', PermissionContextSeeder::contextMap()['view approver setup']);
        $this->assertSame('admin', PermissionContextSeeder::contextMap()['manage approver setup']);
        $this->assertSame('shared', PermissionContextSeeder::contextMap()['employee official business print']);
        $this->assertSame('employee', PermissionContextSeeder::contextMap()['employee leave print']);
    }

    public function test_default_employee_role_matches_the_standalone_sql_contract(): void
    {
        $this->assertSame('employee', config('authorization.default_employee_role'));

        foreach (['06_verify_backfill.sql', '07_enforce_constraints.sql'] as $file) {
            $sql = file_get_contents(database_path('deployment/authorization_context/'.$file));
            $this->assertStringContainsString("SET @default_employee_role='employee'", $sql, $file);
        }

        $oneRun = file_get_contents(database_path('deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'));
        $this->assertStringContainsString("FROM roles WHERE name = 'employee' AND guard_name = 'web' AND is_employee_role = 1", $oneRun);
    }

    public function test_staged_enforcement_permission_manifests_match_php_exactly(): void
    {
        $expected = PermissionContextSeeder::contextMap();

        foreach (['06_verify_backfill.sql', '07_enforce_constraints.sql'] as $file) {
            $sql = file_get_contents(database_path('deployment/authorization_context/'.$file));
            preg_match_all(
                "/\\(p\\.permission_context='(admin|employee|shared)' AND BINARY p\\.name IN \\((.*?)\\)\\)/s",
                $sql,
                $matches,
                PREG_SET_ORDER,
            );

            $actual = [];
            foreach ($matches as $match) {
                foreach (str_getcsv($match[2], ',', "'") as $name) {
                    $actual[trim($name)] = $match[1];
                }
            }

            ksort($expected, SORT_STRING);
            ksort($actual, SORT_STRING);
            $this->assertSame($expected, $actual, $file);
        }
    }

    public function test_one_run_permission_manifest_matches_php_exactly(): void
    {
        $sql = file_get_contents(database_path('deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'));
        preg_match_all(
            "/SELECT id, name, guard_name, '(admin|employee|shared)' FROM permissions\s+WHERE.*?(?:BINARY name = BINARY '([^']+)'|BINARY name IN \\((.*?)\\));/s",
            $sql,
            $matches,
            PREG_SET_ORDER,
        );

        $actual = [];
        foreach ($matches as $match) {
            if (($match[2] ?? '') !== '') {
                $actual[$match[2]] = $match[1];
                continue;
            }

            foreach (str_getcsv($match[3] ?? '', ',', "'") as $name) {
                $actual[trim($name)] = $match[1];
            }
        }

        $expected = PermissionContextSeeder::contextMap();
        ksort($expected, SORT_STRING);
        ksort($actual, SORT_STRING);
        $this->assertSame($expected, $actual);
    }
}
