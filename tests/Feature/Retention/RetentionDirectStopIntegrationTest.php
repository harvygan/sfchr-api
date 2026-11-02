<?php

declare(strict_types=1);

namespace Tests\Feature\Retention;

use App\Models\EmployeeRetentionRequest;
use App\Models\EmployeeRetentionSetting;
use App\Models\UserManagement\UserModel;
use App\Services\EmployeeRetentionService;
use App\Services\Payroll\EmployeeRetentionDeductionService;
use App\Services\Payroll\PayrollProtectedDeductionFinalizationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class RetentionDirectStopIntegrationTest extends TestCase
{
    private array $tables = [
        'employee_retention_request_histories',
        'employee_retention_transactions',
        'employee_retention_schedules',
        'employee_retention_stop_requests',
        'employee_retention_settings',
        'employee_retention_requests',
        'payrelease',
        'model_has_permissions',
        'model_has_roles',
        'role_has_permissions',
        'permissions',
        'roles',
        'muser',
        'employee',
        'deduction',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Direct Retention stop integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        $this->dropFixtures();

        Schema::create('deduction', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code');
            $table->string('name')->nullable();
        });
        DB::table('deduction')->insert(['code' => EmployeeRetentionDeductionService::DEDUCTION_CODE, 'name' => 'Retention / Employee Savings']);

        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
        });
        DB::table('employee')->insert(['id' => 1, 'fname' => 'Test', 'mname' => 'Direct', 'lname' => 'Stop']);

        Schema::create('employee_retention_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_no');
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('approved_setting_id')->nullable();
            $table->string('status');
            $table->string('request_origin')->nullable();
            $table->unsignedInteger('operations_manager_employee_id')->nullable();
            $table->string('operations_manager_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_retention_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('retention_request_id')->nullable();
            $table->unsignedInteger('employee_id');
            $table->decimal('deduction_amount', 12, 2)->default(0);
            $table->decimal('deduction_percentage', 7, 4)->nullable();
            $table->string('deduction_type')->nullable();
            $table->string('deduction_method')->nullable();
            $table->string('deduction_frequency')->nullable();
            $table->string('payroll_coverage_type')->nullable();
            $table->string('status');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->dateTime('stopped_at')->nullable();
            $table->unsignedInteger('stopped_by')->nullable();
            $table->unsignedBigInteger('stop_request_id')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_retention_stop_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('retention_request_id');
            $table->unsignedBigInteger('retention_setting_id');
            $table->unsignedInteger('employee_id');
            $table->unsignedInteger('operations_manager_employee_id')->nullable();
            $table->string('reference_no');
            $table->text('stop_reason');
            $table->string('status');
            $table->string('origin')->nullable();
            $table->unsignedInteger('direct_actor_user_id')->nullable();
            $table->string('manager_status')->nullable();
            $table->unsignedInteger('manager_action_user_id')->nullable();
            $table->dateTime('manager_decided_at')->nullable();
            $table->text('manager_rejection_reason')->nullable();
            $table->string('hr_status')->nullable();
            $table->unsignedInteger('hr_action_user_id')->nullable();
            $table->dateTime('hr_decided_at')->nullable();
            $table->text('hr_rejection_reason')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('effective_at')->nullable();
            $table->string('employee_snapshot')->nullable();
            $table->string('operations_manager_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_retention_setting_id');
            $table->unsignedBigInteger('employee_retention_request_id');
            $table->unsignedInteger('installment_sequence');
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedTinyInteger('payroll_period');
            $table->string('payroll_coverage_type')->nullable();
            $table->string('deduction_method')->nullable();
            $table->decimal('scheduled_amount', 12, 2)->nullable();
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->string('status');
            $table->string('payroll_run_key')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_retention_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->unsignedBigInteger('retention_setting_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('transaction_type')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_retention_request_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_retention_request_id');
            $table->unsignedInteger('employee_id');
            $table->string('action');
            $table->text('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->unsignedInteger('actor_user_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('payrelease', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->unsignedTinyInteger('onhold')->default(0);
            $table->unsignedTinyInteger('payrel')->default(0);
            $table->unsignedSmallInteger('paytype')->default(6);
            $table->unsignedBigInteger('payid')->default(1);
            $table->string('payroll_run_key')->nullable();
            $table->string('payroll_coverage_type')->nullable();
            $table->date('payroll_coverage_from')->nullable();
            $table->date('payroll_coverage_to')->nullable();
            $table->json('protected_deduction_snapshot')->nullable();
        });

        Schema::create('muser', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id')->nullable();
            $table->string('fullname')->nullable();
            $table->string('username')->unique();
            $table->string('uname')->nullable();
            $table->string('spassword')->nullable();
            $table->string('account_context', 16);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->boolean('is_employee_role')->default(false);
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
            $table->string('permission_context', 16);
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

        $this->seedAuthorizationFixture();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            $this->dropFixtures();
        }

        parent::tearDown();
    }

    public function test_direct_stop_is_atomic_and_preserves_payroll_history(): void
    {
        $settingId = $this->activeAuthorization(1, 1);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 11, 'payroll_period' => 1, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 250, 'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 11, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 250, 'deducted_amount' => 0, 'status' => 'reversed', 'created_at' => now(), 'updated_at' => now()],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => 1, 'installment_sequence' => 3, 'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 2, 'payroll_coverage_type' => 'cutoff', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 250, 'deducted_amount' => 250, 'status' => 'deducted', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('employee_retention_transactions')->insert(['employee_id' => 1, 'retention_setting_id' => $settingId, 'amount' => 250, 'transaction_type' => 'payroll_deduction', 'created_at' => now(), 'updated_at' => now()]);
        $otherSettingId = $this->activeAuthorization(2, 1);

        $stop = app(\App\Services\RetentionStopService::class)->directStopByAdmin(
            EmployeeRetentionRequest::query()->findOrFail(1),
            77,
            'Administrative payroll review requires future deductions to stop.',
            '127.0.0.1',
            'retention-test'
        );

        $setting = EmployeeRetentionSetting::query()->findOrFail($settingId);
        self::assertSame(EmployeeRetentionSetting::STATUS_STOPPED, $setting->status);
        self::assertSame(77, (int) $setting->stopped_by);
        self::assertSame((int) $stop->id, (int) $setting->stop_request_id);
        self::assertSame(2, DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $settingId)->where('status', 'cancelled')->count());
        self::assertSame(1, DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $settingId)->where('status', 'deducted')->count());
        self::assertSame(250.0, (float) DB::table('employee_retention_transactions')->sum('amount'));
        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($otherSettingId)->status);
        self::assertSame('admin_direct', $stop->origin);
        self::assertSame(77, (int) $stop->direct_actor_user_id);
        self::assertNull($stop->manager_status);
        self::assertNull($stop->hr_status);
        self::assertNull($stop->approved_at);
        self::assertSame('retention_admin_direct_stopped', DB::table('employee_retention_request_histories')->value('action'));
        self::assertSame(77, (int) DB::table('employee_retention_request_histories')->value('actor_user_id'));
        self::assertCount(0, app(EmployeeRetentionDeductionService::class)->dueRowsForEmployee(1, 11, 2026, 1, null, 'cutoff', 0));
        self::assertFalse(app(EmployeeRetentionService::class)->isScheduleCollectible($setting->fresh(), $setting->schedules()->firstOrFail()));

        $this->expectException(ValidationException::class);
        app(\App\Services\RetentionStopService::class)->directStopByAdmin(EmployeeRetentionRequest::query()->findOrFail(1), 77, 'Duplicate stop attempt.');
    }

    public function test_direct_stop_permission_registration_is_exact_admin_only_and_idempotent(): void
    {
        $permissionId = (int) DB::table('permissions')
            ->where('name', 'transaction retention direct stop')
            ->value('id');
        $existingHrRoleId = (int) DB::table('roles')
            ->where('name', 'direct-stop-hr-role')
            ->value('id');

        DB::table('role_has_permissions')
            ->where('role_id', $existingHrRoleId)
            ->where('permission_id', $permissionId)
            ->delete();

        $adminRoleId = (int) DB::table('roles')->insertGetId([
            'name' => 'admin',
            'guard_name' => 'web',
            'is_employee_role' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $hrRoleId = (int) DB::table('roles')->insertGetId([
            'name' => 'hr',
            'guard_name' => 'web',
            'is_employee_role' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $employeeRoleId = (int) DB::table('roles')
            ->where('name', 'direct-stop-employee-role')
            ->value('id');
        $unrelatedPermissionId = (int) DB::table('permissions')->insertGetId([
            'name' => 'direct stop unrelated permission',
            'guard_name' => 'web',
            'fname' => 'Unrelated Permission',
            'sub_name' => 'Test',
            'group' => 'test',
            'sub_group' => 'Permission',
            'permission_context' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('role_has_permissions')->insert([
            ['permission_id' => $unrelatedPermissionId, 'role_id' => $adminRoleId],
            ['permission_id' => $unrelatedPermissionId, 'role_id' => $hrRoleId],
        ]);

        DB::table('muser')->insert([
            ['id' => 105, 'employee_id' => null, 'fullname' => 'Exact Admin', 'username' => 'exact-admin', 'uname' => 'exact-admin', 'spassword' => bcrypt('secret'), 'account_context' => 'backoffice'],
            ['id' => 106, 'employee_id' => null, 'fullname' => 'Exact HR', 'username' => 'exact-hr', 'uname' => 'exact-hr', 'spassword' => bcrypt('secret'), 'account_context' => 'backoffice'],
        ]);
        DB::table('model_has_roles')->insert([
            ['role_id' => $adminRoleId, 'model_type' => UserModel::class, 'model_id' => 105],
            ['role_id' => $hrRoleId, 'model_type' => UserModel::class, 'model_id' => 106],
        ]);

        app(\Database\Seeders\DirectStopRetentionPermissionSeeder::class)->run();
        app(\Database\Seeders\DirectStopRetentionPermissionSeeder::class)->run();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $directPermission = DB::table('permissions')
            ->where('name', 'transaction retention direct stop')
            ->where('guard_name', 'web')
            ->first();

        self::assertNotNull($directPermission);
        self::assertSame('Direct Stop Employee Retention', $directPermission->fname);
        self::assertSame('Retention Requests', $directPermission->sub_name);
        self::assertSame('transaction', $directPermission->group);
        self::assertSame('Permission', $directPermission->sub_group);
        self::assertSame('admin', $directPermission->permission_context);
        self::assertSame(1, DB::table('role_has_permissions')->where([
            'permission_id' => $directPermission->id,
            'role_id' => $adminRoleId,
        ])->count());
        self::assertSame(0, DB::table('role_has_permissions')->where([
            'permission_id' => $directPermission->id,
            'role_id' => $hrRoleId,
        ])->count());
        self::assertSame(0, DB::table('role_has_permissions')->where([
            'permission_id' => $directPermission->id,
            'role_id' => $employeeRoleId,
        ])->count());
        self::assertSame(1, DB::table('role_has_permissions')->where([
            'permission_id' => $unrelatedPermissionId,
            'role_id' => $adminRoleId,
        ])->count());
        self::assertSame(1, DB::table('role_has_permissions')->where([
            'permission_id' => $unrelatedPermissionId,
            'role_id' => $hrRoleId,
        ])->count());
        self::assertTrue(UserModel::query()->findOrFail(105)->hasPermissionTo('transaction retention direct stop', 'web'));
        self::assertFalse(UserModel::query()->findOrFail(106)->hasPermissionTo('transaction retention direct stop', 'web'));
    }

    public function test_pending_employee_stop_request_blocks_direct_stop_without_replacing_it(): void
    {
        $settingId = $this->activeAuthorization(1, 1);
        DB::table('employee_retention_stop_requests')->insert([
            'retention_request_id' => 1,
            'retention_setting_id' => $settingId,
            'employee_id' => 1,
            'reference_no' => 'STOP-EMPLOYEE-1',
            'stop_reason' => 'Employee request',
            'status' => 'pending_manager',
            'origin' => 'employee_request',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(\App\Services\RetentionStopService::class)->directStopByAdmin(EmployeeRetentionRequest::query()->findOrFail(1), 77, 'Administrative stop.');
            self::fail('Expected a pending employee stop request to block Direct Stop Retention.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('pending', strtolower($exception->getMessage()));
        }

        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);
        self::assertSame(1, DB::table('employee_retention_stop_requests')->count());
    }

    public function test_non_active_retention_statuses_are_rejected(): void
    {
        foreach ([
            EmployeeRetentionSetting::STATUS_STOPPED,
            EmployeeRetentionSetting::STATUS_COMPLETED,
            EmployeeRetentionSetting::STATUS_ENDED,
            EmployeeRetentionSetting::STATUS_CANCELLED,
            EmployeeRetentionSetting::STATUS_INACTIVE,
        ] as $index => $status) {
            $requestId = $index + 1;
            $settingId = $this->activeAuthorization($requestId, 1, $status);
            try {
                app(\App\Services\RetentionStopService::class)->directStopByAdmin(EmployeeRetentionRequest::query()->findOrFail($requestId), 77, 'Invalid status test.');
                self::fail("Expected {$status} Retention to be rejected.");
            } catch (ValidationException) {
                self::assertSame($status, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);
            }
        }
    }

    public function test_admin_and_hr_route_authorization_is_enforced(): void
    {
        $admin = UserModel::query()->where('username', 'direct-stop-admin')->firstOrFail();
        $hr = UserModel::query()->where('username', 'direct-stop-hr')->firstOrFail();
        $unauthorized = UserModel::query()->where('username', 'direct-stop-viewer')->firstOrFail();
        $employee = UserModel::query()->where('username', 'direct-stop-employee')->firstOrFail();

        $adminSettingId = $this->activeAuthorization(10, 1);
        $this->actingAs($admin, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 10]), [
                'stop_reason' => 'Admin verification stop.',
                'confirmed' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', EmployeeRetentionSetting::STATUS_STOPPED)
            ->assertJsonPath('data.origin', 'admin_direct');

        $adminStop = DB::table('employee_retention_stop_requests')->where('retention_setting_id', $adminSettingId)->first();
        self::assertNotNull($adminStop);
        self::assertSame(101, (int) $adminStop->direct_actor_user_id);

        $hrSettingId = $this->activeAuthorization(11, 1);
        $this->actingAs($hr, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 11]), [
                'stop_reason' => 'HR verification stop.',
                'confirmed' => 1,
            ])
            ->assertOk();

        $hrStop = DB::table('employee_retention_stop_requests')->where('retention_setting_id', $hrSettingId)->first();
        self::assertNotNull($hrStop);
        self::assertSame(102, (int) $hrStop->direct_actor_user_id);

        $unauthorizedSettingId = $this->activeAuthorization(12, 1);
        $this->actingAs($unauthorized, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 12]), [
                'stop_reason' => 'Should be rejected.',
                'confirmed' => 1,
            ])
            ->assertForbidden();
        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($unauthorizedSettingId)->status);

        $employeeSettingId = $this->activeAuthorization(13, 1);
        $this->actingAs($employee, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 13]), [
                'stop_reason' => 'Employee context must be rejected.',
                'confirmed' => 1,
            ])
            ->assertForbidden();
        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($employeeSettingId)->status);
    }

    public function test_reason_and_confirmation_are_required_without_mutation(): void
    {
        $admin = UserModel::query()->where('username', 'direct-stop-admin')->firstOrFail();
        $settingId = $this->activeAuthorization(20, 1);

        $this->actingAs($admin, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 20]), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stop_reason', 'confirmed']);

        $this->actingAs($admin, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 20]), [
                'stop_reason' => 'Reason without confirmation.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirmed']);

        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);
        self::assertSame(0, DB::table('employee_retention_stop_requests')->count());
        self::assertSame(0, DB::table('employee_retention_request_histories')->count());
    }

    public function test_direct_stop_refuses_to_execute_without_traceability_columns(): void
    {
        $settingId = $this->activeAuthorization(1, 1);

        Schema::table('employee_retention_stop_requests', function (Blueprint $table): void {
            $table->dropColumn(['origin', 'direct_actor_user_id']);
        });

        try {
            app(\App\Services\RetentionStopService::class)->directStopByAdmin(
                EmployeeRetentionRequest::query()->findOrFail(1),
                77,
                'Audit guard test.'
            );
            self::fail('Direct Stop should refuse to execute without traceability columns.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('traceability migration', strtolower($exception->getMessage()));
        }

        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);
        self::assertSame(0, DB::table('employee_retention_stop_requests')->count());
        self::assertSame(0, DB::table('employee_retention_request_histories')->count());
    }

    public function test_request_status_and_setting_association_are_rechecked(): void
    {
        $admin = UserModel::query()->where('username', 'direct-stop-admin')->firstOrFail();
        $settingId = $this->activeAuthorization(30, 1);
        DB::table('employee_retention_requests')->where('id', 30)->update(['status' => EmployeeRetentionRequest::STATUS_CANCELLED]);

        $this->actingAs($admin, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 30]), [
                'stop_reason' => 'Cancelled request must not stop.',
                'confirmed' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['setting']);

        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);

        $firstSettingId = $this->activeAuthorization(31, 1);
        $secondSettingId = $this->activeAuthorization(32, 1);
        DB::table('employee_retention_requests')->where('id', 31)->update(['approved_setting_id' => $secondSettingId]);

        $this->actingAs($admin, 'web')
            ->postJson(route('transaction.retention_requests.direct_stop', ['id' => 31]), [
                'stop_reason' => 'Mismatched setting must not stop.',
                'confirmed' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['setting']);

        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($firstSettingId)->status);
        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($secondSettingId)->status);
    }

    public function test_generated_unreleased_payroll_is_not_finalized_after_direct_stop(): void
    {
        $settingId = $this->activeAuthorization(40, 1);
        $scheduleId = DB::table('employee_retention_schedules')->insertGetId([
            'employee_retention_setting_id' => $settingId,
            'employee_retention_request_id' => 40,
            'installment_sequence' => 1,
            'payroll_year' => 2026,
            'payroll_month' => 11,
            'payroll_period' => 1,
            'payroll_coverage_type' => 'cutoff',
            'deduction_method' => 'fixed_amount',
            'scheduled_amount' => 250,
            'deducted_amount' => 0,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payrelease')->insert([
            'emid' => 1,
            'lmnth' => 11,
            'lyr' => 2026,
            'payprd' => 1,
            'onhold' => 0,
            'payrel' => 0,
            'paytype' => 6,
            'payid' => 1,
            'payroll_run_key' => 'generated-run-40',
            'payroll_coverage_type' => 'cutoff',
            'protected_deduction_snapshot' => json_encode([
                'version' => 1,
                'actions' => [[
                    'version' => 1,
                    'domain' => 'retention',
                    'kind' => 'deferred_current',
                    'amount_cents' => 25000,
                    'employee_id' => 1,
                    'setting_id' => $settingId,
                    'schedule_id' => $scheduleId,
                    'retention_schedule_id' => $scheduleId,
                    'source_type' => 'retention_schedule',
                    'original_year' => 2026,
                    'original_month' => 11,
                    'original_cutoff' => 1,
                    'reason_code' => 'minimum_take_home',
                    'protected_run_key' => 'protected-generated-run-40',
                    'payroll_run_key' => 'generated-run-40',
                    'month' => 11,
                    'year' => 2026,
                    'period' => 1,
                    'coverage_type' => 'cutoff',
                ]],
            ]),
        ]);

        app(\App\Services\RetentionStopService::class)->directStopByAdmin(
            EmployeeRetentionRequest::query()->findOrFail(40),
            101,
            'Stop before payroll release verification.'
        );

        try {
            app(PayrollProtectedDeductionFinalizationService::class)->releaseEmployeeScope(1, [
                'month' => 11,
                'year' => 2026,
                'cutoff' => 1,
                'on_hold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ]);
            self::fail('Stopped Retention should prevent unreleased payroll finalization.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('release was stopped', strtolower($exception->getMessage()));
        }

        self::assertSame(0, (int) DB::table('payrelease')->where('emid', 1)->value('payrel'));
        self::assertSame(0, DB::table('employee_retention_transactions')->count());
    }

    public function test_direct_stop_rolls_back_on_audit_failure(): void
    {
        $settingId = $this->activeAuthorization(50, 1);
        DB::table('employee_retention_schedules')->insert([
            'employee_retention_setting_id' => $settingId,
            'employee_retention_request_id' => 50,
            'installment_sequence' => 1,
            'payroll_year' => 2026,
            'payroll_month' => 11,
            'payroll_period' => 1,
            'payroll_coverage_type' => 'cutoff',
            'deduction_method' => 'fixed_amount',
            'scheduled_amount' => 250,
            'deducted_amount' => 0,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::unprepared('CREATE TRIGGER retention_direct_stop_test_failure BEFORE INSERT ON employee_retention_request_histories FOR EACH ROW SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'synthetic audit failure\'');

        try {
            app(\App\Services\RetentionStopService::class)->directStopByAdmin(
                EmployeeRetentionRequest::query()->findOrFail(50),
                101,
                'This operation must roll back.'
            );
            self::fail('Expected the synthetic audit failure to abort the direct stop transaction.');
        } catch (\Throwable $exception) {
            self::assertStringContainsString('synthetic audit failure', strtolower($exception->getMessage()));
        }

        self::assertSame(EmployeeRetentionSetting::STATUS_ACTIVE, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);
        self::assertSame(0, DB::table('employee_retention_stop_requests')->count());
        self::assertSame(1, DB::table('employee_retention_schedules')->where('status', 'pending')->count());
        self::assertSame(0, DB::table('employee_retention_request_histories')->count());
        self::assertSame(0.0, (float) DB::table('employee_retention_transactions')->sum('amount'));
    }

    public function test_concurrent_direct_stops_have_one_winner_and_one_rejection(): void
    {
        $settingId = $this->activeAuthorization(60, 1);
        DB::table('employee_retention_schedules')->insert([
            'employee_retention_setting_id' => $settingId,
            'employee_retention_request_id' => 60,
            'installment_sequence' => 1,
            'payroll_year' => 2026,
            'payroll_month' => 11,
            'payroll_period' => 1,
            'payroll_coverage_type' => 'cutoff',
            'deduction_method' => 'fixed_amount',
            'scheduled_amount' => 250,
            'deducted_amount' => 0,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::unprepared('CREATE TRIGGER retention_direct_stop_test_delay BEFORE UPDATE ON employee_retention_settings FOR EACH ROW BEGIN DO SLEEP(1); END');

        $worker = base_path('tests/Support/RetentionDirectStopConcurrentWorker.php');
        $first = new Process([PHP_BINARY, $worker, '60', '101', 'First concurrent stop.'], base_path());
        $second = new Process([PHP_BINARY, $worker, '60', '102', 'Second concurrent stop.'], base_path());
        $first->setTimeout(20);
        $second->setTimeout(20);

        try {
            $first->start();
            usleep(150000);
            $second->start();
            $first->wait();
            $second->wait();

            $exitCodes = [$first->getExitCode(), $second->getExitCode()];
            sort($exitCodes);
            self::assertSame([0, 2], $exitCodes, sprintf("Worker output:\n%s\n%s", $first->getOutput(), $second->getOutput()));
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS retention_direct_stop_test_delay');
        }

        self::assertSame(EmployeeRetentionSetting::STATUS_STOPPED, (string) EmployeeRetentionSetting::query()->findOrFail($settingId)->status);
        self::assertSame(1, DB::table('employee_retention_stop_requests')->where('retention_setting_id', $settingId)->count());
        self::assertSame(1, DB::table('employee_retention_request_histories')->where('action', 'retention_admin_direct_stopped')->count());
        self::assertSame(1, DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $settingId)->where('status', 'cancelled')->count());
    }

    private function seedAuthorizationFixture(): void
    {
        $permissionId = DB::table('permissions')->insertGetId([
            'name' => 'transaction retention direct stop',
            'guard_name' => 'web',
            'fname' => 'Direct Stop Employee Retention',
            'sub_name' => 'Retention Requests',
            'group' => 'transaction',
            'sub_group' => 'Permission',
            'permission_context' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roles = [
            'direct-stop-admin-role' => false,
            'direct-stop-hr-role' => false,
            'direct-stop-viewer-role' => false,
            'direct-stop-employee-role' => true,
        ];

        $roleIds = [];
        foreach ($roles as $name => $isEmployeeRole) {
            $roleIds[$name] = DB::table('roles')->insertGetId([
                'name' => $name,
                'guard_name' => 'web',
                'is_employee_role' => $isEmployeeRole,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('role_has_permissions')->insert([
            ['permission_id' => $permissionId, 'role_id' => $roleIds['direct-stop-admin-role']],
            ['permission_id' => $permissionId, 'role_id' => $roleIds['direct-stop-hr-role']],
        ]);

        DB::table('muser')->insert([
            ['id' => 101, 'employee_id' => null, 'fullname' => 'Direct Stop Admin', 'username' => 'direct-stop-admin', 'uname' => 'direct-stop-admin', 'spassword' => bcrypt('secret'), 'account_context' => 'backoffice'],
            ['id' => 102, 'employee_id' => null, 'fullname' => 'Direct Stop HR', 'username' => 'direct-stop-hr', 'uname' => 'direct-stop-hr', 'spassword' => bcrypt('secret'), 'account_context' => 'backoffice'],
            ['id' => 103, 'employee_id' => null, 'fullname' => 'Direct Stop Viewer', 'username' => 'direct-stop-viewer', 'uname' => 'direct-stop-viewer', 'spassword' => bcrypt('secret'), 'account_context' => 'backoffice'],
            ['id' => 104, 'employee_id' => 1, 'fullname' => 'Direct Stop Employee', 'username' => 'direct-stop-employee', 'uname' => 'direct-stop-employee', 'spassword' => bcrypt('secret'), 'account_context' => 'employee'],
        ]);

        DB::table('model_has_roles')->insert([
            ['role_id' => $roleIds['direct-stop-admin-role'], 'model_type' => UserModel::class, 'model_id' => 101],
            ['role_id' => $roleIds['direct-stop-hr-role'], 'model_type' => UserModel::class, 'model_id' => 102],
            ['role_id' => $roleIds['direct-stop-viewer-role'], 'model_type' => UserModel::class, 'model_id' => 103],
            ['role_id' => $roleIds['direct-stop-employee-role'], 'model_type' => UserModel::class, 'model_id' => 104],
        ]);
    }

    private function activeAuthorization(int $requestId, int $employeeId, string $settingStatus = 'active'): int
    {
        DB::table('employee_retention_requests')->insert([
            'id' => $requestId,
            'reference_no' => 'ATD-TEST-' . $requestId,
            'employee_id' => $employeeId,
            'status' => 'approved',
            'request_origin' => 'admin_created',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'retention_request_id' => $requestId,
            'employee_id' => $employeeId,
            'deduction_amount' => 250,
            'deduction_type' => 'fixed_amount',
            'deduction_method' => 'fixed_amount',
            'deduction_frequency' => 'semi_monthly',
            'payroll_coverage_type' => 'cutoff',
            'status' => $settingStatus,
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);

        return (int) $settingId;
    }

    private function dropFixtures(): void
    {
        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }
    }
}
