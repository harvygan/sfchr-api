<?php

namespace Tests\Feature\Authorization;

use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

abstract class AuthorizationContextTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DestructiveDatabaseGuard::assertSafeLaravelConnection(
            app()->environment(),
            DB::connection(),
        );
        Schema::dropAllTables();
        $this->createLegacyAuthorizationSchema();
        $this->seedLegacyAuthorizationData();
        $this->runAuthorizationContextMigrations();
        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Route::middleware(['web', 'auth', 'employee.context'])
            ->get('/_context-test/employee', fn () => response('employee-ok'));
        Route::middleware(['web', 'auth', 'backoffice.context'])
            ->get('/_context-test/backoffice', fn () => response('backoffice-ok'));
    }

    protected function role(string $name, bool $employee): Role
    {
        return Role::updateOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['is_employee_role' => $employee]
        );
    }

    protected function permission(string $name, string $context, string $group = 'test', string $subGroup = 'Permission'): Permission
    {
        return Permission::create([
            'name' => $name,
            'guard_name' => 'web',
            'permission_context' => $context,
            'fname' => $name,
            'group' => $group,
            'sub_group' => $subGroup,
            'sub_name' => 'Test',
        ]);
    }

    protected function account(string $context, ?int $employeeId, string $username = 'tester'): UserModel
    {
        return UserModel::create([
            'employee_id' => $employeeId,
            'account_context' => $context,
            'username' => $username,
            'uname' => $username,
            'fullname' => ucfirst($username),
            'position' => '',
            'spassword' => bcrypt('secret'),
        ]);
    }

    protected function employee(int $id): void
    {
        Schema::disableForeignKeyConstraints();
        \DB::table('employee')->insert([
            'id' => $id,
            'ecode' => 'E'.$id,
            'fname' => 'Test',
            'mname' => '',
            'lname' => 'Employee',
            'accname' => null,
            'accpass' => null,
            'dept' => null,
            'empos' => null,
        ]);
        Schema::enableForeignKeyConstraints();
    }

    private function createLegacyAuthorizationSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
            $table->string('accname')->nullable();
            $table->string('accpass')->nullable();
            $table->integer('dept')->nullable();
            $table->integer('empos')->nullable();
            $table->string('designation')->nullable();
        });

        Schema::create('emposition', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('title', 45)->nullable();
        });

        Schema::create('eminfo', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->string('image')->nullable();
            $table->integer('sex')->nullable();
            $table->integer('civilstatus')->nullable();
            $table->string('street')->nullable();
            $table->string('barangay')->nullable();
            $table->string('municipality')->nullable();
            $table->string('province')->nullable();
            $table->string('zipcode')->nullable();
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('announcement_views', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedInteger('employee_id');
            $table->dateTime('seen_at')->nullable();
        });

        Schema::create('muser', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('employee_id')->nullable();
            $table->integer('levid')->nullable();
            $table->integer('role_type')->nullable();
            $table->string('fullname')->nullable();
            $table->string('username')->nullable()->unique();
            $table->string('uname')->nullable();
            $table->integer('dept')->nullable();
            $table->string('position')->nullable();
            $table->integer('position_id')->nullable();
            $table->string('spassword')->nullable();
        });

        Schema::create('ulog', function (Blueprint $table): void {
            $table->increments('logid');
            $table->text('activity');
            $table->dateTime('logged_at')->nullable();
            $table->string('module_key')->nullable();
            $table->string('action_key')->nullable();
            $table->integer('actor_user_id')->nullable();
            $table->integer('employee_id')->nullable();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->string('fname')->nullable();
            $table->string('sub_name')->nullable();
            $table->string('group')->nullable();
            $table->string('sub_group')->nullable();
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
    }

    protected function applyStageTwo(): bool
    {
        return true;
    }

    protected function seedLegacyAuthorizationData(): void
    {
        // Override in migration-transition tests that need pre-Stage-1 rows.
    }

    private function runAuthorizationContextMigrations(): void
    {
        $expand = require database_path('migrations/2026_08_22_000011_expand_authorization_context_columns.php');
        $expand->up();

        DB::table('roles')->updateOrInsert(
            [
                'name' => (string) config('authorization.default_employee_role', 'employee'),
                'guard_name' => 'web',
            ],
            [
                'is_employee_role' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        if ($this->applyStageTwo()) {
            $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
            $enforce->up();
        }
    }
}
