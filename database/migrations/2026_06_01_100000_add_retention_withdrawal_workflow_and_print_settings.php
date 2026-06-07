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
        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table) {
            $table->string('withdrawal_type', 30)->nullable()->after('current_balance_at_request');
            $table->date('effective_retention_end_date')->nullable()->after('withdrawal_type');
            $table->unsignedBigInteger('operations_manager_employee_id')->nullable()->after('effective_retention_end_date')->index('erwr_ops_manager_idx');
            $table->string('operations_manager_status', 30)->nullable()->after('operations_manager_employee_id')->index('erwr_ops_status_idx');
            $table->dateTime('operations_manager_approved_at')->nullable()->after('operations_manager_status');
            $table->dateTime('operations_manager_rejected_at')->nullable()->after('operations_manager_approved_at');
            $table->text('operations_manager_rejection_reason')->nullable()->after('operations_manager_rejected_at');
            $table->unsignedBigInteger('operations_manager_action_user_id')->nullable()->after('operations_manager_rejection_reason')->index('erwr_ops_action_user_idx');
            $table->string('operations_manager_action_ip', 45)->nullable()->after('operations_manager_action_user_id');
            $table->text('operations_manager_action_user_agent')->nullable()->after('operations_manager_action_ip');
            $table->date('snapshot_deduction_start_date')->nullable()->after('operations_manager_action_user_agent');
            $table->date('snapshot_deduction_end_date')->nullable()->after('snapshot_deduction_start_date');
            $table->string('employee_signature_path', 500)->nullable()->after('snapshot_deduction_end_date');

            $table->index(
                ['operations_manager_employee_id', 'operations_manager_status'],
                'erwr_ops_manager_status_idx'
            );
        });

        Schema::create('retention_withdrawal_print_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->nullable();
            $table->string('company_address', 500)->nullable();
            $table->string('company_contact')->nullable();
            $table->string('company_email')->nullable();
            $table->boolean('show_logo')->default(true);
            $table->boolean('auto_print')->default(false);
            $table->text('footer_notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach ($this->permissions() as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                array_merge($permission, ['created_at' => $now, 'updated_at' => $now])
            );
        }

        $this->copyPermissionAssignments('view employee retention', [
            'employee retention withdrawal filing',
            'employee retention withdrawal print',
        ]);
        $this->copyPermissionAssignments('transaction retention withdrawals', [
            'retention withdrawal print',
        ]);

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_withdrawal_print_settings');

        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table) {
            $table->dropIndex('erwr_ops_manager_idx');
            $table->dropIndex('erwr_ops_status_idx');
            $table->dropIndex('erwr_ops_action_user_idx');
            $table->dropIndex('erwr_ops_manager_status_idx');
            $table->dropColumn([
                'withdrawal_type',
                'effective_retention_end_date',
                'operations_manager_employee_id',
                'operations_manager_status',
                'operations_manager_approved_at',
                'operations_manager_rejected_at',
                'operations_manager_rejection_reason',
                'operations_manager_action_user_id',
                'operations_manager_action_ip',
                'operations_manager_action_user_agent',
                'snapshot_deduction_start_date',
                'snapshot_deduction_end_date',
                'employee_signature_path',
            ]);
        });

        DB::table('permissions')
            ->whereIn('name', array_column($this->permissions(), 'name'))
            ->where('guard_name', 'web')
            ->delete();

        Cache::forget('spatie.permission.cache');
    }

    private function permissions(): array
    {
        return [
            ['name' => 'employee retention withdrawal filing', 'fname' => 'File Retention Withdrawal', 'sub_name' => 'Retention Withdrawal', 'group' => 'retention', 'sub_group' => 'Page'],
            ['name' => 'employee retention withdrawal print', 'fname' => 'Print Own Retention Withdrawal', 'sub_name' => 'Retention Withdrawal', 'group' => 'retention', 'sub_group' => 'Permission'],
            ['name' => 'operations manager retention withdrawal approvals view', 'fname' => 'Retention Withdrawal Requests', 'sub_name' => 'Retention Withdrawal Requests', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'operations manager retention withdrawal approvals approve', 'fname' => 'Approve Retention Withdrawal Request', 'sub_name' => 'Retention Withdrawal Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'operations manager retention withdrawal approvals reject', 'fname' => 'Reject Retention Withdrawal Request', 'sub_name' => 'Retention Withdrawal Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'retention withdrawal print', 'fname' => 'Print Retention Withdrawal Form', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
            ['name' => 'retention withdrawal print settings manage', 'fname' => 'Manage Retention Withdrawal Print Settings', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ];
    }

    private function copyPermissionAssignments(string $sourceName, array $targetNames): void
    {
        $sourceId = DB::table('permissions')->where('name', $sourceName)->where('guard_name', 'web')->value('id');

        if (!$sourceId) {
            return;
        }

        foreach ($targetNames as $targetName) {
            $targetId = DB::table('permissions')->where('name', $targetName)->where('guard_name', 'web')->value('id');

            if (!$targetId) {
                continue;
            }

            if (Schema::hasTable('role_has_permissions')) {
                foreach (DB::table('role_has_permissions')->where('permission_id', $sourceId)->pluck('role_id') as $roleId) {
                    DB::table('role_has_permissions')->updateOrInsert(['permission_id' => $targetId, 'role_id' => $roleId]);
                }
            }

            if (Schema::hasTable('model_has_permissions')) {
                foreach (DB::table('model_has_permissions')->where('permission_id', $sourceId)->get() as $row) {
                    DB::table('model_has_permissions')->updateOrInsert([
                        'permission_id' => $targetId,
                        'model_type' => $row->model_type,
                        'model_id' => $row->model_id,
                    ]);
                }
            }
        }
    }
};
