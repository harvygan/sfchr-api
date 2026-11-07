<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingLeaveController;
use App\Http\Controllers\Pages\Report\DtrFilling\DtrFillingOvertimeRequestController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\LeaveController as TransactionLeaveController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\ObTimeController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\OvertimeRequestController as TransactionOvertimeRequestController;
use App\Http\Controllers\Pages\Transactions\DtrFilling\ServiceChargeFilingController;
use App\Http\Controllers\Pages\Transactions\TravelPassController;
use App\Models\UserManagement\UserModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class DtrFilingFilterIntegrationTest extends TestCase
{
    private array $tables = [
        'service_charge_filings',
        'ovtimereq_segments',
        'travel_passes',
        'ovtimereq',
        'obtime',
        'leavefile',
        'employee',
        'comoffice',
        'combranch',
        'model_has_permissions',
        'model_has_roles',
        'role_has_permissions',
        'permissions',
        'roles',
        'muser',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('DTR filter integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        $this->dropFixtures();
        $this->createSchema();
        $this->seedAuthorization();
        $this->seedOrganization();
        $this->seedEmployees();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Auth::login(UserModel::query()->findOrFail(1));
    }

    protected function tearDown(): void
    {
        Auth::logout();

        if (getenv('AUTH_CTX_MARIADB_TEST') === '1') {
            $this->dropFixtures();
        }

        parent::tearDown();
    }

    public function test_ob_time_applies_inclusive_date_status_branch_and_department_filters(): void
    {
        DB::table('obtime')->insert([
            ['id' => 1, 'dtremid' => 101, 'filingdate' => '2026-11-01', 'dfdate' => '2026-11-01', 'dtdate' => '2026-11-01', 'lpurpos' => 'Boundary start', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 0],
            ['id' => 2, 'dtremid' => 101, 'filingdate' => '2026-11-30', 'dfdate' => '2026-11-30', 'dtdate' => '2026-11-30', 'lpurpos' => 'Boundary end pending', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 1],
            ['id' => 3, 'dtremid' => 101, 'filingdate' => '2026-12-01', 'dfdate' => '2026-12-01', 'dtdate' => '2026-12-01', 'lpurpos' => 'Outside range', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 0],
            ['id' => 4, 'dtremid' => 102, 'filingdate' => '2026-11-15', 'dfdate' => '2026-11-15', 'dtdate' => '2026-11-15', 'lpurpos' => 'Other department', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 0],
            ['id' => 5, 'dtremid' => 103, 'filingdate' => '2026-11-15', 'dfdate' => '2026-11-15', 'dtdate' => '2026-11-15', 'lpurpos' => 'Other branch', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 0],
            ['id' => 6, 'dtremid' => 101, 'filingdate' => '2026-11-15', 'dfdate' => '2026-11-15', 'dtdate' => '2026-11-15', 'lpurpos' => 'Leave record', 'typerec' => 2, 'obtype' => 1, 'noteapp' => 0],
        ]);

        $response = $this->invokeController(ObTimeController::class, 'load', [
            'from' => '2026-11-01',
            'to' => '2026-11-30',
            'status' => 'Approved',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([1], $this->ids($response, ['data', 'list']));

        $pending = $this->invokeController(ObTimeController::class, 'load', [
            'from' => '2026-11-30',
            'to' => '2026-11-30',
            'status' => 'For approval of immediate superior',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([2], $this->ids($pending, ['data', 'list']));
        self::assertCount(5, $this->ids($this->invokeController(ObTimeController::class, 'load', []), ['data', 'list']));
    }

    public function test_ob_time_accepts_independent_branch_and_department_filters(): void
    {
        $response = $this->invokeController(ObTimeController::class, 'load', [
            'branch' => 1,
            'department' => 21,
        ]);

        self::assertSame([], $this->ids($response, ['data', 'list']));
    }

    public function test_leave_uses_leave_records_status_mapping_duration_and_ob_restrictions(): void
    {
        DB::table('leavefile')->insert([
            ['id' => 201, 'emid' => 1, 'emdtrid' => 101, 'apprec' => 0, 'duration_type' => 'first_half'],
            ['id' => 202, 'emid' => 1, 'emdtrid' => 101, 'apprec' => 1, 'duration_type' => 'whole_day'],
            ['id' => 203, 'emid' => 2, 'emdtrid' => 102, 'apprec' => 2, 'duration_type' => 'second_half'],
        ]);

        DB::table('obtime')->insert([
            ['id' => 11, 'dtremid' => 101, 'filingdate' => '2026-11-01', 'dfdate' => '2026-11-01', 'dtdate' => '2026-11-01', 'lpurpos' => 'Pending leave', 'typerec' => 2, 'obtype' => 1, 'leavefile' => 201],
            ['id' => 12, 'dtremid' => 101, 'filingdate' => '2026-11-30', 'dfdate' => '2026-11-30', 'dtdate' => '2026-11-30', 'lpurpos' => 'Approved leave', 'typerec' => 2, 'obtype' => 1, 'leavefile' => 202],
            ['id' => 13, 'dtremid' => 102, 'filingdate' => '2026-11-30', 'dfdate' => '2026-11-30', 'dtdate' => '2026-11-30', 'lpurpos' => 'Disapproved leave', 'typerec' => 2, 'obtype' => 1, 'leavefile' => 203],
            ['id' => 14, 'dtremid' => 101, 'filingdate' => '2026-11-30', 'dfdate' => '2026-11-30', 'dtdate' => '2026-11-30', 'lpurpos' => 'Official business', 'typerec' => 1, 'obtype' => 1, 'leavefile' => 202],
        ]);

        $approved = $this->invokeController(DtrFillingLeaveController::class, 'list', [
            'date_from' => '2026-11-30',
            'date_to' => '2026-11-30',
            'status' => 'approved',
            'branch' => 1,
            'department' => 11,
        ]);

        $approvedData = $this->decodeResponse($approved)['data'];
        self::assertSame([202], array_column($approvedData, 'id'));
        self::assertSame('whole_day', $approvedData[0]['duration_type']);

        $pending = $this->invokeController(DtrFillingLeaveController::class, 'list', [
            'status' => 'pending',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([201], array_column($this->decodeResponse($pending)['data'], 'id'));
    }

    public function test_visible_transaction_leave_and_overtime_lists_apply_unified_filters(): void
    {
        DB::table('leavefile')->insert([
            ['id' => 211, 'emid' => 1, 'emdtrid' => 101, 'filingdate' => '2026-11-01', 'dincfdate' => '2026-11-01', 'dinctdate' => '2026-11-01', 'apprec' => 0, 'hrrev' => 0, 'duration_type' => 'first_half'],
            ['id' => 212, 'emid' => 1, 'emdtrid' => 101, 'filingdate' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'apprec' => 1, 'hrrev' => 1, 'duration_type' => 'whole_day'],
            ['id' => 213, 'emid' => 2, 'emdtrid' => 102, 'filingdate' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'apprec' => 2, 'hrrev' => 2, 'duration_type' => 'second_half'],
        ]);

        $approvedLeave = $this->invokeController(TransactionLeaveController::class, 'loadPending', [
            'from' => '2026-11-30',
            'to' => '2026-11-30',
            'status' => 'approved',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([212], $this->ids($approvedLeave, ['data', 'list']));

        $pendingLeave = $this->invokeController(TransactionLeaveController::class, 'loadPending', [
            'status' => 'pending',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([211], $this->ids($pendingLeave, ['data', 'list']));

        DB::table('ovtimereq')->insert([
            ['id' => 311, 'emid' => 1, 'emdtrid' => 101, 'datefiling' => '2026-11-01', 'dincfdate' => '2026-11-01', 'dinctdate' => '2026-11-01', 'appnoted' => 1, 'apphead' => 1, 'appreq' => 0, 'delclaim' => 0, 'hrrec' => 0, 'department_approver_source' => null],
            ['id' => 312, 'emid' => 1, 'emdtrid' => 101, 'datefiling' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'appnoted' => 1, 'apphead' => 1, 'appreq' => 0, 'delclaim' => 0, 'hrrec' => 0, 'department_approver_source' => 'setup'],
            ['id' => 313, 'emid' => 2, 'emdtrid' => 102, 'datefiling' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'appnoted' => 1, 'apphead' => 1, 'appreq' => 1, 'delclaim' => 0, 'hrrec' => 0, 'department_approver_source' => null],
            ['id' => 314, 'emid' => 3, 'emdtrid' => 103, 'datefiling' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'appnoted' => 1, 'apphead' => 1, 'appreq' => 1, 'delclaim' => 1, 'hrrec' => 0, 'department_approver_source' => null],
        ]);

        $departmentPending = $this->invokeController(TransactionOvertimeRequestController::class, 'load', [
            'from' => '2026-11-30',
            'to' => '2026-11-30',
            'status' => 'department_approver',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([312], $this->ids($departmentPending, ['data', 'list']));

        $deleted = $this->invokeController(TransactionOvertimeRequestController::class, 'load', [
            'status' => 'deleted',
        ]);

        self::assertSame([314], $this->ids($deleted, ['data', 'list']));
    }

    public function test_overtime_uses_canonical_status_resolver_and_organization_filters(): void
    {
        DB::table('ovtimereq')->insert([
            ['id' => 301, 'emid' => 1, 'emdtrid' => 101, 'datefiling' => '2026-11-01', 'dincfdate' => '2026-11-01', 'dinctdate' => '2026-11-01', 'purpose' => 'Selected approver', 'delclaim' => 0, 'appreq' => 0, 'department_approver_source' => null],
            ['id' => 302, 'emid' => 1, 'emdtrid' => 101, 'datefiling' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'purpose' => 'Department approver', 'delclaim' => 0, 'appreq' => 0, 'department_approver_source' => 'setup'],
            ['id' => 303, 'emid' => 2, 'emdtrid' => 102, 'datefiling' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'purpose' => 'Approved', 'delclaim' => 0, 'appreq' => 1, 'department_approver_source' => null],
            ['id' => 304, 'emid' => 3, 'emdtrid' => 103, 'datefiling' => '2026-11-30', 'dincfdate' => '2026-11-30', 'dinctdate' => '2026-11-30', 'purpose' => 'Deleted', 'delclaim' => 1, 'appreq' => 1, 'department_approver_source' => null],
        ]);

        $departmentPending = $this->invokeController(DtrFillingOvertimeRequestController::class, 'list', [
            'from' => '2026-11-30',
            'to' => '2026-11-30',
            'status' => 'department_approver',
            'branch' => 1,
            'department' => 11,
        ]);

        self::assertSame([302], array_column($this->decodeResponse($departmentPending)['data'], 'id'));

        $approved = $this->invokeController(DtrFillingOvertimeRequestController::class, 'list', ['status' => 'approved']);
        self::assertSame([303], array_column($this->decodeResponse($approved)['data'], 'id'));

        $deleted = $this->invokeController(DtrFillingOvertimeRequestController::class, 'list', ['status' => 'deleted']);
        self::assertSame([304], array_column($this->decodeResponse($deleted)['data'], 'id'));
    }

    public function test_travel_pass_uses_persisted_branch_and_current_department_filters(): void
    {
        DB::table('travel_passes')->insert([
            ['id' => 401, 'employee_id' => 1, 'branch_id' => 1, 'driver' => 'Driver 1', 'vehicle_plate' => 'AAA-001', 'travel_date' => '2026-11-01', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 402, 'employee_id' => 2, 'branch_id' => 2, 'driver' => 'Driver 2', 'vehicle_plate' => 'BBB-002', 'travel_date' => '2026-11-30', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 403, 'employee_id' => 3, 'branch_id' => 1, 'driver' => 'Driver 3', 'vehicle_plate' => 'CCC-003', 'travel_date' => '2026-12-01', 'status' => 'rejected', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 404, 'employee_id' => 4, 'branch_id' => 1, 'driver' => 'Driver 4', 'vehicle_plate' => 'DDD-004', 'travel_date' => '2026-11-15', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $branchOne = $this->invokeController(TravelPassController::class, 'list', [
            'from' => '2026-11-01',
            'to' => '2026-11-30',
            'branch_id' => 1,
        ]);

        $branchOneIds = array_column($this->decodeResponse($branchOne)['data'], 'id');
        sort($branchOneIds);
        self::assertSame([401, 404], $branchOneIds);

        $departmentAfterTransfer = $this->invokeController(TravelPassController::class, 'list', [
            'department_id' => 21,
            'status' => 'approved',
        ]);

        self::assertSame([404], array_column($this->decodeResponse($departmentAfterTransfer)['data'], 'id'));

        $branchTwo = $this->invokeController(TravelPassController::class, 'list', ['branch_id' => 2]);
        self::assertSame([402], array_column($this->decodeResponse($branchTwo)['data'], 'id'));
    }

    public function test_service_charge_branch_filter_preserves_period_status_and_department_filters(): void
    {
        DB::table('service_charge_filings')->insert([
            ['id' => 501, 'employee_id' => 1, 'payroll_month' => 11, 'payroll_year' => 2026, 'payroll_period' => 1, 'filing_date' => '2026-11-01', 'service_charge_amount' => 100.00, 'status' => 'pending', 'applied_to_payroll' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 502, 'employee_id' => 2, 'payroll_month' => 11, 'payroll_year' => 2026, 'payroll_period' => 1, 'filing_date' => '2026-11-01', 'service_charge_amount' => 200.00, 'status' => 'pending', 'applied_to_payroll' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 503, 'employee_id' => 1, 'payroll_month' => 11, 'payroll_year' => 2026, 'payroll_period' => 2, 'filing_date' => '2026-11-01', 'service_charge_amount' => 300.00, 'status' => 'approved', 'applied_to_payroll' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->invokeController(ServiceChargeFilingController::class, 'list', [
            'month' => 11,
            'year' => 2026,
            'schedule_type' => 'regular',
            'period' => '1',
            'status' => 'pending',
            'branch_id' => 1,
            'department_id' => 11,
        ]);

        self::assertSame([501], array_column($this->decodeResponse($response)['data'], 'id'));
        self::assertSame(100.0, (float) $this->decodeResponse($response)['data'][0]['service_charge_amount']);
    }

    public function test_filter_endpoints_accept_valid_unmatched_branch_and_department_pairs(): void
    {
        foreach ([
            [ObTimeController::class, 'load', ['branch' => 1, 'department' => 21], ['data', 'list']],
            [DtrFillingLeaveController::class, 'list', ['branch' => 1, 'department' => 21], ['data']],
            [DtrFillingOvertimeRequestController::class, 'list', ['branch' => 1, 'department' => 21], ['data']],
            [TravelPassController::class, 'list', ['branch_id' => 1, 'department_id' => 21], ['data']],
            [ServiceChargeFilingController::class, 'list', ['branch_id' => 1, 'department_id' => 21], ['data']],
        ] as [$controller, $method, $filters, $path]) {
            $response = $this->invokeController($controller, $method, $filters);
            $data = $this->decodeResponse($response);
            foreach ($path as $segment) {
                $data = $data[$segment];
            }
            self::assertSame([], $data, "{$controller}::{$method} should return no rows for an unmatched valid combination.");
        }
    }

    public function test_department_filter_is_independent_of_department_master_branch_mapping(): void
    {
        DB::table('obtime')->insert([
            ['id' => 51, 'dtremid' => 105, 'filingdate' => '2026-11-15', 'dfdate' => '2026-11-15', 'dtdate' => '2026-11-15', 'lpurpos' => 'Shared department branch A', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 0],
            ['id' => 52, 'dtremid' => 106, 'filingdate' => '2026-11-15', 'dfdate' => '2026-11-15', 'dtdate' => '2026-11-15', 'lpurpos' => 'Shared department branch B', 'typerec' => 1, 'obtype' => 0, 'noteapp' => 0],
        ]);

        $branchOne = $this->invokeController(ObTimeController::class, 'load', [
            'branch' => 1,
            'department' => 31,
        ]);

        self::assertSame([51], $this->ids($branchOne, ['data', 'list']));

        $branchTwo = $this->invokeController(ObTimeController::class, 'load', [
            'branch' => 2,
            'department' => 31,
        ]);

        self::assertSame([52], $this->ids($branchTwo, ['data', 'list']));
    }

    public function test_all_transaction_dtr_endpoints_accept_null_mapped_department_with_branch_filter(): void
    {
        DB::table('leavefile')->insert([
            ['id' => 231, 'emid' => 5, 'emdtrid' => 105, 'filingdate' => '2026-11-15', 'dincfdate' => '2026-11-15', 'dinctdate' => '2026-11-15', 'apprec' => 1, 'hrrev' => 1, 'duration_type' => 'whole_day'],
        ]);
        DB::table('ovtimereq')->insert([
            ['id' => 331, 'emid' => 5, 'emdtrid' => 105, 'datefiling' => '2026-11-15', 'dincfdate' => '2026-11-15', 'dinctdate' => '2026-11-15', 'purpose' => 'Shared department', 'appnoted' => 1, 'apphead' => 1, 'appreq' => 1, 'delclaim' => 0, 'hrrec' => 0, 'department_approver_source' => null],
        ]);
        DB::table('travel_passes')->insert([
            ['id' => 431, 'employee_id' => 5, 'branch_id' => 1, 'driver' => 'Driver shared', 'vehicle_plate' => 'SHR-001', 'travel_date' => '2026-11-15', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('service_charge_filings')->insert([
            ['id' => 531, 'employee_id' => 5, 'payroll_month' => 11, 'payroll_year' => 2026, 'payroll_period' => 1, 'filing_date' => '2026-11-15', 'service_charge_amount' => 100.00, 'status' => 'pending', 'applied_to_payroll' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $leave = $this->invokeController(TransactionLeaveController::class, 'loadPending', [
            'status' => 'approved',
            'branch' => 1,
            'department' => 31,
        ]);
        self::assertSame([231], $this->ids($leave, ['data', 'list']));

        $overtime = $this->invokeController(TransactionOvertimeRequestController::class, 'load', [
            'status' => 'approved',
            'branch' => 1,
            'department' => 31,
        ]);
        self::assertSame([331], $this->ids($overtime, ['data', 'list']));

        $travel = $this->invokeController(TravelPassController::class, 'list', [
            'status' => 'approved',
            'branch_id' => 1,
            'department_id' => 31,
        ]);
        self::assertSame([431], array_column($this->decodeResponse($travel)['data'], 'id'));

        $serviceCharge = $this->invokeController(ServiceChargeFilingController::class, 'list', [
            'month' => 11,
            'year' => 2026,
            'status' => 'pending',
            'branch_id' => 1,
            'department_id' => 31,
        ]);
        self::assertSame([531], array_column($this->decodeResponse($serviceCharge)['data'], 'id'));
    }

    public function test_invalid_branch_and_department_ids_remain_rejected(): void
    {
        foreach ([
            [ObTimeController::class, 'load', ['branch' => 999], 'branch'],
            [TransactionLeaveController::class, 'loadPending', ['department' => 999], 'department'],
            [TransactionOvertimeRequestController::class, 'load', ['branch' => 999], 'branch'],
            [TravelPassController::class, 'list', ['department_id' => 999], 'department_id'],
            [ServiceChargeFilingController::class, 'list', ['branch_id' => 999], 'branch_id'],
        ] as [$controller, $method, $filters, $errorKey]) {
            try {
                $this->invokeController($controller, $method, $filters);
                self::fail("{$controller}::{$method} accepted an invalid organizational filter.");
            } catch (\Illuminate\Validation\ValidationException $exception) {
                self::assertArrayHasKey($errorKey, $exception->errors());
            }
        }
    }

    private function createSchema(): void
    {
        Schema::create('muser', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fullname')->nullable();
            $table->string('username')->nullable();
            $table->string('uname')->nullable();
            $table->string('spassword')->nullable();
            $table->unsignedInteger('employee_id')->nullable();
            $table->string('account_context')->nullable();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->boolean('is_employee_role')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('fname')->nullable();
            $table->string('sub_group')->nullable();
            $table->string('sub_name')->nullable();
            $table->string('group')->nullable();
            $table->string('guard_name');
            $table->string('permission_context')->nullable();
            $table->timestamps();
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
        });

        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('combranch', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });

        Schema::create('comoffice', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('combranch')->nullable();
            $table->string('name');
        });

        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('dtrid')->nullable();
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
            $table->unsignedInteger('branch')->nullable();
            $table->unsignedInteger('dept')->nullable();
            $table->unsignedInteger('empos')->nullable();
            $table->string('work_category')->nullable();
            $table->boolean('holiday_pay_eligible')->nullable();
            $table->unsignedTinyInteger('emrem')->default(1);
        });

        Schema::create('leavefile', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid')->nullable();
            $table->unsignedInteger('emdtrid')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
            $table->string('duration_type')->nullable();
        });

        Schema::create('obtime', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('dtremid')->nullable();
            $table->date('filingdate')->nullable();
            $table->date('dfdate')->nullable();
            $table->date('dtdate')->nullable();
            $table->string('lpurpos')->nullable();
            $table->unsignedTinyInteger('typerec')->nullable();
            $table->unsignedTinyInteger('obtype')->nullable();
            $table->unsignedTinyInteger('saplv')->nullable();
            $table->unsignedTinyInteger('noteapp')->nullable();
            $table->unsignedInteger('noteid')->nullable();
            $table->string('placevisit')->nullable();
            $table->unsignedInteger('leavefile')->nullable();
        });

        Schema::create('ovtimereq', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('emid')->nullable();
            $table->unsignedInteger('emdtrid')->nullable();
            $table->date('datefiling')->nullable();
            $table->date('dincfdate')->nullable();
            $table->date('dinctdate')->nullable();
            $table->string('purpose')->nullable();
            $table->string('targetacc')->nullable();
            $table->unsignedInteger('appro')->nullable();
            $table->unsignedInteger('notedby')->nullable();
            $table->unsignedTinyInteger('delclaim')->nullable();
            $table->unsignedTinyInteger('appreq')->nullable();
            $table->unsignedTinyInteger('appnoted')->nullable();
            $table->unsignedTinyInteger('apphead')->nullable();
            $table->unsignedTinyInteger('hrrec')->nullable();
            $table->decimal('inchr', 8, 3)->nullable();
            $table->time('amin')->nullable();
            $table->time('amout')->nullable();
            $table->time('pmin')->nullable();
            $table->time('pmout')->nullable();
            $table->dateTime('ot_start_at')->nullable();
            $table->dateTime('ot_end_at')->nullable();
            $table->dateTime('approved_payable_start_at')->nullable();
            $table->dateTime('approved_payable_end_at')->nullable();
            $table->string('department_approver_source')->nullable();
        });

        Schema::create('ovtimereq_segments', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ovtimereq_id')->nullable();
            $table->dateTime('ot_start_at')->nullable();
            $table->dateTime('ot_end_at')->nullable();
            $table->unsignedInteger('sort_order')->nullable();
        });

        Schema::create('travel_passes', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id')->nullable();
            $table->unsignedInteger('branch_id')->nullable();
            $table->unsignedInteger('operations_manager_employee_id')->nullable();
            $table->string('driver')->nullable();
            $table->string('vehicle_plate')->nullable();
            $table->date('travel_date')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('service_charge_filings', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('employee_id')->nullable();
            $table->unsignedInteger('payroll_period_id')->nullable();
            $table->unsignedTinyInteger('payroll_month')->nullable();
            $table->unsignedSmallInteger('payroll_year')->nullable();
            $table->unsignedTinyInteger('payroll_period')->nullable();
            $table->date('filing_date')->nullable();
            $table->decimal('service_charge_amount', 12, 2)->default(0);
            $table->string('reason')->nullable();
            $table->string('status')->nullable();
            $table->unsignedInteger('filed_by')->nullable();
            $table->unsignedInteger('department_approver_employee_id')->nullable();
            $table->unsignedInteger('checked_by')->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('disapproved_by')->nullable();
            $table->dateTime('disapproved_at')->nullable();
            $table->text('disapproval_reason')->nullable();
            $table->unsignedInteger('cancelled_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedInteger('payroll_id')->nullable();
            $table->unsignedInteger('payrelease_id')->nullable();
            $table->boolean('applied_to_payroll')->default(false);
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
        });
    }

    private function seedAuthorization(): void
    {
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'dtr-filter-test-role',
            'guard_name' => 'web',
            'is_employee_role' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $userId = DB::table('muser')->insertGetId([
            'fullname' => 'DTR Filter Test User',
            'username' => 'dtr-filter-test',
            'uname' => 'dtr-filter-test',
            'spassword' => bcrypt('secret'),
            'account_context' => UserModel::CONTEXT_BACK_OFFICE,
        ]);

        DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => UserModel::class,
            'model_id' => $userId,
        ]);

        foreach ([
            'transaction official business',
            'transaction leave',
            'report leave',
            'report overtime request',
            'view overtime request transaction',
            'transaction service charge filing view',
        ] as $name) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => $name,
                'fname' => $name,
                'guard_name' => 'web',
                'permission_context' => 'admin',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('role_has_permissions')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }

    private function seedOrganization(): void
    {
        DB::table('combranch')->insert([
            ['id' => 1, 'name' => 'Branch A'],
            ['id' => 2, 'name' => 'Branch B'],
        ]);

        DB::table('comoffice')->insert([
            ['id' => 11, 'combranch' => 1, 'name' => 'Operations'],
            ['id' => 12, 'combranch' => 1, 'name' => 'Accounting'],
            ['id' => 21, 'combranch' => 2, 'name' => 'Finance'],
            ['id' => 31, 'combranch' => null, 'name' => 'Shared Services'],
        ]);
    }

    private function seedEmployees(): void
    {
        DB::table('employee')->insert([
            ['id' => 1, 'dtrid' => 101, 'ecode' => 'E001', 'fname' => 'Alice', 'mname' => '', 'lname' => 'One', 'branch' => 1, 'dept' => 11, 'emrem' => 1],
            ['id' => 2, 'dtrid' => 102, 'ecode' => 'E002', 'fname' => 'Bob', 'mname' => '', 'lname' => 'Two', 'branch' => 1, 'dept' => 12, 'emrem' => 1],
            ['id' => 3, 'dtrid' => 103, 'ecode' => 'E003', 'fname' => 'Carol', 'mname' => '', 'lname' => 'Three', 'branch' => 2, 'dept' => 21, 'emrem' => 1],
            ['id' => 4, 'dtrid' => 104, 'ecode' => 'E004', 'fname' => 'Dana', 'mname' => '', 'lname' => 'Unassigned', 'branch' => null, 'dept' => null, 'emrem' => 1],
            ['id' => 5, 'dtrid' => 105, 'ecode' => 'E005', 'fname' => 'Erin', 'mname' => '', 'lname' => 'Shared A', 'branch' => 1, 'dept' => 31, 'emrem' => 1],
            ['id' => 6, 'dtrid' => 106, 'ecode' => 'E006', 'fname' => 'Finn', 'mname' => '', 'lname' => 'Shared B', 'branch' => 2, 'dept' => 31, 'emrem' => 1],
        ]);

        DB::table('employee')->where('id', 4)->update(['branch' => 2, 'dept' => 21]);
    }

    private function invokeController(string $controller, string $method, array $filters): JsonResponse
    {
        /** @var JsonResponse $response */
        $response = app($controller)->{$method}(Request::create('/', 'GET', $filters));

        return $response;
    }

    private function decodeResponse(JsonResponse $response): array
    {
        self::assertSame(200, $response->getStatusCode(), $response->getContent());

        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function ids(JsonResponse $response, array $path): array
    {
        $data = $this->decodeResponse($response);
        foreach ($path as $segment) {
            $data = $data[$segment];
        }

        return array_map(static fn (array $row): int => (int) $row['id'], $data);
    }

    private function dropFixtures(): void
    {
        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }
    }
}
