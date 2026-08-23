<?php

namespace Tests\Feature\Authorization;

use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\RoleAssignmentService;
use App\Services\Employee\EmployeeAccountLifecycleService;
use App\Services\Employee\EmployeeAccountResolution;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeAccountTransitionAdoptionTest extends StageOneAuthorizationContextTestCase
{
    public function test_safe_unresolved_employee_account_is_adopted_without_creating_a_duplicate(): void
    {
        $employee = $this->employeeModel(101);
        $role = $this->role('Transition Employee', true);
        $candidate = $this->unresolvedAccount($employee, 'transition-employee', [$role]);

        $result = $this->resolve($employee);

        $this->assertSame(EmployeeAccountResolution::ADOPTED, $result->type);
        $this->assertSame($candidate->id, $result->account->id);
        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $candidate->fresh()->account_context);
        $this->assertSame([$role->name], $candidate->fresh()->roles()->pluck('name')->all());
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
        $this->assertDatabaseHas('ulog', [
            'module_key' => 'employee',
            'action_key' => 'account_context_adopt',
            'employee_id' => $employee->id,
        ]);
    }

    public function test_unresolved_backoffice_candidate_is_rejected_without_creation(): void
    {
        $employee = $this->employeeModel(102);
        $candidate = $this->unresolvedAccount(
            $employee,
            'null-backoffice',
            [$this->role('Transition Admin', false)]
        );

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_zero_role_candidate_is_rejected_without_creation(): void
    {
        $employee = $this->employeeModel(103);
        $candidate = $this->unresolvedAccount($employee, 'zero-role');

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_multiple_role_candidate_is_rejected_without_role_removal_or_creation(): void
    {
        $employee = $this->employeeModel(104);
        $candidate = $this->unresolvedAccount($employee, 'multiple-role', [
            $this->role('Multiple Employee', true),
            $this->role('Multiple Admin', false),
        ]);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
        $this->assertSame(2, $candidate->fresh()->roles()->count());
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_multiple_null_candidates_are_rejected_without_selection(): void
    {
        $employee = $this->employeeModel(105);
        $role = $this->role('Multiple Candidate Employee', true);
        $first = $this->unresolvedAccount($employee, 'null-first', [$role]);
        $second = $this->unresolvedAccount($employee, 'null-second', [$role]);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($first->fresh()->account_context);
        $this->assertNull($second->fresh()->account_context);
        $this->assertSame(2, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_multiple_resolved_employee_accounts_are_rejected_without_selection(): void
    {
        $employee = $this->employeeModel(116);
        $role = $this->role('Duplicate Resolved Employee', true);
        $first = $this->resolvedAccount($employee, 'resolved-first', $role);
        $second = $this->resolvedAccount($employee, 'resolved-second', $role);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $first->fresh()->account_context);
        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $second->fresh()->account_context);
        $this->assertSame(2, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_unresolved_role_context_blocks_adoption(): void
    {
        $employee = $this->employeeModel(117);
        $role = Role::create([
            'name' => 'Unresolved Transition Role',
            'guard_name' => 'web',
            'is_employee_role' => null,
        ]);
        $candidate = $this->unresolvedAccount($employee, 'unresolved-role-context', [$role]);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
    }

    public function test_wrong_guard_role_blocks_adoption(): void
    {
        $employee = $this->employeeModel(118);
        $role = Role::create([
            'name' => 'Wrong Guard Employee',
            'guard_name' => 'api',
            'is_employee_role' => true,
        ]);
        $candidate = $this->unresolvedAccount($employee, 'wrong-guard');
        DB::table('model_has_roles')->insert([
            'role_id' => $role->id,
            'model_type' => UserModel::class,
            'model_id' => $candidate->id,
        ]);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
    }

    public function test_unknown_non_null_context_blocks_new_account_creation(): void
    {
        $employee = $this->employeeModel(119);
        $unknown = UserModel::create([
            'employee_id' => $employee->id,
            'account_context' => 'unknown',
            'username' => 'unknown-context',
        ]);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertSame('unknown', $unknown->fresh()->account_context);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_existing_employee_account_wins_and_null_accounts_remain_untouched(): void
    {
        $employee = $this->employeeModel(106);
        $employeeRole = $this->role('Resolved Employee', true);
        $resolved = $this->resolvedAccount($employee, 'resolved-employee', $employeeRole);
        $unresolved = $this->unresolvedAccount($employee, 'left-unresolved');

        $result = $this->resolve($employee);

        $this->assertSame(EmployeeAccountResolution::EXISTING, $result->type);
        $this->assertSame($resolved->id, $result->account->id);
        $this->assertNull($unresolved->fresh()->account_context);
        $this->assertSame(2, UserModel::where('employee_id', $employee->id)->count());
        $this->assertDatabaseMissing('ulog', ['action_key' => 'account_context_adopt']);
    }

    public function test_linked_backoffice_account_is_isolated_and_a_new_employee_account_is_created(): void
    {
        $employee = $this->employeeModel(107);
        $backOfficeRole = $this->role('Isolated Admin', false);
        $backOffice = $this->resolvedBackOfficeAccount($employee, 'isolated-admin', $backOfficeRole);

        $result = $this->resolve($employee);

        $this->assertSame(EmployeeAccountResolution::CREATED, $result->type);
        $this->assertNotSame($backOffice->id, $result->account->id);
        $this->assertSame(UserModel::CONTEXT_BACK_OFFICE, $backOffice->fresh()->account_context);
        $this->assertSame('Isolated Admin', $backOffice->fresh()->roles()->sole()->name);
        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $result->account->account_context);
        $this->assertSame((string) config('authorization.default_employee_role'), $result->account->roles()->sole()->name);
        $this->assertSame(2, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_backoffice_plus_safe_null_candidate_adopts_candidate_without_third_account(): void
    {
        $employee = $this->employeeModel(108);
        $backOffice = $this->resolvedBackOfficeAccount(
            $employee,
            'backoffice-with-candidate',
            $this->role('Back Office With Candidate', false)
        );
        $candidateRole = $this->role('Employee Candidate', true);
        $candidate = $this->unresolvedAccount($employee, 'employee-candidate', [$candidateRole]);

        $result = $this->resolve($employee);

        $this->assertSame(EmployeeAccountResolution::ADOPTED, $result->type);
        $this->assertSame($candidate->id, $result->account->id);
        $this->assertSame(UserModel::CONTEXT_BACK_OFFICE, $backOffice->fresh()->account_context);
        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $candidate->fresh()->account_context);
        $this->assertSame(2, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_repeated_resolution_reuses_adopted_account_and_logs_adoption_once(): void
    {
        $employee = $this->employeeModel(109);
        $candidate = $this->unresolvedAccount(
            $employee,
            'repeat-adoption',
            [$this->role('Repeat Employee', true)]
        );

        $first = $this->resolve($employee);
        $second = $this->resolve($employee);

        $this->assertSame(EmployeeAccountResolution::ADOPTED, $first->type);
        $this->assertSame(EmployeeAccountResolution::EXISTING, $second->type);
        $this->assertSame($candidate->id, $second->account->id);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
        $this->assertSame(1, DB::table('ulog')->where('action_key', 'account_context_adopt')->count());
    }

    public function test_later_failure_rolls_back_adoption_and_does_not_write_audit_log(): void
    {
        $employee = $this->employeeModel(110);
        $candidate = $this->unresolvedAccount(
            $employee,
            'rollback-adoption',
            [$this->role('Rollback Employee', true)]
        );

        try {
            DB::transaction(function () use ($employee): void {
                $this->resolve($employee);

                throw ValidationException::withMessages(['later_action' => 'Simulated failure.']);
            });
            $this->fail('Expected the simulated later action to fail.');
        } catch (ValidationException) {
            // Expected: the enclosing transaction must roll back the adoption.
        }

        $this->assertNull($candidate->fresh()->account_context);
        $this->assertDatabaseMissing('ulog', ['action_key' => 'account_context_adopt']);
    }

    public function test_alternative_employee_role_is_preserved_during_adoption(): void
    {
        $employee = $this->employeeModel(111);
        $alternative = $this->role('Amazing Employee', true);
        $candidate = $this->unresolvedAccount($employee, 'amazing-employee', [$alternative]);

        $result = $this->resolve($employee);

        $this->assertSame($candidate->id, $result->account->id);
        $this->assertSame(['Amazing Employee'], $candidate->fresh()->roles()->pluck('name')->all());
        $this->assertNotSame((string) config('authorization.default_employee_role'), $alternative->name);
    }

    public function test_incompatible_role_permission_blocks_adoption(): void
    {
        $employee = $this->employeeModel(112);
        $role = $this->role('Permission Mismatch Employee', true);
        $role->givePermissionTo($this->permission('admin-only-transition', Permission::CONTEXT_ADMIN));
        $candidate = $this->unresolvedAccount($employee, 'role-permission-mismatch', [$role]);

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_incompatible_direct_permission_blocks_adoption(): void
    {
        $employee = $this->employeeModel(113);
        $candidate = $this->unresolvedAccount(
            $employee,
            'direct-permission-mismatch',
            [$this->role('Direct Permission Employee', true)]
        );
        $candidate->givePermissionTo($this->permission('direct-admin-transition', Permission::CONTEXT_ADMIN));

        $this->assertControlledFailure(fn () => $this->resolve($employee));

        $this->assertNull($candidate->fresh()->account_context);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    public function test_stage_two_accepts_adopted_single_account_and_rejects_a_duplicate(): void
    {
        $employee = $this->employeeModel(114);
        $candidate = $this->unresolvedAccount(
            $employee,
            'stage-two-adoption',
            [$this->role('Stage Two Employee', true)]
        );

        $this->resolve($employee);

        $enforce = require database_path('migrations/2026_08_22_000012_enforce_authorization_context_constraints.php');
        $enforce->up();

        $this->assertSame(UserModel::CONTEXT_EMPLOYEE, $candidate->fresh()->account_context);

        $this->expectException(QueryException::class);
        UserModel::create([
            'employee_id' => $employee->id,
            'account_context' => UserModel::CONTEXT_EMPLOYEE,
            'username' => 'stage-two-duplicate',
        ]);
    }

    public function test_employee_row_lock_conflict_is_controlled_and_retry_does_not_duplicate_on_mariadb(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Authoritative lifecycle locking requires MariaDB/MySQL.');
        }

        $employee = $this->employeeModel(115);
        $baseConfig = config('database.connections.'.DB::getDefaultConnection());
        config(['database.connections.employee_lifecycle_lock_holder' => $baseConfig]);
        DB::purge('employee_lifecycle_lock_holder');
        $holder = DB::connection('employee_lifecycle_lock_holder');

        try {
            $holder->beginTransaction();
            $holder->table('employee')->where('id', $employee->id)->lockForUpdate()->first();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

            $this->assertControlledFailure(fn () => $this->resolve($employee));
            $this->assertSame(0, UserModel::where('employee_id', $employee->id)->count());
        } finally {
            if ($holder->transactionLevel() > 0) {
                $holder->rollBack();
            }
            DB::disconnect('employee_lifecycle_lock_holder');
        }

        $result = $this->resolve($employee);
        $this->assertSame(EmployeeAccountResolution::CREATED, $result->type);
        $this->assertSame(1, UserModel::where('employee_id', $employee->id)->count());
    }

    private function employeeModel(int $id): EmployeeModel
    {
        $this->employee($id);

        return EmployeeModel::findOrFail($id);
    }

    /** @param array<int, Role> $roles */
    private function unresolvedAccount(
        EmployeeModel $employee,
        string $username,
        array $roles = []
    ): UserModel {
        $account = UserModel::create([
            'employee_id' => $employee->id,
            'account_context' => null,
            'username' => $username,
            'uname' => $username,
            'fullname' => $username,
            'spassword' => bcrypt('secret'),
            'role_type' => 5,
            'levid' => 5,
        ]);

        if ($roles !== []) {
            $account->assignRole($roles);
        }

        return $account;
    }

    private function resolvedAccount(EmployeeModel $employee, string $username, Role $role): UserModel
    {
        $account = $this->account(UserModel::CONTEXT_EMPLOYEE, $employee->id, $username);

        return app(RoleAssignmentService::class)->assign($account, $role);
    }

    private function resolvedBackOfficeAccount(EmployeeModel $employee, string $username, Role $role): UserModel
    {
        $account = $this->account(UserModel::CONTEXT_BACK_OFFICE, $employee->id, $username);

        return app(RoleAssignmentService::class)->assign($account, $role);
    }

    private function resolve(EmployeeModel $employee): EmployeeAccountResolution
    {
        return app(EmployeeAccountLifecycleService::class)->resolveForProvisioning($employee);
    }

    private function assertControlledFailure(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected a controlled Employee account configuration failure.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account', $exception->errors());
        }
    }
}
