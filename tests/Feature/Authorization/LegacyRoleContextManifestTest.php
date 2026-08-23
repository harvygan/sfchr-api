<?php

namespace Tests\Feature\Authorization;

use App\Models\Role;
use App\Services\Authorization\AuthorizationContextDeploymentInspector;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Support\Authorization\LegacyRoleContextManifest;
use Database\Seeders\Concerns\ResolvesContextualRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class LegacyRoleContextManifestTest extends StageOneAuthorizationContextTestCase
{
    private const DISPUTED = [
        'hr_time_keeper',
        'it_assistant',
        'accounting_department',
        'user',
        'hr_recruitment',
        'hr_head',
        'audit_department',
    ];

    protected function seedLegacyAuthorizationData(): void
    {
        $roles = [
            ['name' => 'employee', 'guard_name' => 'web'],
            ['name' => 'admin', 'guard_name' => 'web'],
            ['name' => 'administrator', 'guard_name' => 'web'],
            ['name' => 'hr', 'guard_name' => 'web'],
            ['name' => 'viewer', 'guard_name' => 'web'],
            ['name' => 'admin', 'guard_name' => 'api'],
            ...array_map(fn (string $name): array => ['name' => $name, 'guard_name' => 'web'], self::DISPUTED),
            ['name' => 'custom_role', 'guard_name' => 'web'],
        ];

        DB::table('roles')->insert(array_map(fn (array $role): array => $role + [
            'created_at' => now(),
            'updated_at' => now(),
        ], $roles));
    }

    public function test_stage_one_classifies_only_authoritative_web_roles(): void
    {
        $expected = collect(LegacyRoleContextManifest::entries())->keyBy('name');

        foreach ($expected as $name => $entry) {
            $this->assertSame((int) $entry['is_employee_role'], (int) DB::table('roles')
                ->where(['name' => $name, 'guard_name' => 'web'])
                ->value('is_employee_role'));
        }

        foreach ([...self::DISPUTED, 'custom_role'] as $name) {
            $this->assertNull(DB::table('roles')->where(['name' => $name, 'guard_name' => 'web'])->value('is_employee_role'));
        }

        $this->assertNull(DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'api'])->value('is_employee_role'));
    }

    public function test_enforcement_reports_unresolved_and_authoritative_conflicts_separately(): void
    {
        DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->update(['is_employee_role' => true]);

        $result = app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true);

        $this->assertFalse($result['ready']);
        $this->assertContains(
            'authoritative role conflict: admin[web] is classified Employee; expected Back Office',
            $result['failures']
        );
        $this->assertTrue(collect($result['failures'])->contains(
            fn (string $failure): bool => str_contains($failure, 'unresolved role context: hr_time_keeper[web]')
        ));
        $this->assertTrue(app(AuthorizationContextReadinessService::class)->inspect(true)['ready']);
    }

    public function test_explicit_custom_role_is_preserved_and_not_an_authoritative_conflict(): void
    {
        DB::table('roles')->where(['name' => 'custom_role', 'guard_name' => 'web'])->update(['is_employee_role' => false]);
        DB::table('roles')->whereNull('is_employee_role')->update(['is_employee_role' => false]);

        $result = app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true);

        $this->assertFalse(collect($result['failures'])->contains(
            fn (string $failure): bool => str_contains($failure, 'custom_role')
        ));
    }

    public function test_stage_two_aborts_before_ddl_on_authoritative_conflict(): void
    {
        DB::table('roles')->whereNull('is_employee_role')->update(['is_employee_role' => false]);
        DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->update(['is_employee_role' => true]);
        $migration = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');

        try {
            $migration->up();
            $this->fail('Expected Stage 2 to reject the authoritative conflict.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('authoritative role classification conflicts exist', $exception->getMessage());
        }

        $definition = collect(Schema::getColumns('roles'))->firstWhere('name', 'is_employee_role');
        $this->assertTrue($definition['nullable']);
        $this->assertTrue((bool) DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->value('is_employee_role'));
    }

    public function test_seeder_helper_is_conflict_safe_and_never_creates_disputed_roles(): void
    {
        $helper = new class extends Seeder
        {
            use ResolvesContextualRoles;

            public function authoritative(string $name, bool $employee): Role
            {
                return $this->resolveAuthoritativeRole($name, $employee);
            }

            public function disputed(string $name, bool $employee): ?Role
            {
                return $this->findExplicitRoleForPermissions($name, $employee);
            }

            public function configuredEmployee(string $name): Role
            {
                return $this->resolveConfiguredEmployeeRole($name);
            }
        };

        DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->update(['is_employee_role' => null]);
        $this->assertFalse($helper->authoritative('admin', false)->isEmployeeContext());

        $this->assertNull($helper->disputed('missing_disputed_role', false));
        $this->assertFalse(Role::query()->where('name', 'missing_disputed_role')->exists());
        $this->assertNull($helper->disputed('user', false));
        $this->assertNull(Role::query()->where('name', 'user')->value('is_employee_role'));

        DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->update(['is_employee_role' => true]);
        $this->expectException(RuntimeException::class);
        $helper->authoritative('admin', false);
    }

    public function test_custom_default_employee_role_is_explicit_only_when_new(): void
    {
        $helper = new class extends Seeder
        {
            use ResolvesContextualRoles;

            public function configuredEmployee(string $name): Role
            {
                return $this->resolveConfiguredEmployeeRole($name);
            }
        };

        $created = $helper->configuredEmployee('Amazing Employee');
        $this->assertTrue($created->isEmployeeContext());

        Role::create(['name' => 'Unresolved Custom Employee', 'guard_name' => 'web', 'is_employee_role' => null]);
        $this->expectException(RuntimeException::class);
        $helper->configuredEmployee('Unresolved Custom Employee');
    }
}
