<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Support\Payroll\AccountFilterScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class AccountFilterSafetyTest extends TestCase
{
    private bool $isolatedMariaDb = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (app()->environment() !== 'testing') {
            $this->markTestSkipped('Account filter safety tests require the testing environment.');
        }

        if (DB::connection()->getDriverName() === 'mariadb' && getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
            $this->isolatedMariaDb = true;
            $this->prepareIsolatedMariaDb();
        } elseif (DB::connection()->getDriverName() === 'sqlite'
            && in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::create('account_groups', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 20);
                $table->string('name', 100);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });

            Schema::create('combranch', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('name')->nullable();
                $table->boolean('account_filter_enabled')->default(false);
            });
        } else {
            $this->markTestSkipped('Account filter safety tests require the guarded isolated MariaDB database or SQLite PDO.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->isolatedMariaDb) {
            $this->cleanIsolatedMariaDb();
        } elseif (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            if (Schema::hasTable('combranch')) {
                Schema::drop('combranch');
            }

            if (Schema::hasTable('account_groups')) {
                Schema::drop('account_groups');
            }
        }

        parent::tearDown();
    }

    private function prepareIsolatedMariaDb(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        self::assertNotSame('dbpayroll-test', $database);
        self::assertSame(0, DB::table('employee')->count(), 'The isolated database must not contain employee rows.');
        self::assertSame(0, DB::table('payrelease')->count(), 'The isolated database must not contain payroll rows.');
        self::assertSame(0, DB::table('roles')->count(), 'The isolated database must not contain role rows.');
        self::assertSame(0, DB::table('muser')->count(), 'The isolated database must not contain user rows.');

        DB::table('account_groups')->delete();
        DB::table('combranch')->delete();
        DB::table('role_has_permissions')->delete();
        DB::table('model_has_roles')->delete();
        DB::table('model_has_permissions')->delete();
    }

    private function cleanIsolatedMariaDb(): void
    {
        DB::table('role_has_permissions')->delete();
        DB::table('model_has_roles')->delete();
        DB::table('model_has_permissions')->delete();
        DB::table('muser')->delete();
        DB::table('roles')->delete();
        DB::table('payrelease')->delete();
        DB::table('emsalary')->delete();
        DB::table('employee')->delete();
        DB::table('combranch')->delete();
        DB::table('account_groups')->delete();
    }

    public function test_nonempty_account_requires_a_specific_enabled_branch(): void
    {
        DB::table('account_groups')->insert([
            'code' => 'CYN',
            'name' => 'CYN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('combranch')->insert([
            ['id' => 1, 'name' => 'Disabled', 'account_filter_enabled' => false],
            ['id' => 2, 'name' => 'Enabled', 'account_filter_enabled' => true],
        ]);

        $this->assertInvalidAccountScope(null, 'CYN', 'specific branch');
        $this->assertInvalidAccountScope(1, 'CYN', 'branches with Account filtering enabled');
        $this->assertInvalidAccountScope(999, 'CYN', 'selected branch is invalid');

        self::assertSame('CYN', AccountFilterScope::normalize(2, 'cyn'));
    }

    public function test_unknown_and_inactive_accounts_are_rejected_but_empty_scope_is_preserved(): void
    {
        DB::table('account_groups')->insert([
            [
                'code' => 'CYN',
                'name' => 'CYN',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'LPG',
                'name' => 'LPG',
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('combranch')->insert([
            'id' => 1,
            'name' => 'Enabled',
            'account_filter_enabled' => true,
        ]);

        $this->assertInvalidAccountScope(1, 'UNKNOWN', 'invalid or inactive');
        $this->assertInvalidAccountScope(1, 'LPG', 'invalid or inactive');
        self::assertNull(AccountFilterScope::normalize(null, null));
        self::assertNull(AccountFilterScope::normalize(1, ''));
        self::assertNull(AccountFilterScope::normalize(1, '   '));
    }

    public function test_account_initialization_preserves_existing_configuration(): void
    {
        $createdAt = '2026-01-01 08:00:00';
        $updatedAt = '2026-01-02 08:00:00';

        DB::table('account_groups')->insert([
            'code' => 'CYN',
            'name' => 'Corporate Yellow Network',
            'is_active' => false,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        $migration = require database_path('migrations/2026_10_21_000002_create_account_groups_table.php');
        $migration->up();
        $migration->up();

        $existing = DB::table('account_groups')->where('code', 'CYN')->first();

        self::assertNotNull($existing);
        self::assertSame('Corporate Yellow Network', $existing->name);
        self::assertFalse((bool) $existing->is_active);
        self::assertSame($createdAt, $existing->created_at);
        self::assertSame($updatedAt, $existing->updated_at);
        self::assertSame(4, DB::table('account_groups')->count());
    }

    public function test_account_permission_initialization_uses_exact_backoffice_roles_only(): void
    {
        if (! $this->isolatedMariaDb) {
            Schema::create('permissions', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->string('fname')->nullable();
                $table->string('sub_name')->nullable();
                $table->string('group')->nullable();
                $table->string('sub_group')->nullable();
                $table->string('permission_context')->nullable();
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });

            Schema::create('roles', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->boolean('is_employee_role')->default(false);
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });

            Schema::create('role_has_permissions', function (Blueprint $table): void {
                $table->unsignedBigInteger('permission_id');
                $table->unsignedBigInteger('role_id');
                $table->primary(['permission_id', 'role_id']);
            });
        }

        $roleIds = [];
        foreach (['admin', 'administrator', 'super-admin', 'supervisor', 'admin assistant', 'hr', 'employee'] as $roleName) {
            $roleIds[$roleName] = DB::table('roles')->insertGetId([
                'name' => $roleName,
                'guard_name' => 'web',
                'is_employee_role' => $roleName === 'employee',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $unrelatedPermissionId = DB::table('permissions')
            ->where('name', 'view branch')
            ->where('guard_name', 'web')
            ->value('id');

        if ($unrelatedPermissionId === null) {
            $unrelatedPermissionId = DB::table('permissions')->insertGetId([
                'name' => 'existing unrelated permission',
                'guard_name' => 'web',
                'permission_context' => 'admin',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('role_has_permissions')->insert([
            'permission_id' => $unrelatedPermissionId,
            'role_id' => $roleIds['hr'],
        ]);

        $migration = require database_path('migrations/2026_10_21_000004_add_account_setup_permissions.php');
        $migration->up();

        $accountPermissionIds = DB::table('permissions')
            ->whereIn('name', ['view account', 'create account', 'update account', 'manage account status'])
            ->pluck('id');

        self::assertCount(4, $accountPermissionIds);

        $assignedRoleIds = DB::table('role_has_permissions')
            ->whereIn('permission_id', $accountPermissionIds)
            ->pluck('role_id')
            ->unique()
            ->all();

        self::assertEqualsCanonicalizing(
            [$roleIds['admin'], $roleIds['administrator'], $roleIds['super-admin']],
            $assignedRoleIds
        );
        self::assertDatabaseHas('role_has_permissions', [
            'permission_id' => $unrelatedPermissionId,
            'role_id' => $roleIds['hr'],
        ]);
    }

    private function assertInvalidAccountScope(?int $branchId, string $accountGroup, string $message): void
    {
        try {
            AccountFilterScope::normalize($branchId, $accountGroup);
            self::fail('The Account scope should have been rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('account_group', $exception->errors());
            self::assertStringContainsString($message, $exception->errors()['account_group'][0]);
        }
    }
}
