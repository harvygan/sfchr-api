<?php

declare(strict_types=1);

namespace Tests\Feature\DepartmentApprover;

use App\Models\DepartmentApproverAssignment;
use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverAssignmentService;
use App\Services\Approval\DepartmentApproverResolver;
use App\Services\Approval\DepartmentApproverReassignmentService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class ApproverSetupRedesignIntegrationTest extends TestCase
{
    private DepartmentApproverResolver $resolver;
    private int $main;
    private int $branch2;
    private int $hr;
    private EmployeeModel $alice;
    private EmployeeModel $bob;
    private EmployeeModel $david;
    private EmployeeModel $filer;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') $this->markTestSkipped('Approver Setup integration requires disposable MariaDB.');
        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables(); $this->schema(); $this->fixtures();
        $this->resolver = app(DepartmentApproverResolver::class);
        Carbon::setTestNow('2026-08-30 09:00:00');
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

    public function test_primary_and_ordered_backup_are_branch_department_scoped(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1);
        $this->assign($this->main, $this->hr, $this->bob, 2);
        self::assertSame($this->alice->id, $this->resolver->resolve($this->filer, 'leave', now())->approver?->id);
        $this->alice->update(['emrem' => 0]);
        $result = $this->resolver->resolve($this->filer, 'leave', now());
        self::assertSame(DepartmentApproverResolver::MODE_BACKUP_SELECTED, $result->mode);
        self::assertSame($this->bob->id, $result->approver?->id);
        self::assertSame('EMPLOYEE_INACTIVE', $result->skippedCandidates[0]['reason']);
    }

    public function test_self_filing_selects_primary_without_manual_or_head_fallback(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1); $this->assign($this->main, $this->hr, $this->bob, 2);
        $this->alice->update(['branch' => $this->main, 'dept' => $this->hr]);
        $result = $this->resolver->resolve($this->alice->fresh(), 'cash_advance', now());
        self::assertSame($this->alice->id, $result->approver?->id);
        self::assertSame(DepartmentApproverResolver::MODE_PRIMARY_SELECTED, $result->mode);
        self::assertSame([], $result->skippedCandidates);
        self::assertArrayNotHasKey('fallback_candidates', $result->toArray());
    }

    public function test_only_approved_leave_on_routing_date_skips_candidate(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1); $this->assign($this->main, $this->hr, $this->bob, 2);
        $future = DB::table('leavefile')->insertGetId(['emid' => $this->alice->id, 'dincfdate' => '2026-09-10', 'dinctdate' => '2026-09-10', 'apprec' => 1, 'hrrev' => 1]);
        DB::table('leavehrapp')->insert(['leavefile' => $future, 'rem' => 1]);
        self::assertSame($this->alice->id, $this->resolver->resolve($this->filer, 'leave', '2026-09-10')->approver?->id);
        $today = DB::table('leavefile')->insertGetId(['emid' => $this->alice->id, 'dincfdate' => '2026-08-30', 'dinctdate' => '2026-08-30', 'apprec' => 1, 'hrrev' => 1]);
        DB::table('leavehrapp')->insert(['leavefile' => $today, 'rem' => 1]);
        self::assertSame($this->bob->id, $this->resolver->resolve($this->filer, 'leave', '2026-09-10')->approver?->id);
    }

    public function test_no_primary_blocks_even_when_a_backup_exists(): void
    {
        $this->assign($this->main, $this->hr, $this->bob, 2);
        $result = $this->resolver->resolve($this->filer, 'leave', now());
        self::assertNull($result->approver);
        self::assertSame('NO_PRIMARY_APPROVER_CONFIGURED', $result->reason);
        $this->expectException(ValidationException::class);
        $this->resolver->resolveOrFail($this->filer, 'leave');
    }

    public function test_self_filing_without_backup_selects_primary_as_owner(): void
    {
        $this->assign($this->main, $this->hr, $this->filer, 1);
        $result = $this->resolver->resolve($this->filer, 'leave', now());
        self::assertSame($this->filer->id, $result->approver?->id);
        self::assertSame(DepartmentApproverResolver::MODE_PRIMARY_SELECTED, $result->mode);
        self::assertSame([], $result->skippedCandidates);
    }

    public function test_multiple_skip_reasons_reach_third_priority(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1);
        $this->assign($this->main, $this->hr, $this->filer, 2);
        $this->assign($this->main, $this->hr, $this->bob, 3);
        $leave = DB::table('leavefile')->insertGetId(['emid' => $this->alice->id, 'dincfdate' => '2026-08-30', 'dinctdate' => '2026-08-30', 'apprec' => 1, 'hrrev' => 1]);
        DB::table('leavehrapp')->insert(['leavefile' => $leave, 'rem' => 1]);
        $result = $this->resolver->resolve($this->filer, 'retention', now(), null, [$this->filer->id]);
        self::assertSame($this->bob->id, $result->approver?->id);
        self::assertSame(['APPROVED_LEAVE_ON_ROUTING_DATE', 'EXCLUDED_CURRENT_OWNER'], array_column($result->skippedCandidates, 'reason'));
    }

    public function test_missing_account_or_permission_skips_primary(): void
    {
        $permissionless = $this->employee('Permissionless', $this->main, $this->hr);
        UserModel::create(['employee_id' => $permissionless->id, 'account_context' => 'employee', 'username' => 'permissionless', 'spassword' => bcrypt('x')]);
        $this->assign($this->main, $this->hr, $permissionless, 1); $this->assign($this->main, $this->hr, $this->bob, 2);
        $result = $this->resolver->resolve($this->filer, 'government_loan', now());
        self::assertSame($this->bob->id, $result->approver?->id);
        self::assertSame('ACCOUNT_OR_PERMISSION_UNAVAILABLE', $result->skippedCandidates[0]['reason']);
    }

    public function test_partial_workflow_permission_set_does_not_make_primary_eligible(): void
    {
        $partial = $this->employee('Partial', $this->main, $this->hr);
        $account = UserModel::create(['employee_id' => $partial->id, 'account_context' => 'employee', 'username' => 'partial', 'spassword' => bcrypt('x')]);
        $role = Role::create(['name' => 'partial-approver', 'guard_name' => 'web', 'is_employee_role' => true]);
        $role->givePermissionTo(Permission::query()->where('name', 'view approval leave')->firstOrFail());
        $account->assignRole($role);
        $this->assign($this->main, $this->hr, $partial, 1);
        $this->assign($this->main, $this->hr, $this->bob, 2);

        $result = $this->resolver->resolve($this->filer, 'leave', now());

        self::assertSame($this->bob->id, $result->approver?->id);
        self::assertSame('ACCOUNT_OR_PERMISSION_UNAVAILABLE', $result->skippedCandidates[0]['reason']);
    }

    public function test_employee_role_with_complete_bundle_remains_setup_eligible(): void
    {
        self::assertTrue($this->resolver->departmentSetupCandidates()->contains('id', $this->alice->id));
        self::assertTrue($this->resolver->hasAllWorkflowPermissions($this->alice));
    }

    public function test_employee_approver_role_with_complete_employee_context_bundle_is_eligible(): void
    {
        $dedicated = $this->employee('Dedicated', $this->branch2, $this->hr);
        $account = $this->dedicatedAccount($dedicated, 'dedicated-approver', $this->requiredPermissionNames());
        $subject = $this->employee('BranchTwoFiler', $this->branch2, $this->hr);
        $this->account($subject);

        app(DepartmentApproverAssignmentService::class)->create([
            'branch_id' => $this->branch2,
            'department_id' => $this->hr,
            'approver_employee_id' => $dedicated->id,
            'priority' => 1,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ], null);

        self::assertTrue((bool) $account->roles->first()->is_employee_role);
        self::assertTrue($this->resolver->isUsableDepartmentApproverAccount($account));
        foreach (\App\Support\Authorization\DepartmentApproverPermissionBundle::DERIVED_ACTION_ABILITIES as $ability) {
            self::assertTrue($account->can($ability), $ability);
        }
        self::assertTrue($this->resolver->departmentSetupCandidates()->contains('id', $dedicated->id));
        self::assertSame($dedicated->id, $this->resolver->resolve($subject, 'government_loan', now())->approver?->id);

        $permissionContext = app(\App\Services\Authorization\PermissionContextService::class);
        $assignableNames = $permissionContext->allowedQuery($role = $account->roles->first())->pluck('name');
        self::assertEmpty(array_diff($this->requiredPermissionNames(), $assignableNames->all()));

        $unrelatedAdminPermission = Permission::create([
            'name' => 'unrelated admin-only permission',
            'guard_name' => 'web',
            'permission_context' => 'admin',
        ]);
        self::assertTrue($permissionContext->incompatible($role, [$unrelatedAdminPermission])->contains('id', $unrelatedAdminPermission->id));
    }

    public function test_dedicated_role_missing_one_workflow_permission_remains_visible_but_not_usable_for_that_workflow(): void
    {
        $partial = $this->employee('DedicatedPartial', $this->branch2, $this->hr);
        $permissions = array_merge(
            array_values(array_diff($this->requiredPermissionNames(), ['employee approval leave'])),
            ['approval']
        );
        $account = $this->dedicatedAccount($partial, 'dedicated-partial', $permissions);

        self::assertFalse($this->resolver->isUsableDepartmentApproverAccount($account));
        self::assertTrue($this->resolver->departmentSetupCandidates()->contains('id', $partial->id));
        self::assertContains('leave', $this->resolver->missingWorkflowPermissions($partial));
    }

    public function test_linked_admin_context_role_without_employee_approval_bundle_is_ineligible(): void
    {
        $admin = $this->employee('LinkedAdmin', $this->main, $this->hr);
        $role = Role::create(['name' => 'linked-admin', 'guard_name' => 'web', 'is_employee_role' => false]);
        $permission = Permission::create(['name' => 'manage unrelated admin feature', 'guard_name' => 'web', 'permission_context' => 'admin']);
        $role->givePermissionTo($permission);
        $account = UserModel::create(['employee_id' => $admin->id, 'account_context' => 'backoffice', 'username' => 'linked-admin', 'spassword' => bcrypt('x')]);
        $account->assignRole($role);

        self::assertFalse($this->resolver->isUsableDepartmentApproverAccount($account));
        foreach (\App\Support\Authorization\DepartmentApproverPermissionBundle::DERIVED_ACTION_ABILITIES as $ability) {
            self::assertFalse($account->can($ability), $ability);
        }
        self::assertFalse($this->resolver->departmentSetupCandidates()->contains('id', $admin->id));
    }

    public function test_complete_bundle_without_employee_link_does_not_create_approver_identity(): void
    {
        $role = Role::create(['name' => 'unlinked-dedicated-approver', 'guard_name' => 'web', 'is_employee_role' => false]);
        $role->givePermissionTo(Permission::query()->whereIn('name', $this->requiredPermissionNames())->get());
        $account = UserModel::create([
            'employee_id' => null,
            'account_context' => 'backoffice',
            'username' => 'unlinked-dedicated-approver',
            'spassword' => bcrypt('x'),
        ]);
        $account->assignRole($role);

        self::assertFalse($this->resolver->isUsableDepartmentApproverAccount($account));
        foreach (\App\Support\Authorization\DepartmentApproverPermissionBundle::DERIVED_ACTION_ABILITIES as $ability) {
            self::assertFalse($account->can($ability), $ability);
        }
    }

    public function test_self_filing_can_select_a_dedicated_role_primary(): void
    {
        $dedicated = $this->employee('DedicatedSelfFiler', $this->branch2, $this->hr);
        $this->dedicatedAccount($dedicated, 'dedicated-self-filer', $this->requiredPermissionNames());
        $backup = $this->employee('DedicatedBackup', $this->branch2, $this->hr);
        $this->dedicatedAccount($backup, 'dedicated-backup', $this->requiredPermissionNames());
        $this->assign($this->branch2, $this->hr, $dedicated, 1);
        $this->assign($this->branch2, $this->hr, $backup, 2);

        $result = $this->resolver->resolve($dedicated, 'leave', now());

        self::assertSame($dedicated->id, $result->approver?->id);
        self::assertSame(DepartmentApproverResolver::MODE_PRIMARY_SELECTED, $result->mode);
        self::assertSame([], $result->skippedCandidates);
    }

    public function test_all_candidates_unavailable_blocks_without_head_or_admin_fallback(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1); $this->assign($this->main, $this->hr, $this->bob, 2);
        $this->alice->update(['emrem' => 0]); $this->bob->update(['emrem' => 0]);
        $result = $this->resolver->resolve($this->filer, 'cash_advance', now());
        self::assertNull($result->approver);
        self::assertSame('NO_ELIGIBLE_APPROVER', $result->reason);
        self::assertSame(['EMPLOYEE_INACTIVE', 'EMPLOYEE_INACTIVE'], array_column($result->skippedCandidates, 'reason'));
    }

    public function test_effective_dates_are_inclusive_and_future_assignment_is_not_early(): void
    {
        DepartmentApproverAssignment::create(['branch_id' => $this->main, 'department_id' => $this->hr, 'approver_employee_id' => $this->alice->id, 'priority' => 1, 'effective_from' => '2026-08-01', 'effective_to' => '2026-08-30']);
        DepartmentApproverAssignment::create(['branch_id' => $this->main, 'department_id' => $this->hr, 'approver_employee_id' => $this->bob->id, 'priority' => 1, 'effective_from' => '2026-08-31']);
        self::assertSame($this->alice->id, $this->resolver->resolve($this->filer, 'leave', now())->approver?->id);
        Carbon::setTestNow('2026-08-31 09:00:00');
        self::assertSame($this->bob->id, $this->resolver->resolve($this->filer, 'leave', now())->approver?->id);
    }

    public function test_headid_never_changes_configured_owner(): void
    {
        DB::table('comoffice')->where('id', $this->hr)->update(['headid' => 999]);
        $this->assign($this->main, $this->hr, $this->alice, 1);
        self::assertSame($this->alice->id, $this->resolver->resolve($this->filer, 'government_loan', now())->approver?->id);
        DB::table('comoffice')->where('id', $this->hr)->update(['headid' => 123]);
        self::assertSame($this->alice->id, $this->resolver->resolve($this->filer, 'government_loan', now())->approver?->id);
    }

    public function test_same_department_different_branch_resolves_independently(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1); $this->assign($this->branch2, $this->hr, $this->bob, 1);
        $other = $this->employee('Other', $this->branch2, $this->hr); $this->account($other);
        self::assertSame($this->alice->id, $this->resolver->resolve($this->filer, 'travel_pass', now())->approver?->id);
        self::assertSame($this->bob->id, $this->resolver->resolve($other, 'travel_pass', now())->approver?->id);
    }

    public function test_one_approver_can_cover_multiple_scopes(): void
    {
        $accounting = DB::table('comoffice')->insertGetId(['name' => 'Accounting']);
        foreach ([[$this->main, $this->hr], [$this->main, $accounting], [$this->branch2, $accounting]] as [$branch, $department]) $this->assign($branch, $department, $this->alice, 1);
        foreach ([[$this->main, $this->hr], [$this->main, $accounting], [$this->branch2, $accounting]] as $index => [$branch, $department]) {
            $employee = $this->employee('Scope'.$index, $branch, $department); $this->account($employee);
            self::assertSame($this->alice->id, $this->resolver->resolve($employee, 'official_business', now())->approver?->id);
        }
    }

    public function test_pending_owner_is_immutable_until_explicit_reassignment_then_audit_records_change(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1); $this->assign($this->main, $this->hr, $this->bob, 2);
        $requestId = DB::table('cash_advances')->insertGetId(['employee_id' => $this->filer->id, 'requested_amount' => 1000, 'status' => 'pending', 'operations_manager_status' => 'pending', 'department_approver_employee_id' => $this->alice->id, 'operations_manager_employee_id' => $this->alice->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT, 'created_at' => now(), 'updated_at' => now()]);
        $this->alice->update(['emrem' => 0]);
        self::assertSame($this->alice->id, (int) DB::table('cash_advances')->where('id', $requestId)->value('department_approver_employee_id'));
        $audit = app(DepartmentApproverReassignmentService::class)->reassign('cash_advance', $requestId, $this->alice->id, 'Primary is unavailable for pending approval.', 1);
        self::assertSame($this->bob->id, (int) DB::table('cash_advances')->where('id', $requestId)->value('department_approver_employee_id'));
        self::assertSame($this->alice->id, $audit->previous_approver_employee_id);
        self::assertSame($this->bob->id, $audit->new_approver_employee_id);
        self::assertSame('Primary is unavailable for pending approval.', $audit->reason);
    }

    public function test_processed_request_cannot_be_reassigned(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1); $this->assign($this->main, $this->hr, $this->bob, 2);
        $requestId = DB::table('cash_advances')->insertGetId(['employee_id' => $this->filer->id, 'requested_amount' => 1000, 'status' => 'approved', 'operations_manager_status' => 'approved', 'department_approver_employee_id' => $this->alice->id, 'operations_manager_employee_id' => $this->alice->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->expectException(ValidationException::class);
        app(DepartmentApproverReassignmentService::class)->reassign('cash_advance', $requestId, $this->alice->id, 'Attempt after processing is forbidden.', 1);
    }

    public function test_stale_reassignment_is_rejected_without_owner_or_audit_mutation(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1);
        $this->assign($this->main, $this->hr, $this->bob, 2);
        $requestId = DB::table('cash_advances')->insertGetId(['employee_id' => $this->filer->id, 'requested_amount' => 1000, 'status' => 'pending', 'operations_manager_status' => 'pending', 'department_approver_employee_id' => $this->alice->id, 'operations_manager_employee_id' => $this->alice->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT, 'created_at' => now(), 'updated_at' => now()]);

        $service = app(DepartmentApproverReassignmentService::class);
        $service->reassign('cash_advance', $requestId, $this->alice->id, 'First administrator reassignment.', 1);

        try {
            $service->reassign('cash_advance', $requestId, $this->alice->id, 'Stale duplicate administrator reassignment.', 1);
            self::fail('A stale owner token was accepted.');
        } catch (ValidationException $exception) {
            self::assertSame(409, $exception->status);
            self::assertArrayHasKey('expected_current_approver_employee_id', $exception->errors());
        }

        self::assertSame($this->bob->id, (int) DB::table('cash_advances')->where('id', $requestId)->value('department_approver_employee_id'));
        self::assertSame(1, DB::table('department_approver_reassignments')->where('workflow_type', 'cash_advance')->where('request_id', $requestId)->count());
    }

    #[DataProvider('departmentWorkflowProvider')]
    public function test_every_department_workflow_uses_the_same_primary_assignment(string $workflow): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1);

        $result = $this->resolver->resolve($this->filer, $workflow, now());

        self::assertSame($this->alice->id, $result->approver?->id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $result->approverType);
        self::assertSame(DepartmentApproverResolver::MODE_PRIMARY_SELECTED, $result->mode);
    }

    public static function departmentWorkflowProvider(): array
    {
        return [
            'Leave' => ['leave'],
            'Official Business' => ['official_business'],
            'Travel Pass' => ['travel_pass'],
            'Travel Order' => ['travel_order'],
            'Overtime Request and inherited Claim' => ['overtime_request'],
            'Retention' => ['retention'],
            'Retention Withdrawal' => ['retention_withdrawal'],
            'Cash Advance' => ['cash_advance'],
            'Government Loan' => ['government_loan'],
        ];
    }

    public function test_primary_filing_own_leave_keeps_primary_as_approver_without_approved_leave_state(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1);
        $this->assign($this->main, $this->hr, $this->bob, 2);
        $this->alice->update(['branch' => $this->main, 'dept' => $this->hr]);

        $result = $this->resolver->resolve($this->alice->fresh(), 'leave', now());

        self::assertSame($this->alice->id, $result->approver?->id);
        self::assertSame([], $result->skippedCandidates);
        self::assertSame(0, DB::table('leavefile')->where('emid', $this->alice->id)->count());
    }

    public function test_snapshot_owner_is_not_recalculated_when_assignments_change(): void
    {
        $this->assign($this->main, $this->hr, $this->alice, 1);
        $requestId = DB::table('cash_advances')->insertGetId(['employee_id' => $this->filer->id, 'requested_amount' => 1000, 'status' => 'pending', 'operations_manager_status' => 'pending', 'department_approver_employee_id' => $this->alice->id, 'operations_manager_employee_id' => $this->alice->id, 'department_approver_source' => 'head', 'created_at' => now(), 'updated_at' => now()]);
        DepartmentApproverAssignment::query()->update(['deactivated_at' => now()]);
        $this->assign($this->main, $this->hr, $this->bob, 1);

        $stored = DB::table('cash_advances')->where('id', $requestId)->first();
        self::assertSame($this->alice->id, (int) $stored->department_approver_employee_id);
        self::assertSame('head', $stored->department_approver_source);
    }

    public function test_overlap_rules_reject_same_priority_and_same_employee(): void
    {
        $service = app(DepartmentApproverAssignmentService::class);
        $base = ['branch_id' => $this->main, 'department_id' => $this->hr, 'approver_employee_id' => $this->alice->id, 'priority' => 1, 'effective_from' => '2026-08-01', 'effective_to' => null];
        $service->create($base, null);
        try { $service->create(array_merge($base, ['approver_employee_id' => $this->bob->id]), null); self::fail('Overlapping Primary accepted.'); } catch (ValidationException $e) { self::assertArrayHasKey('priority', $e->errors()); }
        try { $service->create(array_merge($base, ['priority' => 2]), null); self::fail('Same employee at overlapping priority accepted.'); } catch (ValidationException $e) { self::assertArrayHasKey('approver_employee_id', $e->errors()); }
    }

    public function test_extending_assignment_end_date_cannot_overlap_the_next_assignment(): void
    {
        $service = app(DepartmentApproverAssignmentService::class);
        $first = $service->create(['branch_id' => $this->main, 'department_id' => $this->hr, 'approver_employee_id' => $this->alice->id, 'priority' => 1, 'effective_from' => '2026-08-01', 'effective_to' => '2026-08-15'], null);
        $service->create(['branch_id' => $this->main, 'department_id' => $this->hr, 'approver_employee_id' => $this->bob->id, 'priority' => 1, 'effective_from' => '2026-08-16', 'effective_to' => null], null);

        $this->expectException(ValidationException::class);
        $service->end($first, '2026-08-20', null);
    }

    private function assign(int $branch, int $department, EmployeeModel $employee, int $priority): void
    {
        DepartmentApproverAssignment::create(['branch_id' => $branch, 'department_id' => $department, 'approver_employee_id' => $employee->id, 'priority' => $priority, 'effective_from' => '2026-01-01']);
    }

    private function fixtures(): void
    {
        $this->main = DB::table('combranch')->insertGetId(['name' => 'Main']); $this->branch2 = DB::table('combranch')->insertGetId(['name' => 'Branch 2']);
        $this->hr = DB::table('comoffice')->insertGetId(['name' => 'HR']);
        $this->alice = $this->employee('Alice', $this->main, $this->hr); $this->bob = $this->employee('Bob', $this->branch2, $this->hr); $this->david = $this->employee('David', $this->main, $this->hr); $this->filer = $this->employee('Filer', $this->main, $this->hr);
        $role = Role::create(['name' => 'employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        foreach (array_unique(array_merge([DepartmentApproverResolver::MENU_PERMISSION], ...array_values(DepartmentApproverResolver::PERMISSIONS))) as $name) { $permission = Permission::create(['name' => $name, 'guard_name' => 'web', 'permission_context' => 'employee']); $role->givePermissionTo($permission); }
        foreach ([$this->alice, $this->bob, $this->david, $this->filer] as $employee) $this->account($employee);
    }

    private function employee(string $name, int $branch, int $department): EmployeeModel
    {
        return EmployeeModel::create(['ecode' => $name, 'fname' => $name, 'lname' => 'Test', 'branch' => $branch, 'dept' => $department, 'emrem' => 1]);
    }

    private function account(EmployeeModel $employee): void
    {
        $account = UserModel::create(['employee_id' => $employee->id, 'account_context' => 'employee', 'username' => strtolower($employee->fname).$employee->id, 'spassword' => bcrypt('x')]);
        $account->assignRole('employee');
    }

    private function dedicatedAccount(EmployeeModel $employee, string $roleName, array $permissionNames): UserModel
    {
        $role = Role::create(['name' => $roleName, 'guard_name' => 'web', 'is_employee_role' => true]);
        $role->givePermissionTo(Permission::query()->whereIn('name', $permissionNames)->get());
        $account = UserModel::create([
            'employee_id' => $employee->id,
            'account_context' => 'employee',
            'username' => $roleName,
            'spassword' => bcrypt('x'),
        ]);
        $account->assignRole($role);

        return $account->load('roles.permissions', 'permissions', 'employee');
    }

    private function requiredPermissionNames(): array
    {
        return array_values(array_unique(array_merge([DepartmentApproverResolver::MENU_PERMISSION], ...array_values(DepartmentApproverResolver::PERMISSIONS))));
    }

    private function schema(): void
    {
        Schema::create('employee', fn (Blueprint $t) => [$t->integer('id')->autoIncrement(), $t->string('ecode')->nullable(), $t->string('fname')->nullable(), $t->string('mname')->nullable(), $t->string('lname')->nullable(), $t->string('designation')->nullable(), $t->integer('branch')->nullable(), $t->integer('dept')->nullable(), $t->integer('emrem')->default(1), $t->date('inactive_date')->nullable(), $t->integer('empos')->nullable()]);
        Schema::create('emposition', fn (Blueprint $t) => [$t->increments('id'), $t->string('title')->nullable()]);
        Schema::create('combranch', fn (Blueprint $t) => [$t->increments('id'), $t->string('name')->nullable()]);
        Schema::create('comoffice', fn (Blueprint $t) => [$t->increments('id'), $t->string('name')->nullable(), $t->integer('headid')->nullable()]);
        Schema::create('muser', fn (Blueprint $t) => [$t->increments('id'), $t->integer('employee_id')->nullable(), $t->string('account_context')->nullable(), $t->string('username'), $t->string('spassword')->nullable()]);
        Schema::create('roles', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->boolean('is_employee_role')->default(false), $t->timestamps(), $t->unique(['name','guard_name'])]);
        Schema::create('permissions', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->string('permission_context')->nullable(), $t->timestamps(), $t->unique(['name','guard_name'])]);
        Schema::create('model_has_roles', fn (Blueprint $t) => [$t->unsignedBigInteger('role_id'), $t->string('model_type'), $t->unsignedBigInteger('model_id'), $t->primary(['role_id','model_id','model_type'])]);
        Schema::create('model_has_permissions', fn (Blueprint $t) => [$t->unsignedBigInteger('permission_id'), $t->string('model_type'), $t->unsignedBigInteger('model_id'), $t->primary(['permission_id','model_id','model_type'])]);
        Schema::create('role_has_permissions', fn (Blueprint $t) => [$t->unsignedBigInteger('permission_id'), $t->unsignedBigInteger('role_id'), $t->primary(['permission_id','role_id'])]);
        Schema::create('department_approver_assignments', fn (Blueprint $t) => [$t->id(), $t->integer('branch_id'), $t->integer('department_id'), $t->integer('approver_employee_id'), $t->unsignedSmallInteger('priority'), $t->date('effective_from'), $t->date('effective_to')->nullable(), $t->timestamp('deactivated_at')->nullable(), $t->integer('created_by_user_id')->nullable(), $t->integer('updated_by_user_id')->nullable(), $t->timestamps()]);
        Schema::create('leavefile', fn (Blueprint $t) => [$t->increments('id'), $t->integer('emid'), $t->date('dincfdate')->nullable(), $t->date('dinctdate')->nullable(), $t->integer('apprec')->nullable(), $t->integer('hrrev')->nullable()]);
        Schema::create('leavehrapp', fn (Blueprint $t) => [$t->increments('id'), $t->integer('leavefile'), $t->integer('rem')->nullable()]);
        Schema::create('cash_advances', fn (Blueprint $t) => [$t->increments('id'), $t->integer('employee_id'), $t->decimal('requested_amount', 12, 2), $t->string('status'), $t->string('operations_manager_status')->nullable(), $t->integer('operations_manager_employee_id')->nullable(), $t->integer('department_approver_employee_id')->nullable(), $t->string('department_approver_source')->nullable(), $t->timestamps()]);
        Schema::create('department_approver_reassignments', fn (Blueprint $t) => [$t->id(), $t->string('workflow_type'), $t->unsignedBigInteger('request_id'), $t->integer('branch_id'), $t->integer('department_id'), $t->integer('previous_approver_employee_id'), $t->integer('new_approver_employee_id'), $t->text('reason'), $t->integer('reassigned_by_user_id')->nullable(), $t->timestamp('created_at')->nullable()]);
    }
}
