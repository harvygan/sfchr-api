<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Models\AccountGroup;
use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Payroll\PayrollSalaryGenerationService;
use App\Services\Payroll\PayrollReleaseGuard;
use App\Support\Payroll\AccountFilterScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class AccountStage2MariaDbIntegrationTest extends TestCase
{
    private bool $isolatedMariaDb = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (app()->environment() !== 'testing') {
            $this->markTestSkipped('Stage 2 Account integration tests require the testing environment.');
        }

        if (DB::connection()->getDriverName() !== 'mariadb' || getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Stage 2 Account integration tests require the guarded isolated MariaDB database.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        $this->isolatedMariaDb = true;

        self::assertNotSame('dbpayroll-test', DB::connection()->getDatabaseName());
        self::assertSame(0, DB::table('employee')->count(), 'The isolated database must not contain employee rows.');
        self::assertSame(0, DB::table('payrelease')->count(), 'The isolated database must not contain payroll rows.');
        self::assertSame(0, DB::table('roles')->count(), 'The isolated database must not contain role rows.');
        self::assertSame(0, DB::table('muser')->count(), 'The isolated database must not contain user rows.');

        DB::table('role_has_permissions')->delete();
        DB::table('model_has_roles')->delete();
        DB::table('model_has_permissions')->delete();
        DB::table('leave_credit_payroll_impacts')->delete();
        DB::table('account_groups')->delete();
        DB::table('combranch')->delete();

        foreach (['CYN', 'LPG', 'OXYGEN', 'BILLING'] as $code) {
            DB::table('account_groups')->insert([
                'code' => $code,
                'name' => $code,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ([
            'view branch',
            'create branch',
            'update branch',
            'create employee',
            'view payroll sheet',
            'release payroll sheet',
            'update payroll sheet hold',
            'download payroll sheet',
            'transaction payroll salary',
            'transaction payroll salary generate',
            'transaction payroll salary delete',
            'transaction payroll salary download',
            'report payroll compliance view',
            'report payroll compliance export',
        ] as $permissionName) {
            if (! DB::table('permissions')->where('name', $permissionName)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert([
                    'name' => $permissionName,
                    'fname' => ucwords($permissionName),
                    'sub_name' => 'Stage 2 Test',
                    'group' => 'test',
                    'sub_group' => 'Permission',
                    'guard_name' => 'web',
                    'permission_context' => 'admin',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        if ($this->isolatedMariaDb) {
            DB::table('role_has_permissions')->delete();
            DB::table('model_has_roles')->delete();
            DB::table('model_has_permissions')->delete();
            DB::table('muser')->delete();
            DB::table('roles')->delete();
            DB::table('payrelease')->delete();
            DB::table('leave_credit_payroll_impacts')->delete();
            DB::table('emsalary')->delete();
            DB::table('employee')->delete();
            DB::table('combranch')->delete();
            DB::table('account_groups')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        parent::tearDown();
    }

    public function test_account_setup_permissions_and_inactive_assignment_rules(): void
    {
        $viewer = $this->actor(['view account'], 'stage2-account-viewer');
        $this->actingAs($viewer)
            ->get(route('setup.account.index'))
            ->assertOk();
        $this->actingAs($viewer)
            ->getJson(route('setup.account.load'))
            ->assertOk()
            ->assertJsonPath('data.accounts.0.code', 'BILLING');

        $manager = $this->actor([
            'view account',
            'create account',
            'update account',
            'manage account status',
        ], 'stage2-account-manager');

        $created = $this->actingAs($manager)
            ->postJson(route('setup.account.create'), [
                'code' => 'stage2-code',
                'name' => 'Stage 2 Account',
            ])
            ->assertCreated()
            ->json('data');

        $accountId = (int) $created['id'];
        self::assertSame('STAGE2-CODE', $created['code']);

        $this->actingAs($manager)
            ->postJson(route('setup.account.create'), ['code' => 'stage2-code'])
            ->assertStatus(422);

        $this->actingAs($manager)
            ->putJson(route('setup.account.update'), [
                'id' => $accountId,
                'code' => 'STAGE2-RENAMED',
                'name' => 'Renamed Before Assignment',
            ])
            ->assertOk();

        $employeeId = $this->employee('STAGE2-E1', $this->branch('S2-ACCOUNT', true), 'STAGE2-RENAMED');

        $blockedRename = $this->actingAs($manager)
            ->putJson(route('setup.account.update'), [
                'id' => $accountId,
                'code' => 'STAGE2-FINAL',
                'name' => 'Should Not Rename',
            ])
            ->assertUnprocessable();

        $blockedRename->assertJsonValidationErrors('code');
        $blockedRename->assertJsonFragment([
            'This Account code is already assigned to one or more employees. Reassign those employees or create a new Account before changing the code.',
        ]);
        self::assertSame('STAGE2-RENAMED', DB::table('account_groups')->where('id', $accountId)->value('code'));

        $this->actingAs($manager)
            ->putJson(route('setup.account.update'), [
                'id' => $accountId,
                'code' => 'STAGE2-RENAMED',
                'name' => 'Name Can Still Change',
            ])
            ->assertOk();
        self::assertSame('Name Can Still Change', DB::table('account_groups')->where('id', $accountId)->value('name'));

        $this->actingAs($manager)
            ->postJson(route('setup.account.status'), [
                'id' => $accountId,
                'is_active' => false,
            ])
            ->assertOk();

        self::assertSame('STAGE2-RENAMED', DB::table('employee')->where('id', $employeeId)->value('account_group'));
        self::assertFalse(AccountGroup::query()->whereKey($accountId)->value('is_active'));
        self::assertFalse(AccountGroup::query()->active()->whereKey($accountId)->exists());

        $this->assertThrowsValidation(function (): void {
            AccountFilterScope::normalize($this->branch('S2-ELIGIBLE', true), 'STAGE2-RENAMED');
        }, 'invalid or inactive');

        $employeeCreator = $this->actor(['create employee'], 'stage2-employee-creator');
        $this->actingAs($employeeCreator)
            ->postJson(route('setup.employee.store'), [
                'lname' => 'Inactive',
                'fname' => 'Assignment',
                'ecode' => 'STAGE2-INACTIVE-ASSIGNMENT',
                'account_group' => 'STAGE2-RENAMED',
                'employee_type' => 'regular',
                'work_category' => 'office',
                'active' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('account_group');

        self::assertDatabaseMissing('employee', ['ecode' => 'STAGE2-INACTIVE-ASSIGNMENT']);

        $this->actingAs($viewer)
            ->postJson(route('setup.account.status'), ['id' => $accountId, 'is_active' => true])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->putJson(route('setup.account.update'), [
                'id' => $accountId,
                'code' => 'STAGE2-RENAMED',
                'name' => 'Viewer Cannot Update',
            ])
            ->assertForbidden();
    }

    public function test_branch_account_filter_setting_persists_and_defaults_disabled(): void
    {
        $manager = $this->actor(['view branch', 'create branch', 'update branch'], 'stage2-branch-manager');

        $created = $this->actingAs($manager)
            ->postJson(route('setup.branch.create-branch'), [
                'code' => 'S2-BRANCH',
                'name' => 'Stage 2 Branch',
                'address' => 'Synthetic Address',
                'telno' => '0000000',
            ])
            ->assertCreated()
            ->json('data');

        $branchId = (int) $created['id'];
        self::assertFalse((bool) DB::table('combranch')->where('id', $branchId)->value('account_filter_enabled'));

        $this->actingAs($manager)
            ->putJson(route('setup.branch.update-branch'), [
                'id' => $branchId,
                'code' => 'S2-BRANCH',
                'name' => 'Stage 2 Branch',
                'address' => 'Synthetic Address',
                'telno' => '0000000',
                'account_filter_enabled' => 1,
            ])
            ->assertOk();
        self::assertTrue((bool) DB::table('combranch')->where('id', $branchId)->value('account_filter_enabled'));

        $this->actingAs($manager)
            ->putJson(route('setup.branch.update-branch'), [
                'id' => $branchId,
                'code' => 'S2-BRANCH',
                'name' => 'Stage 2 Branch',
                'address' => 'Synthetic Address',
                'telno' => '0000000',
                'account_filter_enabled' => 0,
            ])
            ->assertOk();
        self::assertFalse((bool) DB::table('combranch')->where('id', $branchId)->value('account_filter_enabled'));

        $this->actingAs($this->actor([], 'stage2-branch-unauthorized'))
            ->putJson(route('setup.branch.update-branch'), [
                'id' => $branchId,
                'code' => 'S2-BRANCH',
                'name' => 'Unauthorized',
                'address' => 'Synthetic Address',
                'telno' => '0000000',
                'account_filter_enabled' => 1,
            ])
            ->assertForbidden();
    }

    public function test_salary_generation_query_and_plan_enforce_account_scope_for_manual_ids(): void
    {
        $enabledBranch = $this->branch('S2-ENABLED', true);
        $cynEmployee = $this->employee('STAGE2-CYN', $enabledBranch, 'CYN');
        $lpgEmployee = $this->employee('STAGE2-LPG', $enabledBranch, 'LPG');

        DB::table('emsalary')->insert([
            ['emid' => $cynEmployee, 'salid' => 1, 'emstat' => 1, 'ohs' => 0],
            ['emid' => $lpgEmployee, 'salid' => 1, 'emstat' => 1, 'ohs' => 0],
        ]);

        $service = app(PayrollSalaryGenerationService::class);
        $scopedIds = $service
            ->employeeQuery($enabledBranch, null, 0, null, [$cynEmployee, $lpgEmployee], 'CYN')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        self::assertSame([$cynEmployee], $scopedIds);

        $plan = $service->generationPlan([
            'branch_id' => $enabledBranch,
            'department_id' => null,
            'employee_id' => null,
            'employee_ids' => [$lpgEmployee],
            'account_group' => 'CYN',
            'month' => 10,
            'year' => 2026,
            'cutoff' => 1,
            'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
            'base_date_from' => null,
            'base_date_to' => null,
        ]);

        self::assertSame(1, $plan['employee_count']);
        self::assertSame(1, $plan['eligible_count']);
        self::assertSame([$cynEmployee], $plan['eligible_employee_ids']);
    }

    public function test_valid_account_scope_restricts_sheet_salary_and_compliance_outputs(): void
    {
        $enabledBranch = $this->branch('S2-OUTPUTS', true);
        $cynEmployee = $this->employee('STAGE2-OUTPUT-CYN', $enabledBranch, 'CYN');
        $lpgEmployee = $this->employee('STAGE2-OUTPUT-LPG', $enabledBranch, 'LPG');

        DB::table('emsalary')->insert([
            ['emid' => $cynEmployee, 'salid' => 1, 'emstat' => 1, 'ohs' => 0],
            ['emid' => $lpgEmployee, 'salid' => 1, 'emstat' => 1, 'ohs' => 0],
        ]);
        DB::table('payrelease')->insert([
            'emid' => $cynEmployee,
            'payid' => 0,
            'paytype' => 1,
            'lmnth' => 10,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => 0,
            'eeamt' => '100.00',
            'onhold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);
        DB::table('payrelease')->insert([
            'emid' => $lpgEmployee,
            'payid' => 0,
            'paytype' => 1,
            'lmnth' => 10,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => 0,
            'eeamt' => '200.00',
            'onhold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);

        $sheetActor = $this->actor(['view payroll sheet'], 'stage2-valid-sheet');
        $salaryActor = $this->actor(['transaction payroll salary'], 'stage2-valid-salary');
        $complianceActor = $this->actor(['report payroll compliance view', 'report payroll compliance export'], 'stage2-valid-compliance');

        $payrollFilters = [
            'branch' => $enabledBranch,
            'account_group' => 'CYN',
            'month' => 10,
            'year' => 2026,
            'cutoff' => 1,
            'payroll_coverage_type' => 'cutoff',
            'on_hold' => 0,
        ];

        $sheet = $this->actingAs($sheetActor)
            ->getJson($this->queryRoute('transaction.payroll.payroll_sheet.load', $payrollFilters))
            ->assertOk()
            ->json('data.rows');
        self::assertCount(1, $sheet);
        self::assertSame($cynEmployee, (int) $sheet[0]['employee_id']);

        $salary = $this->actingAs($salaryActor)
            ->getJson($this->queryRoute('transaction.payroll.salary.load', [
                'branch' => $enabledBranch,
                'account_group' => 'CYN',
                'month' => 10,
                'year' => 2026,
                'cutoff' => 1,
                'payroll_coverage_type' => 'cutoff',
                'on_hold' => 0,
            ]))
            ->assertOk()
            ->json('data.list');
        self::assertCount(1, $salary);
        self::assertSame($cynEmployee, (int) $salary[0]['employee_id']);

        $complianceFilters = [
            'branch_id' => $enabledBranch,
            'account_group' => 'CYN',
            'month' => 10,
            'year' => 2026,
            'period_id' => 1,
            'payroll_coverage_type' => 'cutoff',
        ];
        $preview = $this->actingAs($complianceActor)
            ->getJson($this->queryRoute('report.payroll.compliance.preview', $complianceFilters))
            ->assertOk();
        self::assertSame(1, $preview->json('data.summary.total_employees.value'));
        self::assertSame('STAGE2-OUTPUT-CYN', (string) $preview->json('data.preview.0.employee_id'));

        $this->actingAs($complianceActor)
            ->get($this->queryRoute('report.payroll.compliance.export', $complianceFilters))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_payroll_sheet_salary_and_compliance_reject_all_or_disabled_branch_account_scope(): void
    {
        $disabledBranch = $this->branch('S2-DISABLED', false);
        $employeeId = $this->employee('STAGE2-DISABLED', $disabledBranch, 'CYN');

        $sheetActor = $this->actor([
            'view payroll sheet',
            'release payroll sheet',
            'update payroll sheet hold',
            'download payroll sheet',
        ], 'stage2-sheet-actor');
        $salaryActor = $this->actor([
            'transaction payroll salary',
            'transaction payroll salary generate',
            'transaction payroll salary delete',
            'transaction payroll salary download',
        ], 'stage2-salary-actor');
        $complianceActor = $this->actor([
            'report payroll compliance view',
            'report payroll compliance export',
        ], 'stage2-compliance-actor');

        $sheetDisabled = [
            'branch' => $disabledBranch,
            'account_group' => 'CYN',
            'month' => 10,
            'year' => 2026,
            'cutoff' => 1,
            'payroll_coverage_type' => 'cutoff',
            'on_hold' => 0,
        ];
        $sheetAll = $sheetDisabled;
        unset($sheetAll['branch']);

        foreach ([$sheetAll, $sheetDisabled] as $filters) {
            $this->actingAs($sheetActor)
                ->getJson($this->queryRoute('transaction.payroll.payroll_sheet.load', $filters))
                ->assertUnprocessable();
        }

        $before = DB::table('payrelease')->count();
        $this->actingAs($sheetActor)
            ->postJson(route('transaction.payroll.payroll_sheet.release_all'), $sheetDisabled)
            ->assertUnprocessable();
        $this->actingAs($sheetActor)
            ->postJson(route('transaction.payroll.payroll_sheet.unrelease_all'), $sheetDisabled)
            ->assertUnprocessable();
        $this->actingAs($sheetActor)
            ->postJson(route('transaction.payroll.payroll_sheet.toggle_hold'), $sheetDisabled + [
                'employee_id' => $employeeId,
                'on_hold' => 1,
            ])
            ->assertUnprocessable();
        self::assertSame($before, DB::table('payrelease')->count());

        $salaryDisabled = $sheetDisabled + [
            'base_date_from' => '2026-10-01',
            'base_date_to' => '2026-10-15',
        ];
        $salaryAll = $salaryDisabled;
        unset($salaryAll['branch']);

        foreach ([$salaryAll, $salaryDisabled] as $filters) {
            $this->actingAs($salaryActor)
                ->getJson($this->queryRoute('transaction.payroll.salary.load', $filters))
                ->assertUnprocessable();
            $this->actingAs($salaryActor)
                ->postJson(route('transaction.payroll.salary.plan'), $filters)
                ->assertUnprocessable();
            $this->actingAs($salaryActor)
                ->postJson(route('transaction.payroll.salary.store'), $filters)
                ->assertUnprocessable();
            $this->actingAs($salaryActor)
                ->deleteJson(route('transaction.payroll.salary.delete'), $filters)
                ->assertUnprocessable();
        }

        $complianceDisabled = [
            'branch_id' => $disabledBranch,
            'account_group' => 'CYN',
            'month' => 10,
            'year' => 2026,
            'period_id' => 1,
            'payroll_coverage_type' => 'cutoff',
        ];
        $complianceAll = $complianceDisabled;
        unset($complianceAll['branch_id']);

        foreach ([$complianceAll, $complianceDisabled] as $filters) {
            $this->actingAs($complianceActor)
                ->getJson($this->queryRoute('report.payroll.compliance.preview', $filters))
                ->assertUnprocessable();
            $this->actingAs($complianceActor)
                ->getJson($this->queryRoute('report.payroll.compliance.coverage-runs', $filters))
                ->assertUnprocessable();
            $this->actingAs($complianceActor)
                ->getJson($this->queryRoute('report.payroll.compliance.export', $filters))
                ->assertUnprocessable();
        }
    }

    public function test_legacy_payid_release_actions_and_stale_impact_scope_are_safe(): void
    {
        $enabledBranch = $this->branch('S2-LEGACY-RELEASE', true);
        $cynEmployee = $this->employee('STAGE2-LEGACY-CYN', $enabledBranch, 'CYN');
        $lpgEmployee = $this->employee('STAGE2-LEGACY-LPG', $enabledBranch, 'LPG');

        DB::table('emsalary')->insert([
            ['emid' => $cynEmployee, 'salid' => 1, 'emstat' => 1, 'ohs' => 0],
            ['emid' => $lpgEmployee, 'salid' => 1, 'emstat' => 1, 'ohs' => 0],
        ]);
        DB::table('payrelease')->insert([
            [
                'emid' => $cynEmployee, 'payid' => 0, 'paytype' => 1,
                'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1,
                'payrel' => 0, 'eeamt' => '100.00', 'onhold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ],
            [
                'emid' => $lpgEmployee, 'payid' => 0, 'paytype' => 1,
                'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1,
                'payrel' => 0, 'eeamt' => '200.00', 'onhold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ],
        ]);

        $actor = $this->actor([
            'view payroll sheet',
            'release payroll sheet',
            'update payroll sheet hold',
        ], 'stage2-legacy-release-actor');
        $filters = [
            'branch' => $enabledBranch,
            'account_group' => 'CYN',
            'month' => 10,
            'year' => 2026,
            'cutoff' => 1,
            'payroll_coverage_type' => 'cutoff',
            'on_hold' => 0,
        ];

        $this->actingAs($actor)
            ->postJson(route('transaction.payroll.payroll_sheet.toggle_hold'), array_merge($filters, [
                'employee_id' => $cynEmployee,
                'on_hold' => 1,
            ]))
            ->assertOk();
        self::assertSame(1, (int) DB::table('emsalary')->where('emid', $cynEmployee)->value('ohs'));

        $this->actingAs($actor)
            ->postJson(route('transaction.payroll.payroll_sheet.toggle_hold'), array_merge($filters, [
                'employee_id' => $cynEmployee,
                'on_hold' => 0,
            ]))
            ->assertOk();
        self::assertSame(0, (int) DB::table('emsalary')->where('emid', $cynEmployee)->value('ohs'));

        // This is the regression that previously hit pr.id on the legacy
        // schema and was converted into a generic failed-release response.
        $this->actingAs($actor)
            ->postJson(route('transaction.payroll.payroll_sheet.release_all'), $filters)
            ->assertOk()
            ->assertJsonPath('status', true);
        self::assertSame(1, (int) DB::table('payrelease')->where('emid', $cynEmployee)->value('payrel'));
        self::assertSame(0, (int) DB::table('payrelease')->where('emid', $lpgEmployee)->value('payrel'));

        $this->actingAs($actor)
            ->postJson(route('transaction.payroll.payroll_sheet.unrelease_all'), $filters)
            ->assertOk();
        self::assertSame(0, (int) DB::table('payrelease')->where('emid', $cynEmployee)->value('payrel'));
        self::assertSame(0, (int) DB::table('payrelease')->where('emid', $lpgEmployee)->value('payrel'));

        $this->actingAs($actor)
            ->postJson(route('transaction.payroll.payroll_sheet.release'), $filters + ['employee_id' => $cynEmployee])
            ->assertOk()
            ->assertJsonPath('status', true);
        self::assertSame(1, (int) DB::table('payrelease')->where('emid', $cynEmployee)->value('payrel'));
        self::assertSame(0, (int) DB::table('payrelease')->where('emid', $lpgEmployee)->value('payrel'));

        // A stale legacy impact blocks the release and leaves the payroll row
        // unchanged. The direct guard assertion verifies the actionable text
        // that the controller protects behind its financial-operation wrapper.
        DB::table('payrelease')->where('emid', $cynEmployee)->update(['payrel' => 0]);
        DB::table('emsalary')->where('emid', $cynEmployee)->update(['ohs' => 0]);
        $this->insertStaleImpact($cynEmployee, 0, 'legacy-block');

        try {
            app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($cynEmployee, $filters);
            self::fail('A stale legacy payroll impact must block release.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Payroll release is blocked', $exception->getMessage());
        }

        $this->actingAs($actor)
            ->postJson(route('transaction.payroll.payroll_sheet.release_all'), $filters)
            ->assertOk()
            ->assertJsonPath('status', false);
        self::assertSame(0, (int) DB::table('payrelease')->where('emid', $cynEmployee)->value('payrel'));

        DB::table('leave_credit_payroll_impacts')->delete();

        // Repeated payid values are safe across employees and periods because
        // the guard also correlates the employee and selected payroll period.
        DB::table('payrelease')->insert([
            [
                'emid' => $cynEmployee, 'payid' => 16, 'paytype' => 2,
                'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1,
                'payrel' => 0, 'eeamt' => '25.00', 'onhold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ],
            [
                'emid' => $lpgEmployee, 'payid' => 16, 'paytype' => 2,
                'lmnth' => 10, 'lyr' => 2026, 'payprd' => 1,
                'payrel' => 0, 'eeamt' => '35.00', 'onhold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ],
            [
                'emid' => $cynEmployee, 'payid' => 16, 'paytype' => 2,
                'lmnth' => 10, 'lyr' => 2026, 'payprd' => 2,
                'payrel' => 0, 'eeamt' => '45.00', 'onhold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ],
        ]);
        $this->insertStaleImpact($lpgEmployee, 16, 'unrelated-employee');
        app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($cynEmployee, $filters);

        DB::table('leave_credit_payroll_impacts')->delete();
        $this->insertStaleImpact($cynEmployee, 16, 'selected-period');
        $this->expectException(\RuntimeException::class);
        app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($cynEmployee, $filters);
    }

    public function test_legacy_guard_blocks_null_references_and_prefers_newer_id_when_present(): void
    {
        $enabledBranch = $this->branch('S2-ID-COMPAT', true);
        $employeeId = $this->employee('STAGE2-ID-COMPAT', $enabledBranch, 'CYN');

        $filters = [
            'month' => 10,
            'year' => 2026,
            'cutoff' => 1,
            'payroll_coverage_type' => 'cutoff',
        ];

        $this->insertStaleImpact($employeeId, null, 'null-reference');
        try {
            app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($employeeId, $filters);
            self::fail('A stale impact without a payroll reference must block release.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Payroll release is blocked', $exception->getMessage());
        }

        DB::table('leave_credit_payroll_impacts')->delete();
        self::assertFalse(Schema::hasColumn('payrelease', 'id'), 'The disposable source schema must exercise the legacy branch.');

        Schema::table('payrelease', static function ($table): void {
            $table->unsignedBigInteger('id')->nullable();
        });

        try {
            DB::table('payrelease')->insert([
                'id' => 900001,
                'emid' => $employeeId,
                'payid' => 16,
                'paytype' => 2,
                'lmnth' => 10,
                'lyr' => 2026,
                'payprd' => 1,
                'payrel' => 0,
                'eeamt' => '50.00',
                'onhold' => 0,
                'payroll_coverage_type' => 'cutoff',
            ]);

            // When id exists, a legacy payid value must not be mistaken for
            // the canonical identity of this newer-schema payroll row.
            $this->insertStaleImpact($employeeId, 16, 'legacy-value-on-new-schema');
            app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($employeeId, $filters);

            DB::table('leave_credit_payroll_impacts')->delete();
            $this->insertStaleImpact($employeeId, 900001, 'canonical-id-on-new-schema');
            $this->expectException(\RuntimeException::class);
            app(PayrollReleaseGuard::class)->assertNoStaleLeaveCreditImpacts($employeeId, $filters);
        } finally {
            DB::table('leave_credit_payroll_impacts')->delete();
            DB::table('payrelease')->where('emid', $employeeId)->delete();
            Schema::table('payrelease', static function ($table): void {
                $table->dropColumn('id');
            });
        }
    }

    public function test_legacy_payid_supersession_scopes_employee_period_and_coverage(): void
    {
        $enabledBranch = $this->branch('S2-SUPERSEDE', true);
        $cynEmployee = $this->employee('STAGE2-SUPERSEDE-CYN', $enabledBranch, 'CYN');
        $lpgEmployee = $this->employee('STAGE2-SUPERSEDE-LPG', $enabledBranch, 'LPG');
        $metadata = [
            'month' => 10,
            'year' => 2026,
            'cutoff' => 1,
            'coverage_type' => 'cutoff',
            'coverage_from' => null,
            'coverage_to' => null,
        ];

        $this->insertStaleImpact($cynEmployee, 16, 'supersede-match', $metadata);
        $this->insertStaleImpact($lpgEmployee, 16, 'supersede-other-employee', $metadata);
        $this->insertStaleImpact($cynEmployee, 16, 'supersede-other-period', array_merge($metadata, ['cutoff' => 2]));

        app(PayrollReleaseGuard::class)->supersedeDraftLeaveCreditImpacts([
            (object) [
                'emid' => $cynEmployee,
                'payid' => 16,
                'lmnth' => 10,
                'lyr' => 2026,
                'payprd' => 1,
                'payroll_coverage_type' => 'cutoff',
                'payroll_coverage_from' => null,
                'payroll_coverage_to' => null,
            ],
        ]);

        self::assertSame('superseded', DB::table('leave_credit_payroll_impacts')->where('source_id', 'supersede-match')->value('status'));
        self::assertSame('draft_stale', DB::table('leave_credit_payroll_impacts')->where('source_id', 'supersede-other-employee')->value('status'));
        self::assertSame('draft_stale', DB::table('leave_credit_payroll_impacts')->where('source_id', 'supersede-other-period')->value('status'));
    }

    private function actor(array $permissionNames, string $username): UserModel
    {
        $role = Role::create([
            'name' => 'stage2-' . $username,
            'guard_name' => 'web',
            'is_employee_role' => false,
        ]);

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $permissionNames)
            ->get();

        self::assertCount(count($permissionNames), $permissions, 'One or more required permissions are missing from the isolated schema.');
        $role->syncPermissions($permissions);

        $user = UserModel::create([
            'fullname' => 'Stage 2 Test User',
            'username' => $username,
            'uname' => $username,
            'spassword' => bcrypt('stage2'),
            'account_context' => UserModel::CONTEXT_BACK_OFFICE,
        ]);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function branch(string $code, bool $accountFilterEnabled): int
    {
        return (int) DB::table('combranch')->insertGetId([
            'code' => $code,
            'name' => $code,
            'address' => 'Synthetic Address',
            'telno' => '0000000',
            'account_filter_enabled' => $accountFilterEnabled ? 1 : 0,
        ]);
    }

    private function employee(string $code, int $branchId, string $accountGroup): int
    {
        return (int) EmployeeModel::query()->create([
            'ecode' => $code,
            'fname' => 'Synthetic',
            'lname' => 'Employee',
            'branch' => $branchId,
            'emrem' => 1,
            'account_group' => $accountGroup,
            'employee_type' => 'regular',
            'work_category' => 'office',
        ])->getKey();
    }

    private function assertThrowsValidation(callable $callback, string $message): void
    {
        try {
            $callback();
            self::fail('Expected Account scope validation to fail.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString($message, $exception->errors()['account_group'][0]);
        }
    }

    private function queryRoute(string $routeName, array $filters): string
    {
        return route($routeName) . '?' . http_build_query($filters);
    }

    private function insertStaleImpact(int $employeeId, ?int $payrollId, string $sourceId, ?array $metadata = null): void
    {
        DB::table('leave_credit_payroll_impacts')->insert([
            'reconciliation_run_id' => 1,
            'employee_id' => $employeeId,
            'credit_year' => 2026,
            'source_type' => 'stage2-test',
            'source_id' => $sourceId,
            'payroll_id' => $payrollId,
            'payroll_state' => 'draft',
            'old_funded_units' => '1.000',
            'new_funded_units' => '2.000',
            'difference_units' => '1.000',
            'direction' => 'underpaid_credit',
            'status' => 'draft_stale',
            'metadata' => $metadata === null ? null : json_encode($metadata, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
