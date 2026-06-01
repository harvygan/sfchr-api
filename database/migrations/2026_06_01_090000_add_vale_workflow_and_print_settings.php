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
        Schema::table('cash_advances', function (Blueprint $table) {
            $table->boolean('requires_manager_approval')->default(false)->after('authorized_by_user_id');
            $table->unsignedBigInteger('operations_manager_employee_id')->nullable()->after('requires_manager_approval')->index('ca_ops_manager_idx');
            $table->string('operations_manager_status', 30)->nullable()->after('operations_manager_employee_id')->index('ca_ops_status_idx');
            $table->dateTime('operations_manager_approved_at')->nullable()->after('operations_manager_status');
            $table->dateTime('operations_manager_rejected_at')->nullable()->after('operations_manager_approved_at');
            $table->text('operations_manager_rejection_reason')->nullable()->after('operations_manager_rejected_at');
            $table->unsignedBigInteger('operations_manager_action_user_id')->nullable()->after('operations_manager_rejection_reason')->index('ca_ops_action_user_idx');
            $table->string('operations_manager_action_ip', 45)->nullable()->after('operations_manager_action_user_id');
            $table->text('operations_manager_action_user_agent')->nullable()->after('operations_manager_action_ip');
            $table->string('employee_signature_path', 500)->nullable()->after('operations_manager_action_user_agent');
            $table->decimal('existing_balance_amount', 12, 2)->nullable()->after('employee_signature_path');

            $table->index(
                ['operations_manager_employee_id', 'operations_manager_status'],
                'ca_ops_manager_status_idx'
            );
        });

        Schema::create('cash_advance_print_settings', function (Blueprint $table) {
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

        $this->copyPermissionAssignments('view employee cash advance', [
            'employee cash advance filing',
            'employee cash advance print',
        ]);
        $this->copyPermissionAssignments('transaction cash advance', [
            'cash advance print',
        ]);

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_advance_print_settings');

        Schema::table('cash_advances', function (Blueprint $table) {
            $table->dropIndex('ca_ops_manager_idx');
            $table->dropIndex('ca_ops_status_idx');
            $table->dropIndex('ca_ops_action_user_idx');
            $table->dropIndex('ca_ops_manager_status_idx');
            $table->dropColumn([
                'requires_manager_approval',
                'operations_manager_employee_id',
                'operations_manager_status',
                'operations_manager_approved_at',
                'operations_manager_rejected_at',
                'operations_manager_rejection_reason',
                'operations_manager_action_user_id',
                'operations_manager_action_ip',
                'operations_manager_action_user_agent',
                'employee_signature_path',
                'existing_balance_amount',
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
            ['name' => 'employee cash advance print', 'fname' => 'Print Own Vale Request', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'employee cash advance filing', 'fname' => 'File Vale Request', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'operations manager cash advance approvals view', 'fname' => 'View Assigned Vale Requests', 'sub_name' => 'Vale Requests', 'group' => 'approval', 'sub_group' => 'Page'],
            ['name' => 'operations manager cash advance approvals approve', 'fname' => 'Approve Assigned Vale Requests', 'sub_name' => 'Vale Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'operations manager cash advance approvals reject', 'fname' => 'Reject Assigned Vale Requests', 'sub_name' => 'Vale Requests', 'group' => 'approval', 'sub_group' => 'Permission'],
            ['name' => 'cash advance print', 'fname' => 'Print Vale Request Form', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'cash advance print settings manage', 'fname' => 'Manage Vale Print Settings', 'sub_name' => 'Cash Advance', 'group' => 'cash-advance', 'sub_group' => 'Permission'],
            ['name' => 'report cash advance view', 'fname' => 'Vale Request Report', 'sub_name' => 'Vale Requests', 'group' => 'reports', 'sub_group' => 'Page'],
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
