<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\AdminSeeder;
use Database\Seeders\FeaturePermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoutePermissionsSeeder;
use RuntimeException;

class RoleWritingSeederSafetyTest extends StageOneAuthorizationContextTestCase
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

    public function test_permission_seeder_does_not_create_missing_disputed_roles(): void
    {
        $this->artisan('db:seed', ['--class' => PermissionSeeder::class])->assertSuccessful();

        $this->assertFalse(Role::query()->whereIn('name', self::DISPUTED)->exists());
        $this->assertFalse(Role::findByName('admin', 'web')->isEmployeeContext());
        $this->assertFalse(Role::findByName('administrator', 'web')->isEmployeeContext());
    }

    public function test_permission_seeder_preserves_unresolved_and_compatible_disputed_roles(): void
    {
        Role::create(['name' => 'hr_time_keeper', 'guard_name' => 'web', 'is_employee_role' => null]);
        $user = Role::create(['name' => 'user', 'guard_name' => 'web', 'is_employee_role' => false]);
        Permission::create([
            'name' => 'leave',
            'guard_name' => 'web',
            'permission_context' => Permission::CONTEXT_ADMIN,
        ]);

        $this->artisan('db:seed', ['--class' => PermissionSeeder::class])->assertSuccessful();

        $this->assertNull(Role::query()->where('name', 'hr_time_keeper')->value('is_employee_role'));
        $this->assertTrue($user->refresh()->hasPermissionTo('leave'));
    }

    public function test_permission_seeder_rejects_authoritative_conflict_without_overwrite(): void
    {
        Role::create(['name' => 'admin', 'guard_name' => 'web', 'is_employee_role' => true]);

        try {
            $this->artisan('db:seed', ['--class' => PermissionSeeder::class]);
            $this->fail('Expected authoritative role conflict.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Existing context was preserved', $exception->getMessage());
        }

        $this->assertTrue(Role::findByName('admin', 'web')->isEmployeeContext());
    }

    public function test_admin_and_route_seeders_create_only_explicit_authoritative_contexts(): void
    {
        $this->artisan('db:seed', ['--class' => AdminSeeder::class])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => RoutePermissionsSeeder::class])->assertSuccessful();

        foreach (['admin', 'hr', 'viewer'] as $name) {
            $this->assertFalse(Role::findByName($name, 'web')->isEmployeeContext());
        }
    }

    public function test_feature_seeder_rejects_unresolved_custom_default_employee_role(): void
    {
        config(['authorization.default_employee_role' => 'Custom Employee']);
        Role::create(['name' => 'Custom Employee', 'guard_name' => 'web', 'is_employee_role' => null]);

        try {
            $this->artisan('db:seed', ['--class' => FeaturePermissionSeeder::class]);
            $this->fail('Expected unresolved configured Employee role failure.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('requires explicit remediation', $exception->getMessage());
        }

        $this->assertNull(Role::query()->where('name', 'Custom Employee')->value('is_employee_role'));
    }
}
