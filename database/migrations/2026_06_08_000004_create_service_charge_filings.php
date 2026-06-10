<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        ['name' => 'transaction service charge filing view', 'fname' => 'Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Page'],
        ['name' => 'transaction service charge filing create', 'fname' => 'Create Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction service charge filing approve', 'fname' => 'Approve Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction service charge filing disapprove', 'fname' => 'Disapprove Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'employee service charge filing view', 'fname' => 'Employee Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'employee', 'sub_group' => 'Page'],
        ['name' => 'employee service charge filing create', 'fname' => 'Create Employee Service Charge Filing', 'sub_name' => 'Service Charge Filing', 'group' => 'employee', 'sub_group' => 'Permission'],
        ['name' => 'employee service charge approval view', 'fname' => 'Service Charge Approval', 'sub_name' => 'Service Charge Approval', 'group' => 'employee', 'sub_group' => 'Page'],
        ['name' => 'employee service charge approval approve', 'fname' => 'Approve Service Charge Filing', 'sub_name' => 'Service Charge Approval', 'group' => 'employee', 'sub_group' => 'Permission'],
        ['name' => 'employee service charge approval disapprove', 'fname' => 'Disapprove Service Charge Filing', 'sub_name' => 'Service Charge Approval', 'group' => 'employee', 'sub_group' => 'Permission'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('service_charge_filings')) {
            Schema::create('service_charge_filings', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->unsignedBigInteger('payroll_period_id')->nullable()->index();
                $table->unsignedTinyInteger('payroll_month')->nullable()->index();
                $table->unsignedSmallInteger('payroll_year')->nullable()->index();
                $table->unsignedTinyInteger('payroll_period')->nullable()->index();
                $table->date('filing_date')->index();
                $table->decimal('service_charge_amount', 12, 2);
                $table->text('reason')->nullable();
                $table->text('remarks')->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->unsignedInteger('filed_by')->nullable()->index();
                $table->unsignedInteger('checked_by')->nullable()->index();
                $table->timestamp('checked_at')->nullable();
                $table->unsignedInteger('approved_by')->nullable()->index();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedInteger('disapproved_by')->nullable()->index();
                $table->timestamp('disapproved_at')->nullable();
                $table->text('disapproval_reason')->nullable();
                $table->unsignedInteger('cancelled_by')->nullable()->index();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedInteger('payroll_id')->nullable()->index();
                $table->unsignedInteger('payrelease_id')->nullable()->index();
                $table->boolean('applied_to_payroll')->default(false)->index();
                $table->timestamp('applied_at')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'payroll_month', 'payroll_year', 'payroll_period'], 'scf_employee_period_idx');
                $table->index(['status', 'applied_to_payroll'], 'scf_status_applied_idx');
            });
        }

        if (Schema::hasTable('payrelease') && !Schema::hasColumn('payrelease', 'service_charge_filing_id')) {
            Schema::table('payrelease', function (Blueprint $table) {
                $after = Schema::hasColumn('payrelease', 'retention_source_type') ? 'retention_source_type' : 'lnid';
                $table->unsignedBigInteger('service_charge_filing_id')->nullable()->after($after)->index('payrelease_service_charge_idx');
                $table->string('service_charge_source_type', 50)->nullable()->after('service_charge_filing_id')->index('payrelease_service_charge_src_idx');
            });
        }

        $this->seedServiceChargeBenefit();
        $this->seedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (Schema::hasColumn('payrelease', 'service_charge_source_type')) {
                    $table->dropIndex('payrelease_service_charge_src_idx');
                    $table->dropColumn('service_charge_source_type');
                }

                if (Schema::hasColumn('payrelease', 'service_charge_filing_id')) {
                    $table->dropIndex('payrelease_service_charge_idx');
                    $table->dropColumn('service_charge_filing_id');
                }
            });
        }

        Schema::dropIfExists('service_charge_filings');
    }

    private function seedServiceChargeBenefit(): void
    {
        if (!Schema::hasTable('benefit')) {
            return;
        }

        $exists = DB::table('benefit')
            ->where('code', 'SERVICE_CHARGE')
            ->orWhere('name', 'Service Charge')
            ->exists();

        if ($exists) {
            return;
        }

        $payload = [
            'code' => 'SERVICE_CHARGE',
            'name' => 'Service Charge',
            'contri' => '0',
            'tax' => '0',
            'typebeni' => 1,
            'ratebeni' => 0,
            'ssscon' => 0,
        ];

        if (Schema::hasColumn('benefit', 'computation_type')) {
            $payload['computation_type'] = 'fixed';
        }

        DB::table('benefit')->insert($payload);
    }

    private function seedPermissions(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                array_merge($permission, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $adminPermissionIds = DB::table('permissions')
                ->whereIn('name', [
                    'transaction service charge filing view',
                    'transaction service charge filing create',
                    'transaction service charge filing approve',
                    'transaction service charge filing disapprove',
                    'employee service charge approval view',
                    'employee service charge approval approve',
                    'employee service charge approval disapprove',
                ])
                ->pluck('id');

            $employeePermissionIds = DB::table('permissions')
                ->whereIn('name', [
                    'employee service charge filing view',
                    'employee service charge filing create',
                ])
                ->pluck('id');

            $adminRoleIds = DB::table('roles')
                ->where(function ($query) {
                    $query->where('name', 'like', '%admin%')
                        ->orWhere('name', 'like', '%super%')
                        ->orWhere('name', 'like', '%hr%')
                        ->orWhere('name', 'like', '%payroll%')
                        ->orWhere('name', 'like', '%manager%');
                })
                ->pluck('id');

            $employeeRoleIds = DB::table('roles')
                ->where('name', 'like', '%employee%')
                ->pluck('id');

            foreach ($adminRoleIds as $roleId) {
                foreach ($adminPermissionIds as $permissionId) {
                    DB::table('role_has_permissions')->updateOrInsert([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }

            foreach ($employeeRoleIds as $roleId) {
                foreach ($employeePermissionIds as $permissionId) {
                    DB::table('role_has_permissions')->updateOrInsert([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }

        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }
};
