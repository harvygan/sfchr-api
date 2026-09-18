<?php

declare(strict_types=1);

namespace Tests\Feature\Leave;

use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AuthorizationContextReadinessService;
use App\Services\Leave\LeaveCreditBalanceService;
use App\Services\Report\LeaveCreditReportDataService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Authorization\AuthorizationContextTestCase;

final class LeaveCreditPolicyP7Test extends AuthorizationContextTestCase
{
    private UserModel $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-09-04 10:00:00');

        DB::statement('ALTER TABLE employee MODIFY id INT NOT NULL AUTO_INCREMENT');
        DB::statement('ALTER TABLE muser MODIFY id INT NOT NULL AUTO_INCREMENT');
        Schema::table('employee', function (Blueprint $table): void {
            $table->integer('branch')->nullable();
            $table->integer('dtrid')->nullable();
            $table->tinyInteger('emrem')->default(1);
            $table->string('entrydate', 32)->nullable();
        });
        Schema::create('combranch', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('name');
        });
        Schema::create('comoffice', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('name');
        });
        Schema::create('emleaverec', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid');
            $table->integer('yrleave');
            $table->decimal('remvleave', 11, 3)->default(0);
            $table->decimal('remsleave', 11, 3)->default(0);
            $table->decimal('vacleave', 11, 3)->default(0);
            $table->decimal('sickleave', 11, 3)->default(0);
            $table->integer('montheffect')->nullable();
        });
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement()->primary();
            $table->integer('emid');
            $table->date('filingdate')->nullable();
            $table->date('dincfdate')->nullable();
            $table->decimal('vlnoday', 11, 3)->default(0);
            $table->decimal('slnoday', 11, 3)->default(0);
            $table->integer('apprec')->nullable();
            $table->integer('hrrev')->nullable();
        });
        Schema::create('leaveconsume', function (Blueprint $table): void {
            $table->integer('int')->autoIncrement()->primary();
            $table->integer('leavefile')->nullable();
            $table->integer('emid');
            $table->date('dateeffect')->nullable();
            $table->decimal('vl', 11, 3)->default(0);
            $table->decimal('sl', 11, 3)->default(0);
        });

        foreach ([
            '2026_09_03_000001_create_leave_credit_policies_table.php',
            '2026_09_03_000002_create_leave_credit_policy_settings_table.php',
            '2026_09_03_000003_create_employee_leave_credit_policy_assignments_table.php',
            '2026_09_03_000004_create_leave_credit_year_snapshots_table.php',
            '2026_09_03_000005_create_leave_credit_adjustments_table.php',
            '2026_09_03_000006_add_leave_credit_policy_permissions.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $permission = Permission::create([
            'name' => 'report leave credit summary',
            'guard_name' => 'web',
            'permission_context' => Permission::CONTEXT_ADMIN,
            'fname' => 'Report Leave Credit Summary',
            'group' => 'Reports',
            'sub_group' => 'Leave Credit',
        ]);
        $role = Role::create(['name' => 'P7 Report Viewer', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo($permission);
        $this->viewer = $this->account(UserModel::CONTEXT_BACK_OFFICE, null, 'p7-report-viewer');
        $this->viewer->assignRole($role);
        app(AuthorizationContextReadinessService::class)->forgetCached();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_summary_endpoint_returns_authoritative_components_and_not_initialized_state(): void
    {
        $employee = $this->employeeWithSnapshot();
        EmployeeModel::query()->create([
            'dtrid' => 7002,
            'ecode' => 'P7-002',
            'fname' => 'Uninitialized',
            'lname' => 'Employee',
            'emrem' => 1,
        ]);

        $snapshotId = DB::table('leave_credit_year_snapshots')->value('id');
        DB::table('leave_credit_adjustments')->insert([
            'snapshot_id' => $snapshotId,
            'effective_date' => '2026-09-01',
            'vl_amount' => '0.125',
            'sl_amount' => '-0.250',
            'reason' => 'P7 report fixture',
            'created_by' => $this->viewer->id,
        ]);
        DB::table('leaveconsume')->insert([
            'leavefile' => 999,
            'emid' => $employee->id,
            'dateeffect' => '2026-09-02',
            'vl' => '0.500',
            'sl' => '0.000',
        ]);
        DB::table('leavefile')->insert([
            'emid' => $employee->id,
            'filingdate' => '2026-09-03',
            'dincfdate' => '2026-09-20',
            'vlnoday' => '1.000',
            'slnoday' => '2.000',
            'apprec' => 0,
            'hrrev' => 0,
        ]);

        $response = $this->actingAs($this->viewer)->getJson(route('report.LeaveCredit.summary.list', ['year' => 2026]));
        $response->assertOk();

        $configured = collect($response->json('data'))->firstWhere('employee_id', $employee->id);
        $uninitialized = collect($response->json('data'))
            ->first(fn (array $row): bool => (int) $row['employee_id'] !== (int) $employee->id);

        self::assertSame('Initialized', $configured['status']);
        self::assertSame('Legacy Monthly', $configured['source_display']);
        self::assertSame('0.125', number_format((float) $configured['adjustment_vl'], 3, '.', ''));
        self::assertSame('-0.250', number_format((float) $configured['adjustment_sl'], 3, '.', ''));
        self::assertSame('10.625', number_format((float) $configured['remaining_vl'], 3, '.', ''));
        self::assertSame('9.625', number_format((float) $configured['available_vl'], 3, '.', ''));
        self::assertSame('2.000', number_format((float) $configured['reserved_sl'], 3, '.', ''));
        self::assertSame('2026-09-04', $configured['as_of_date']);

        self::assertNotNull($uninitialized);
        self::assertSame('Not Initialized', $uninitialized['status']);
        self::assertNull($uninitialized['earned_vl']);
        self::assertNull($uninitialized['remaining_vl']);
    }

    public function test_batch_report_loading_matches_single_authoritative_calculation_with_bounded_queries(): void
    {
        $employee = $this->employeeWithSnapshot();
        $second = EmployeeModel::query()->create([
            'dtrid' => 7002,
            'ecode' => 'P7-002',
            'fname' => 'Second',
            'lname' => 'Employee',
            'emrem' => 1,
        ]);
        DB::table('emleaverec')->insert([
            'emid' => $second->dtrid,
            'yrleave' => 2026,
            'remvleave' => '1.000',
            'remsleave' => '2.000',
            'vacleave' => '0.500',
            'sickleave' => '0.250',
            'montheffect' => 9,
        ]);

        $balances = app(LeaveCreditBalanceService::class);
        $employees = collect([$employee, $second]);
        $queryCount = 0;
        DB::listen(static function () use (&$queryCount): void {
            $queryCount++;
        });

        $batch = $balances->calculateMany($employees, 2026, '2026-09-04');
        self::assertLessThan(30, $queryCount);

        foreach ($employees as $item) {
            $single = $balances->calculate($item, 2026, '2026-09-04');
            foreach (['earned_vl', 'earned_sl', 'adjustment_vl', 'adjustment_sl', 'remaining_vl', 'remaining_sl', 'available_vl', 'available_sl'] as $field) {
                self::assertSame($single[$field], $batch[$item->id][$field], $field);
            }
        }

        $reportRows = app(LeaveCreditReportDataService::class)->rows($employees, 2026, '2026-09-04');
        self::assertSame($batch[$employee->id]['remaining_vl'], $reportRows[$employee->id]['remaining_vl']);
        self::assertSame($batch[$employee->id]['available_vl'], $reportRows[$employee->id]['available_vl']);
    }

    private function employeeWithSnapshot(): EmployeeModel
    {
        $employee = EmployeeModel::query()->create([
            'dtrid' => 7001,
            'ecode' => 'P7-001',
            'fname' => 'Configured',
            'lname' => 'Employee',
            'emrem' => 1,
        ]);
        $creditId = DB::table('emleaverec')->insertGetId([
            'emid' => $employee->dtrid,
            'yrleave' => 2026,
            'remvleave' => '2.000',
            'remsleave' => '0.000',
            'vacleave' => '1.000',
            'sickleave' => '0.500',
            'montheffect' => 1,
        ]);
        DB::table('leave_credit_year_snapshots')->insert([
            'emleaverec_id' => $creditId,
            'employee_id' => $employee->id,
            'employee_dtr_id_snapshot' => $employee->dtrid,
            'employee_code_snapshot' => $employee->ecode,
            'credit_year' => 2026,
            'policy_id' => null,
            'policy_name_snapshot' => 'Legacy Monthly',
            'source' => 'legacy',
            'accrual_method' => 'monthly',
            'vl_credit_amount' => '1.000',
            'sl_credit_amount' => '0.500',
            'effectivity_basis' => 'configured_month',
            'resolved_effectivity_month' => 1,
            'opening_vl' => '2.000',
            'opening_sl' => '0.000',
        ]);

        return $employee->fresh();
    }
}
