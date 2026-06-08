<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $retentionPermissions = [
        ['name' => 'view employee retention', 'fname' => 'Retention / Savings', 'sub_name' => 'Retention / Savings', 'group' => 'retention', 'sub_group' => 'Page'],
        ['name' => 'transaction retention requests view', 'fname' => 'Retention Requests', 'sub_name' => 'Retention Requests', 'group' => 'transaction', 'sub_group' => 'Page'],
        ['name' => 'transaction retention requests create', 'fname' => 'Create Retention Request', 'sub_name' => 'Retention Requests', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction retention requests cancel', 'fname' => 'Cancel Retention Request', 'sub_name' => 'Retention Requests', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction retention withdrawals', 'fname' => 'Retention Withdrawals', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Page'],
        ['name' => 'transaction retention withdrawals approve', 'fname' => 'Approve Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction retention withdrawals reject', 'fname' => 'Reject Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction retention withdrawals release', 'fname' => 'Release Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'report retention view', 'fname' => 'Retention Savings', 'sub_name' => 'Retention Savings', 'group' => 'reports', 'sub_group' => 'Page'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('emdeduc')) {
            Schema::table('emdeduc', function (Blueprint $table) {
                if (!Schema::hasColumn('emdeduc', 'deduction_mode')) {
                    $table->string('deduction_mode', 30)->default('every_cutoff')->after('dextra')->index('emdeduc_mode_idx');
                }

                if (!Schema::hasColumn('emdeduc', 'start_date')) {
                    $table->date('start_date')->nullable()->after('deduction_mode')->index('emdeduc_start_idx');
                }

                if (!Schema::hasColumn('emdeduc', 'end_date')) {
                    $table->date('end_date')->nullable()->after('start_date')->index('emdeduc_end_idx');
                }

                if (!Schema::hasColumn('emdeduc', 'number_of_payments')) {
                    $table->unsignedInteger('number_of_payments')->nullable()->after('end_date');
                }

                if (!Schema::hasColumn('emdeduc', 'remaining_payments')) {
                    $table->unsignedInteger('remaining_payments')->nullable()->after('number_of_payments');
                }

                if (!Schema::hasColumn('emdeduc', 'remaining_balance')) {
                    $table->decimal('remaining_balance', 12, 2)->nullable()->after('remaining_payments');
                }

                if (!Schema::hasColumn('emdeduc', 'status')) {
                    $table->string('status', 30)->default('active')->after('remaining_balance')->index('emdeduc_status_idx');
                }

                if (!Schema::hasColumn('emdeduc', 'remarks')) {
                    $table->text('remarks')->nullable()->after('status');
                }

                if (!Schema::hasColumn('emdeduc', 'source_type')) {
                    $table->string('source_type', 40)->nullable()->after('remarks')->index('emdeduc_source_idx');
                }
            });
        }

        if (!Schema::hasTable('employee_deduction_payments')) {
            Schema::create('employee_deduction_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_deduction_id')->index('edp_emdeduc_idx');
                $table->unsignedInteger('employee_id')->index('edp_employee_idx');
                $table->unsignedInteger('deduction_id')->index('edp_deduction_idx');
                $table->unsignedTinyInteger('payroll_month')->index();
                $table->unsignedSmallInteger('payroll_year')->index();
                $table->unsignedTinyInteger('payroll_period')->index();
                $table->decimal('amount', 12, 2);
                $table->date('payment_date')->nullable();
                $table->string('remarks', 255)->nullable();
                $table->timestamps();

                $table->unique(
                    ['employee_deduction_id', 'payroll_month', 'payroll_year', 'payroll_period'],
                    'edp_unique_period'
                );
            });
        }

        $this->seedRetentionPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_deduction_payments');

        if (Schema::hasTable('emdeduc')) {
            Schema::table('emdeduc', function (Blueprint $table) {
                foreach ([
                    'source_type' => 'emdeduc_source_idx',
                    'status' => 'emdeduc_status_idx',
                    'end_date' => 'emdeduc_end_idx',
                    'start_date' => 'emdeduc_start_idx',
                    'deduction_mode' => 'emdeduc_mode_idx',
                ] as $column => $index) {
                    if (Schema::hasColumn('emdeduc', $column)) {
                        $table->dropIndex($index);
                    }
                }

                foreach ([
                    'source_type',
                    'remarks',
                    'status',
                    'remaining_balance',
                    'remaining_payments',
                    'number_of_payments',
                    'end_date',
                    'start_date',
                    'deduction_mode',
                ] as $column) {
                    if (Schema::hasColumn('emdeduc', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }

    private function seedRetentionPermissions(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->retentionPermissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                array_merge($permission, ['updated_at' => now(), 'created_at' => now()])
            );
        }

        if (!Schema::hasTable('roles') || !Schema::hasTable('role_has_permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', array_column($this->retentionPermissions, 'name'))
            ->pluck('id');

        $roleIds = DB::table('roles')
            ->where(function ($query) {
                $query->where('name', 'like', '%admin%')
                    ->orWhere('name', 'like', '%super%')
                    ->orWhere('name', 'like', '%payroll%')
                    ->orWhere('name', 'like', '%hr%');
            })
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }
};
