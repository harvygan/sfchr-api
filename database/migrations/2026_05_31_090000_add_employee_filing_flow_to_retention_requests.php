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
        Schema::table('employee_retention_requests', function (Blueprint $table) {
            $table->string('request_origin', 30)->default('admin_created')->after('requested_by_user_id');
            $table->string('retention_type', 30)->nullable()->after('deduction_amount');
            $table->date('deduction_start_date')->nullable()->after('start_pay_period');
            $table->date('deduction_end_date')->nullable()->after('deduction_start_date');
            $table->unsignedBigInteger('operations_manager_employee_id')->nullable()->after('deduction_end_date');
            $table->dateTime('operations_manager_approved_at')->nullable()->after('operations_manager_employee_id');
            $table->dateTime('operations_manager_rejected_at')->nullable()->after('operations_manager_approved_at');
            $table->text('operations_manager_rejection_reason')->nullable()->after('operations_manager_rejected_at');
            $table->unsignedBigInteger('operations_manager_action_user_id')->nullable()->after('operations_manager_rejection_reason');
            $table->string('operations_manager_action_ip', 45)->nullable()->after('operations_manager_action_user_id');
            $table->text('operations_manager_action_user_agent')->nullable()->after('operations_manager_action_ip');

            $table->index(['request_origin', 'employee_id', 'status'], 'ret_req_origin_employee_status_idx');
            $table->index(['operations_manager_employee_id', 'request_origin', 'status'], 'ret_req_manager_origin_status_idx');
        });

        $now = now();
        $permissions = [
            [
                'name' => 'employee retention filing',
                'fname' => 'Retention Filing',
                'sub_name' => 'Retention Filing',
                'group' => 'retention',
                'sub_group' => 'Page',
                'guard_name' => 'web',
            ],
            [
                'name' => 'employee retention filing print',
                'fname' => 'Print Employee Retention Request',
                'sub_name' => 'Retention Filing',
                'group' => 'retention',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'operations manager retention approvals view',
                'fname' => 'Employee Retention Requests',
                'sub_name' => 'Employee Retention Requests',
                'group' => 'retention',
                'sub_group' => 'Page',
                'guard_name' => 'web',
            ],
            [
                'name' => 'operations manager retention approvals approve',
                'fname' => 'Approve Employee Retention Request',
                'sub_name' => 'Employee Retention Requests',
                'group' => 'retention',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
            [
                'name' => 'operations manager retention approvals reject',
                'fname' => 'Reject Employee Retention Request',
                'sub_name' => 'Employee Retention Requests',
                'group' => 'retention',
                'sub_group' => 'Permission',
                'guard_name' => 'web',
            ],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => $permission['guard_name']],
                array_merge($permission, ['created_at' => $now, 'updated_at' => $now])
            );
        }

        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('name', [
                'employee retention filing',
                'employee retention filing print',
                'operations manager retention approvals view',
                'operations manager retention approvals approve',
                'operations manager retention approvals reject',
            ])
            ->where('guard_name', 'web')
            ->delete();

        Schema::table('employee_retention_requests', function (Blueprint $table) {
            $table->dropIndex('ret_req_origin_employee_status_idx');
            $table->dropIndex('ret_req_manager_origin_status_idx');
            $table->dropColumn([
                'request_origin',
                'retention_type',
                'deduction_start_date',
                'deduction_end_date',
                'operations_manager_employee_id',
                'operations_manager_approved_at',
                'operations_manager_rejected_at',
                'operations_manager_rejection_reason',
                'operations_manager_action_user_id',
                'operations_manager_action_ip',
                'operations_manager_action_user_agent',
            ]);
        });

        Cache::forget('spatie.permission.cache');
    }
};
