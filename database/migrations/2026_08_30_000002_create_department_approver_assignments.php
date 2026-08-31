<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureAssignmentTable();
        $this->ensureReassignmentTable();

        $now = now();
        foreach ($this->permissions() as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $permission + ['guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]
            );
        }
        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('department_approver_reassignments');
        Schema::dropIfExists('department_approver_assignments');
        DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_column($this->permissions(), 'name'))->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function permissions(): array
    {
        return [
            ['name' => 'view approver setup', 'fname' => 'Approver Setup', 'sub_name' => 'Organization', 'group' => 'setup', 'sub_group' => 'Page', 'permission_context' => 'admin'],
            ['name' => 'manage approver setup', 'fname' => 'Manage Approver Setup', 'sub_name' => 'Organization', 'group' => 'setup', 'sub_group' => 'Permission', 'permission_context' => 'admin'],
        ];
    }

    private function ensureAssignmentTable(): void
    {
        if (! Schema::hasTable('department_approver_assignments')) {
            Schema::create('department_approver_assignments', fn (Blueprint $table) => $table->id());
        }

        $this->column('department_approver_assignments', 'branch_id', fn (Blueprint $table) => $table->integer('branch_id'));
        $this->column('department_approver_assignments', 'department_id', fn (Blueprint $table) => $table->integer('department_id'));
        $this->column('department_approver_assignments', 'approver_employee_id', fn (Blueprint $table) => $table->integer('approver_employee_id'));
        $this->column('department_approver_assignments', 'priority', fn (Blueprint $table) => $table->unsignedSmallInteger('priority'));
        $this->column('department_approver_assignments', 'effective_from', fn (Blueprint $table) => $table->date('effective_from'));
        $this->column('department_approver_assignments', 'effective_to', fn (Blueprint $table) => $table->date('effective_to')->nullable());
        $this->column('department_approver_assignments', 'deactivated_at', fn (Blueprint $table) => $table->timestamp('deactivated_at')->nullable());
        $this->column('department_approver_assignments', 'created_by_user_id', fn (Blueprint $table) => $table->integer('created_by_user_id')->nullable());
        $this->column('department_approver_assignments', 'updated_by_user_id', fn (Blueprint $table) => $table->integer('updated_by_user_id')->nullable());
        $this->column('department_approver_assignments', 'created_at', fn (Blueprint $table) => $table->timestamp('created_at')->nullable());
        $this->column('department_approver_assignments', 'updated_at', fn (Blueprint $table) => $table->timestamp('updated_at')->nullable());

        $this->constraint('department_approver_assignments', 'daa_branch_fk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_branch_fk FOREIGN KEY (branch_id) REFERENCES combranch(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_assignments', 'daa_department_fk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_department_fk FOREIGN KEY (department_id) REFERENCES comoffice(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_assignments', 'daa_employee_fk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_employee_fk FOREIGN KEY (approver_employee_id) REFERENCES employee(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_assignments', 'daa_created_user_fk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_created_user_fk FOREIGN KEY (created_by_user_id) REFERENCES muser(id) ON DELETE SET NULL');
        $this->constraint('department_approver_assignments', 'daa_updated_user_fk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_updated_user_fk FOREIGN KEY (updated_by_user_id) REFERENCES muser(id) ON DELETE SET NULL');
        $this->constraint('department_approver_assignments', 'daa_priority_chk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_priority_chk CHECK (priority >= 1)');
        $this->constraint('department_approver_assignments', 'daa_dates_chk', 'ALTER TABLE department_approver_assignments ADD CONSTRAINT daa_dates_chk CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        $this->index('department_approver_assignments', 'daa_scope_priority_dates_idx', 'ALTER TABLE department_approver_assignments ADD INDEX daa_scope_priority_dates_idx (branch_id, department_id, priority, effective_from, effective_to)');
        $this->index('department_approver_assignments', 'daa_approver_dates_idx', 'ALTER TABLE department_approver_assignments ADD INDEX daa_approver_dates_idx (approver_employee_id, effective_from, effective_to)');
        $this->index('department_approver_assignments', 'daa_deactivated_idx', 'ALTER TABLE department_approver_assignments ADD INDEX daa_deactivated_idx (deactivated_at)');
    }

    private function ensureReassignmentTable(): void
    {
        if (! Schema::hasTable('department_approver_reassignments')) {
            Schema::create('department_approver_reassignments', fn (Blueprint $table) => $table->id());
        }

        $this->column('department_approver_reassignments', 'workflow_type', fn (Blueprint $table) => $table->string('workflow_type', 40));
        $this->column('department_approver_reassignments', 'request_id', fn (Blueprint $table) => $table->unsignedBigInteger('request_id'));
        $this->column('department_approver_reassignments', 'branch_id', fn (Blueprint $table) => $table->integer('branch_id'));
        $this->column('department_approver_reassignments', 'department_id', fn (Blueprint $table) => $table->integer('department_id'));
        $this->column('department_approver_reassignments', 'previous_approver_employee_id', fn (Blueprint $table) => $table->integer('previous_approver_employee_id'));
        $this->column('department_approver_reassignments', 'new_approver_employee_id', fn (Blueprint $table) => $table->integer('new_approver_employee_id'));
        $this->column('department_approver_reassignments', 'reason', fn (Blueprint $table) => $table->text('reason'));
        $this->column('department_approver_reassignments', 'reassigned_by_user_id', fn (Blueprint $table) => $table->integer('reassigned_by_user_id')->nullable());
        $this->column('department_approver_reassignments', 'created_at', fn (Blueprint $table) => $table->timestamp('created_at')->useCurrent());

        $this->constraint('department_approver_reassignments', 'dar_branch_fk', 'ALTER TABLE department_approver_reassignments ADD CONSTRAINT dar_branch_fk FOREIGN KEY (branch_id) REFERENCES combranch(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_reassignments', 'dar_department_fk', 'ALTER TABLE department_approver_reassignments ADD CONSTRAINT dar_department_fk FOREIGN KEY (department_id) REFERENCES comoffice(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_reassignments', 'dar_previous_employee_fk', 'ALTER TABLE department_approver_reassignments ADD CONSTRAINT dar_previous_employee_fk FOREIGN KEY (previous_approver_employee_id) REFERENCES employee(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_reassignments', 'dar_new_employee_fk', 'ALTER TABLE department_approver_reassignments ADD CONSTRAINT dar_new_employee_fk FOREIGN KEY (new_approver_employee_id) REFERENCES employee(id) ON DELETE RESTRICT');
        $this->constraint('department_approver_reassignments', 'dar_user_fk', 'ALTER TABLE department_approver_reassignments ADD CONSTRAINT dar_user_fk FOREIGN KEY (reassigned_by_user_id) REFERENCES muser(id) ON DELETE SET NULL');
        $this->index('department_approver_reassignments', 'dar_workflow_request_idx', 'ALTER TABLE department_approver_reassignments ADD INDEX dar_workflow_request_idx (workflow_type, request_id)');
        $this->index('department_approver_reassignments', 'dar_scope_created_idx', 'ALTER TABLE department_approver_reassignments ADD INDEX dar_scope_created_idx (branch_id, department_id, created_at)');
    }

    private function column(string $tableName, string $columnName, callable $definition): void
    {
        if (! Schema::hasColumn($tableName, $columnName)) {
            Schema::table($tableName, $definition);
        }
    }

    private function constraint(string $tableName, string $constraintName, string $sql): void
    {
        $exists = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $tableName)
            ->where('CONSTRAINT_NAME', $constraintName)
            ->exists();
        if (! $exists) DB::statement($sql);
    }

    private function index(string $tableName, string $indexName, string $sql): void
    {
        $exists = DB::table('information_schema.STATISTICS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $tableName)
            ->where('INDEX_NAME', $indexName)
            ->exists();
        if (! $exists) DB::statement($sql);
    }
};
