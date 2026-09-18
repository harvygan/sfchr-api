<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\DTR\DtrEvaluationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

/**
 * Runtime mobile/API evidence on the disposable MariaDB runner.
 *
 * These tests intentionally use the real HTTP routes and the real mobile
 * middleware/service graph.  The schema is the smallest legacy-shaped slice
 * needed by those routes; it is not a replacement for the application's
 * historical database bootstrap.
 */
final class MobileApiRuntimeIntegrationTest extends TestCase
{
    private EmployeeModel $employeeA;
    private EmployeeModel $employeeB;
    private UserModel $userA;
    private UserModel $userB;
    private string $tokenA;
    private string $tokenB;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Mobile runtime integration requires disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();
        $this->seedAccountsAndEmployees();

        $this->tokenA = $this->login($this->userA, 'device-a');
        $this->tokenB = $this->login($this->userB, 'device-b');
    }

    public function test_login_token_persistence_expiry_revocation_and_employee_idor(): void
    {
        $this->postJson('/api/employee/profile')->assertUnauthorized();
        $this->withMobileToken('not-a-real-token')->postJson('/api/employee/profile', ['emid' => $this->employeeA->id])->assertUnauthorized();
        $this->withHeader('Authorization', 'Malformed token')->postJson('/api/employee/profile', ['emid' => $this->employeeA->id])->assertUnauthorized();

        $tokenRow = DB::table('mobile_api_tokens')->where('token_hash', hash('sha256', $this->tokenA))->first();
        self::assertNotNull($tokenRow);
        self::assertNotSame($this->tokenA, $tokenRow->token_hash);
        self::assertSame((int) $this->userA->employee_id, (int) $tokenRow->employee_id);

        $this->withMobileToken($this->tokenA)
            ->postJson('/api/employee/profile', ['emid' => $this->employeeA->id])
            ->assertOk()
            ->assertJsonPath('row.emid', $this->employeeA->id);

        $tokenState = DB::table('mobile_api_tokens')->where('token_hash', hash('sha256', $this->tokenA))->first();
        self::assertNotNull($tokenState);
        self::assertNull($tokenState->revoked_at, json_encode((array) $tokenState));
        self::assertTrue(Carbon::parse($tokenState->expires_at)->isFuture(), json_encode((array) $tokenState));
        $wrongEmployee = $this->withMobileToken($this->tokenA)
            ->postJson('/api/employee/profile', ['emid' => $this->employeeB->id]);
        self::assertSame(403, $wrongEmployee->status(), $wrongEmployee->getContent());

        $expired = $this->login($this->userA, 'expired-device');
        DB::table('mobile_api_tokens')->where('token_hash', hash('sha256', $expired))->update([
            'expires_at' => now()->subMinute(),
        ]);
        $this->withMobileToken($expired)->postJson('/api/employee/profile', ['emid' => $this->employeeA->id])->assertUnauthorized();

        $this->withMobileToken($this->tokenB)->postJson('/api/logout')->assertOk();
        $this->withMobileToken($this->tokenB)->postJson('/api/employee/profile', ['emid' => $this->employeeB->id])->assertUnauthorized();
        self::assertNotNull(DB::table('mobile_api_tokens')->where('token_hash', hash('sha256', $this->tokenB))->value('revoked_at'));
    }

    public function test_device_and_notification_ownership_is_server_scoped(): void
    {
        DB::table('empdev')->insert([
            ['emid' => $this->employeeA->id, 'device_id' => 'device-a', 'platform' => 'test'],
            ['emid' => $this->employeeB->id, 'device_id' => 'device-b', 'platform' => 'test'],
        ]);
        $notificationA = DB::table('emp_notification')->insertGetId([
            'emid' => $this->employeeA->id, 'title' => 'A', 'is_read' => 0,
        ]);
        $notificationB = DB::table('emp_notification')->insertGetId([
            'emid' => $this->employeeB->id, 'title' => 'B', 'is_read' => 0,
        ]);

        $this->withMobileToken($this->tokenA)
            ->postJson('/api/check-device', ['emid' => $this->employeeB->id, 'device_id' => 'device-b'])
            ->assertForbidden();

        $this->withMobileToken($this->tokenA)
            ->postJson('/api/unregister-device', ['emid' => $this->employeeB->id, 'device_id' => 'device-b'])
            ->assertForbidden();
        self::assertDatabaseHas('empdev', ['emid' => $this->employeeB->id, 'device_id' => 'device-b']);

        $response = $this->withMobileToken($this->tokenA)->getJson('/api/notifications/my');
        $response->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $notificationA);
        self::assertSame(0, (int) DB::table('emp_notification')->where('id', $notificationB)->value('is_read'));

        $this->withMobileToken($this->tokenA)
            ->postJson('/api/notifications/read', ['id' => $notificationB, 'emid' => $this->employeeB->id])
            ->assertForbidden();
        self::assertSame(0, (int) DB::table('emp_notification')->where('id', $notificationB)->value('is_read'));
    }

    public function test_events_are_assignment_scoped_and_event_record_uses_transactional_distance_path(): void
    {
        $today = now()->toDateString();
        $eventA = DB::table('events')->insertGetId([
            'title' => 'Assigned', 'description' => 'A', 'event_date' => $today,
            'event_time' => now()->subMinutes(1)->format('H:i:s'), 'address' => 'A',
            'latitude' => 14.5995, 'longitude' => 120.9842,
        ]);
        $eventB = DB::table('events')->insertGetId([
            'title' => 'Other', 'description' => 'B', 'event_date' => $today,
            'event_time' => now()->subMinutes(1)->format('H:i:s'), 'address' => 'B',
            'latitude' => 14.5995, 'longitude' => 120.9842,
        ]);
        $assignmentA = DB::table('event_assignments')->insertGetId([
            'event_id' => $eventA, 'employee_id' => $this->employeeA->id,
            'employee_code' => $this->employeeA->ecode, 'employee_name' => 'A',
        ]);
        DB::table('event_assignments')->insert([
            'event_id' => $eventB, 'employee_id' => $this->employeeB->id,
            'employee_code' => $this->employeeB->ecode, 'employee_name' => 'B',
        ]);
        DB::table('empdev')->insert(['emid' => $this->employeeA->id, 'device_id' => 'device-a', 'platform' => 'test']);

        $this->withMobileToken($this->tokenA)->postJson('/api/events/my')->assertOk()->assertJsonCount(1, 'rows');
        $eventBDetails = $this->withMobileToken($this->tokenA)->postJson('/api/events/details', ['event_id' => $eventB]);
        self::assertSame(404, $eventBDetails->status(), $eventBDetails->getContent());

        $this->withMobileToken($this->tokenA)->postJson('/api/events/record', [
            'event_id' => $eventB, 'device_id' => 'device-a', 'field' => 'time_in',
            'lat' => 14.5995, 'lng' => 120.9842,
        ])->assertNotFound();

        $this->withMobileToken($this->tokenA)->postJson('/api/events/record', [
            'event_id' => $eventA, 'device_id' => 'device-a', 'field' => 'time_in',
            'lat' => 14.5995, 'lng' => 120.9842,
        ])->assertOk();
        self::assertNotNull(DB::table('event_assignments')->where('id', $assignmentA)->value('time_in'));
        self::assertNull(DB::table('event_assignments')->where('event_id', $eventB)->value('time_in'));
    }

    public function test_geolocation_bounds_and_branch_authority_are_enforced(): void
    {
        DB::table('empdev')->insert(['emid' => $this->employeeA->id, 'device_id' => 'device-a', 'platform' => 'test']);
        $base = ['device_id' => 'device-a', 'field' => 'amin', 'lng' => 120.9842, 'idempotency_key' => 'geo-boundary'];

        $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', [...$base, 'lat' => 91])->assertStatus(422);
        $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', [...$base, 'lat' => 14.5995, 'lng' => 181])->assertStatus(422);
        $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', [...$base, 'lat' => 14.5995, 'lng' => 120.9900])->assertStatus(422);
        $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', [...$base, 'lat' => 14.5995, 'lng' => 120.9842])->assertOk();
    }

    public function test_attendance_is_idempotent_rejects_payload_reuse_and_feeds_canonical_dtr_evaluation(): void
    {
        DB::table('empdev')->insert(['emid' => $this->employeeA->id, 'device_id' => 'device-a', 'platform' => 'test']);
        $payload = [
            'device_id' => 'device-a', 'field' => 'amin', 'lat' => 14.5995,
            'lng' => 120.9842, 'accuracy' => 5, 'idempotency_key' => 'attendance-1',
        ];

        $first = $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', $payload);
        $first->assertOk()->assertJsonPath('idempotent', false)->assertJsonPath('row.emid', $this->employeeA->dtrid);
        $firstRowId = (int) $first->json('row.id');
        self::assertSame(1, DB::table('dtrrec')->where('emid', $this->employeeA->dtrid)->count());
        self::assertSame(1, DB::table('evaltime')->where('emdtrid', $this->employeeA->dtrid)->count());

        $second = $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', $payload);
        $second->assertOk()->assertJsonPath('idempotent', true)->assertJsonPath('row.id', $firstRowId);
        self::assertSame(1, DB::table('dtrrec')->where('emid', $this->employeeA->dtrid)->count());
        self::assertSame(1, DB::table('mobile_attendance_requests')->where('idempotency_key', 'attendance-1')->count());

        $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', [...$payload, 'field' => 'pmin'])
            ->assertStatus(422);
        self::assertSame(1, DB::table('dtrrec')->where('emid', $this->employeeA->dtrid)->count());
    }

    public function test_mobile_attendance_transaction_rolls_back_on_evaluation_failure(): void
    {
        DB::table('empdev')->insert(['emid' => $this->employeeA->id, 'device_id' => 'device-a', 'platform' => 'test']);
        $evaluation = $this->createMock(DtrEvaluationService::class);
        $evaluation->expects(self::once())
            ->method('reevaluateStoredDay')
            ->willThrowException(new \RuntimeException('synthetic evaluation failure'));
        $this->app->instance(DtrEvaluationService::class, $evaluation);

        $this->withMobileToken($this->tokenA)->postJson('/api/attendance/record', [
            'device_id' => 'device-a', 'field' => 'amin', 'lat' => 14.5995,
            'lng' => 120.9842, 'idempotency_key' => 'rollback-1',
        ])->assertStatus(422);

        self::assertSame(0, DB::table('dtrrec')->count());
        self::assertSame(0, DB::table('mobile_attendance_requests')->count());
    }

    public function test_backoffice_all_employee_status_requires_role_and_permission(): void
    {
        $employeeRole = Role::create(['name' => 'mobile-backoffice', 'guard_name' => 'web', 'is_employee_role' => false]);
        $permission = Permission::create([
            'name' => 'transdtr dtrrecord', 'guard_name' => 'web', 'permission_context' => Permission::CONTEXT_ADMIN,
            'fname' => 'DTR Record', 'group' => 'transactions', 'sub_group' => 'Page', 'sub_name' => 'DTR',
        ]);
        $employeeRole->givePermissionTo($permission);
        $backoffice = UserModel::query()->create([
            'employee_id' => null, 'account_context' => UserModel::CONTEXT_BACK_OFFICE,
            'username' => 'backoffice', 'uname' => 'backoffice', 'fullname' => 'Back Office',
            'spassword' => Hash::make('secret'), 'position' => '',
        ]);
        $backoffice->assignRole($employeeRole);
        $backofficeToken = $this->login($backoffice, null);

        $this->withMobileToken($this->tokenA)
            ->postJson('/api/attendance/history-all', ['fromDate' => now()->toDateString(), 'toDate' => now()->toDateString()])
            ->assertForbidden();
        $this->withMobileToken($backofficeToken)
            ->postJson('/api/attendance/history-all', ['fromDate' => now()->toDateString(), 'toDate' => now()->toDateString()])
            ->assertOk();
    }

    private function login(UserModel $user, ?string $device): string
    {
        $response = $this->postJson('/api/login', [
            'username' => $user->username,
            'pin' => 'secret',
            'device_id' => $device,
        ])->assertOk();

        return (string) $response->json('token');
    }

    private function withMobileToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('Accept', 'application/json');
    }

    private function seedAccountsAndEmployees(): void
    {
        DB::table('combranch')->insert([
            'id' => 1, 'code' => 'HQ', 'name' => 'Headquarters', 'address' => 'Test',
            'emplat' => 14.5995, 'emplng' => 120.9842,
        ]);
        $this->employeeA = EmployeeModel::query()->create([
            'ecode' => 'A-001', 'dtrid' => 1001, 'fname' => 'Alpha', 'lname' => 'Employee',
            'branch' => 1, 'emrem' => 1, 'employee_type' => 'regular', 'work_category' => 'office',
        ]);
        $this->employeeB = EmployeeModel::query()->create([
            'ecode' => 'B-002', 'dtrid' => 1002, 'fname' => 'Beta', 'lname' => 'Employee',
            'branch' => 1, 'emrem' => 1, 'employee_type' => 'regular', 'work_category' => 'office',
        ]);

        $role = Role::create(['name' => 'mobile-employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        $this->userA = UserModel::query()->create([
            'employee_id' => $this->employeeA->id, 'account_context' => UserModel::CONTEXT_EMPLOYEE,
            'username' => 'employee-a', 'uname' => 'employee-a', 'fullname' => 'Alpha Employee',
            'spassword' => Hash::make('secret'), 'position' => '',
        ]);
        $this->userB = UserModel::query()->create([
            'employee_id' => $this->employeeB->id, 'account_context' => UserModel::CONTEXT_EMPLOYEE,
            'username' => 'employee-b', 'uname' => 'employee-b', 'fullname' => 'Beta Employee',
            'spassword' => Hash::make('secret'), 'position' => '',
        ]);
        $this->userA->assignRole($role);
        $this->userB->assignRole($role);

        $weekday = now()->isoWeekday();
        DB::table('emsched')->insert([
            'emid' => $this->employeeA->id, 'sday' => $weekday,
            'sinam' => '08:00:00', 'soutam' => '12:00:00', 'sinpm' => '13:00:00', 'soutpm' => '17:00:00',
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('dtrid')->nullable();
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
            $table->integer('branch')->nullable();
            $table->integer('emrem')->default(1);
            $table->string('employee_type')->nullable();
            $table->string('work_category')->nullable();
        });
        Schema::create('combranch', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code')->nullable();
            $table->string('name')->nullable();
            $table->string('address')->nullable();
            $table->integer('headid')->nullable();
            $table->decimal('emplat', 10, 7)->nullable();
            $table->decimal('emplng', 10, 7)->nullable();
        });
        Schema::create('muser', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('employee_id')->nullable();
            $table->string('account_context')->nullable();
            $table->string('username')->unique();
            $table->string('uname')->nullable();
            $table->string('fullname')->nullable();
            $table->string('position')->nullable();
            $table->string('spassword')->nullable();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->boolean('is_employee_role')->nullable();
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->bigIncrements('id');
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
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
            $table->index(['model_id', 'model_type']);
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
            $table->index(['model_id', 'model_type']);
        });
        Schema::create('mobile_api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('device_id')->nullable();
            $table->dateTime('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('mobile_attendance_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('idempotency_key', 128);
            $table->unsignedBigInteger('dtr_record_id')->nullable();
            $table->date('attendance_date');
            $table->string('field', 16);
            $table->char('payload_hash', 64);
            $table->unsignedSmallInteger('response_status')->default(200);
            $table->longText('response_json')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'idempotency_key']);
        });
        Schema::create('empdev', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->string('device_id');
            $table->string('platform')->nullable();
            $table->string('device_name')->nullable();
            $table->boolean('biometric_enabled')->default(false);
            $table->string('biometric_type')->nullable();
            $table->text('fcm_token')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
        });
        Schema::create('dtrrec', function (Blueprint $table): void {
            $table->id();
            $table->integer('emid');
            $table->date('dtrdate');
            $table->time('amin')->nullable();
            $table->time('amout')->nullable();
            $table->time('pmin')->nullable();
            $table->time('pmout')->nullable();
            $table->time('otin')->nullable();
            $table->time('otout')->nullable();
            $table->string('location')->nullable();
            $table->boolean('onsite')->nullable();
            $table->string('device_id')->nullable();
            $table->string('auth_method')->nullable();
            $table->string('biometric_type')->nullable();
        });
        Schema::create('evaltime', function (Blueprint $table): void {
            $table->id();
            $table->integer('emdtrid');
            $table->date('ddate');
            $table->integer('nlateam')->default(0);
            $table->integer('nlateoutam')->default(0);
            $table->integer('nlatepm')->default(0);
            $table->integer('nlateoutpm')->default(0);
            $table->integer('otime')->default(0);
            $table->integer('dtype')->nullable();
            $table->string('nday')->nullable();
            $table->unique(['emdtrid', 'ddate']);
        });
        Schema::create('dtrrecprint', function (Blueprint $table): void {
            $table->id();
            $table->integer('emid');
            $table->date('dtrdate');
            $table->string('amin')->nullable();
            $table->string('amout')->nullable();
            $table->string('pmin')->nullable();
            $table->string('pmout')->nullable();
            $table->string('otin')->nullable();
            $table->string('otout')->nullable();
            $table->integer('olev')->default(0);
            $table->integer('cntprob')->default(0);
        });
        Schema::create('emsched', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->unsignedTinyInteger('sday');
            $table->time('sinam')->nullable();
            $table->time('soutam')->nullable();
            $table->time('sinpm')->nullable();
            $table->time('soutpm')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::create('schedspecial', function (Blueprint $table): void {
            $table->id();
            $table->string('emid');
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->timestamp('initialized_from_weekly_at')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('schedspecialdet', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('schedspec');
            $table->date('specdate');
            $table->string('day_type')->nullable();
            $table->boolean('is_overnight')->default(false);
            $table->time('amintime')->nullable();
            $table->time('amouttime')->nullable();
            $table->time('pmintime')->nullable();
            $table->time('pmouttime')->nullable();
        });
        Schema::create('emp_notification', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->unsignedBigInteger('event_id')->nullable();
            $table->string('title')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('event_date');
            $table->time('event_time');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamps();
        });
        Schema::create('event_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('employee_id');
            $table->string('employee_code')->nullable();
            $table->string('employee_name')->nullable();
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->decimal('time_in_latitude', 10, 7)->nullable();
            $table->decimal('time_in_longitude', 10, 7)->nullable();
            $table->unsignedInteger('distance_at_time_in')->nullable();
            $table->unsignedInteger('distance_at_time_out')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'employee_id']);
        });
    }
}
